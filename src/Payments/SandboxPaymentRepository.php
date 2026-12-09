<?php
declare(strict_types=1);

namespace Dcc\TmSite\Payments;

use PDO;
use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel,DispatchBlocked};

final readonly class PaymentIntent
{
    public function __construct(
        public string $id,
        public string $orderId,
        public string $provider,
        public string $merchantId,
        public string $currency,
        public int $amountMinor,
        public string $createKey,
        public string $captureKey,
        public string $generation,
        public string $status,
        public ?string $providerOrderId,
    ) {}
}

/** Only an authenticated, validated server-side create/lookup response may supply this. */
final readonly class CreatedOrderObservation
{
    public function __construct(
        public string $provider,
        public string $environment,
        public string $providerOrderId,
        public string $merchantId,
        public string $currency,
        public int $amountMinor,
    ) {}
}

/**
 * Sandbox-only persistence, no HTTP client and no public endpoints.
 * All operations lock the order before the attempt. No network call may occur
 * within a database transaction. Stored intent keys are NOT permission to retry
 * an ambiguous remote operation. Generation comes from trusted bootstrap,
 * never from the browser or from retagging restored work.
 */
final class SandboxPaymentRepository
{
    public function __construct(private readonly PDO $db, private readonly DispatchGate $gate)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') {
            throw new \InvalidArgumentException('MariaDB connection required.');
        }
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    }

    /** One attempt per order in this initial service; no automatic replacement. */
    public function begin(string $orderId,string $guestToken,string $provider,string $merchantId,string $generation):PaymentIntent
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$guestToken)
            || !preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$provider)
            || $merchantId==='' || trim($merchantId)!==$merchantId || strlen($merchantId)>191) {
            throw new \InvalidArgumentException('Invalid payment request.');
        }
        return $this->gate->dispatch(DispatchChannel::Payment,$generation,function() use($orderId,$guestToken,$provider,$merchantId,$generation):PaymentIntent {
            return $this->transaction(function() use($orderId,$guestToken,$provider,$merchantId,$generation):PaymentIntent {
                $order=$this->lockOrder($orderId);
                if (!hash_equals(strtolower($order['token_hash']),hash('sha256',$guestToken))) {
                    throw new \DomainException('Order unavailable.');
                }
                $find=$this->db->prepare('SELECT * FROM tm_payment_attempts WHERE order_id=? FOR UPDATE');
                $find->execute([$orderId]);
                $rows=$find->fetchAll(PDO::FETCH_ASSOC);
                if ($rows) {
                    if (count($rows)!==1 || $rows[0]['generation']!==$generation
                        || $rows[0]['provider']!==$provider || $rows[0]['merchant_id']!==$merchantId) {
                        throw new \DomainException('Existing payment requires reconciliation.');
                    }
                    return $this->intent($rows[0]);
                }
                if ($order['status']!=='awaiting_payment' || $order['fulfillment_status']!=='blocked') {
                    throw new \DomainException('Order not eligible for payment.');
                }
                $lines=$this->db->prepare('SELECT l.quantity AS line_qty,r.quantity AS reserved_qty,r.status,
                    (r.expires_at>UTC_TIMESTAMP(6)) AS unexpired
                    FROM tm_order_lines l LEFT JOIN tm_reservations r ON r.order_id=l.order_id AND r.sku=l.sku
                    WHERE l.order_id=? ORDER BY l.sku FOR UPDATE');
                $lines->execute([$orderId]);
                $items=$lines->fetchAll(PDO::FETCH_ASSOC);
                if (!$items) throw new \DomainException('No reserved items.');
                foreach($items as $item) {
                    if ($item['status']!=='reserved' || (int)$item['unexpired']!==1
                        || (int)$item['line_qty']!==(int)$item['reserved_qty']) {
                        throw new \DomainException('Order reservation unavailable.');
                    }
                }
                $id=bin2hex(random_bytes(16));$create=bin2hex(random_bytes(16));$capture=bin2hex(random_bytes(16));
                $insert=$this->db->prepare("INSERT INTO tm_payment_attempts
                    (id,order_id,provider,environment,merchant_id,currency,amount_minor,create_key,capture_key,generation)
                    VALUES (?,?,?,'sandbox',?,?,?,?,?,?)");
                $insert->execute([$id,$orderId,$provider,$merchantId,$order['currency'],$order['total_minor'],$create,$capture,$generation]);
                return new PaymentIntent($id,$orderId,$provider,$merchantId,$order['currency'],(int)$order['total_minor'],$create,$capture,$generation,'creating',null);
            });
        });
    }

    /** Bind only a verified provider identity; an identical repeated observation is safe. */
    public function bindCreated(string $orderId,string $id,string $generation,CreatedOrderObservation $observation):void
    {
        $this->withAttempt($orderId,$id,$generation,function(array $row,array $order) use($observation,$id):void {
            $model=PaymentAttempt::awaitingApproval($row['order_id'],$row['provider'],$row['environment'],
                $observation->providerOrderId,$row['merchant_id'],$row['currency'],(int)$row['amount_minor']);
            if ($observation->provider!==$model->provider || $observation->environment!==$model->environment
                || $observation->merchantId!==$model->merchantId || $observation->currency!==$model->currency
                || $observation->amountMinor!==$model->amountMinor) {
                throw new PaymentMismatch('Provider order does not match intent.');
            }
            if ($row['provider_order_id']!==null) {
                if ($row['provider_order_id']!==$model->providerOrderId) throw new PaymentMismatch('Conflicting provider order.');
                return;
            }
            if (!in_array($row['status'],['creating','reconciliation_required'],true)) {
                throw new PaymentMismatch('Unexpected payment state.');
            }
            // A previously ambiguous create stays held for explicit reconciliation.
            $next=$row['status']==='creating'?'awaiting_approval':'reconciliation_required';
            $this->db->prepare('UPDATE tm_payment_attempts SET provider_order_id=?,status=? WHERE id=?')
                ->execute([$model->providerOrderId,$next,$id]);
        });
    }

    public function markAmbiguous(string $orderId,string $id,string $generation):void
    {
        $this->withAttempt($orderId,$id,$generation,function(array $row,array $order) use($id,$orderId):void {
            if ($row['status']==='captured') return;
            $this->db->prepare("UPDATE tm_payment_attempts SET status='reconciliation_required' WHERE id=?")->execute([$id]);
            $this->holdOrder($orderId,$order);
        });
    }

    /**
     * Record verified financial capture, but never release fulfillment here.
     * Inventory expiry, holds, refunds, disputes, shipping, notification
     * generation and eligibility require a separate transactional service.
     */
    public function reconcile(string $orderId,string $id,string $generation,CaptureObservation $observation):PaymentState
    {
        return $this->withAttempt($orderId,$id,$generation,function(array $row,array $order) use($id,$orderId,$observation):PaymentState {
            if ($row['provider_order_id']===null) throw new PaymentMismatch('Provider order not bound.');
            $model=PaymentAttempt::awaitingApproval($orderId,$row['provider'],$row['environment'],
                $row['provider_order_id'],$row['merchant_id'],$row['currency'],(int)$row['amount_minor']);
            if ($row['status']==='reconciliation_required') $model=$model->markAmbiguous();
            if ($row['status']==='captured') {
                $model=$model->reconcile(new CaptureObservation($model->provider,$model->environment,
                    $model->providerOrderId,$model->merchantId,$model->currency,$model->amountMinor,
                    CaptureStatus::Completed,$row['capture_id']));
            }
            $next=$model->reconcile($observation);
            if ($next!==$model) {
                $this->db->prepare('UPDATE tm_payment_attempts SET status=?,capture_id=? WHERE id=?')
                    ->execute([$next->state->value,$next->captureId,$id]);
                $this->holdOrder($orderId,$order);
            }
            return $next->state;
        });
    }

    /**
     * Isolated sandbox settlement seam. The trusted caller supplies the result
     * of shipping/hold/dispute eligibility checks and configured recipients.
     * These services are not implemented yet; only synthetic tests may use
     * this method until that integration is complete. Never call from an
     * import, replay scan, browser callback, or unverified provider event.
     *
     * A fresh verified capture may atomically consume reservations, create a
     * paid order, enqueue internal fulfillment and create notification intents.
     * Previously ambiguous, expired or cancelled work remains held even when
     * the capture is verified. No fulfillment dispatch or email occurs here.
     */
    public function settleFreshSandboxCapture(
        string $orderId,string $id,string $generation,CaptureObservation $observation,
        bool $eligible,array $recipients
    ):bool {
        return $this->withAttempt($orderId,$id,$generation,function(array $row,array $order) use(
            $orderId,$id,$generation,$observation,$eligible,$recipients
        ):bool {
            if ($row['provider_order_id']===null) throw new PaymentMismatch('Provider order not bound.');
            $model=PaymentAttempt::awaitingApproval($orderId,$row['provider'],$row['environment'],
                $row['provider_order_id'],$row['merchant_id'],$row['currency'],(int)$row['amount_minor']);
            if ($row['status']==='reconciliation_required') $model=$model->markAmbiguous();
            if ($row['status']==='captured') {
                $model=$model->reconcile(new CaptureObservation($model->provider,$model->environment,
                    $model->providerOrderId,$model->merchantId,$model->currency,$model->amountMinor,
                    CaptureStatus::Completed,$row['capture_id']));
                $model->reconcile($observation); // Verify repeated evidence, never replay business effects.
                return false;
            }
            $next=$model->reconcile($observation);
            if ($next->state!==PaymentState::Captured) {
                $this->db->prepare("UPDATE tm_payment_attempts SET status='reconciliation_required' WHERE id=?")->execute([$id]);
                $this->holdOrder($orderId,$order);
                return false;
            }
            $this->db->prepare("UPDATE tm_payment_attempts SET status='captured',capture_id=? WHERE id=?")
                ->execute([$next->captureId,$id]);

            $ready=$eligible && $row['status']==='awaiting_approval'
                && $order['status']==='awaiting_payment' && $order['fulfillment_status']==='blocked';
            $attempts=$this->db->prepare('SELECT id FROM tm_payment_attempts WHERE order_id=? FOR UPDATE');
            $attempts->execute([$orderId]);
            $ready=$ready && count($attempts->fetchAll(PDO::FETCH_COLUMN))===1;
            $refunds=$this->db->prepare('SELECT id FROM tm_refunds WHERE attempt_id=? LIMIT 1 FOR UPDATE');
            $refunds->execute([$id]);
            $ready=$ready && $refunds->fetchColumn()===false;
            $history=$this->db->prepare('SELECT id FROM tm_business_events WHERE order_id=? LIMIT 1 FOR UPDATE');
            $history->execute([$orderId]);
            $ready=$ready && $history->fetchColumn()===false;
            $outbox=$this->db->prepare('SELECT order_id FROM tm_fulfillment_outbox WHERE order_id=? FOR UPDATE');
            $outbox->execute([$orderId]);
            $ready=$ready && $outbox->fetchColumn()===false;

            if (!$ready) {
                $this->holdOrder($orderId,$order);
                return false;
            }

            $lines=$this->db->prepare('SELECT l.sku,l.quantity AS line_qty,l.line_minor,
                r.quantity AS reserved_qty,r.status,(r.expires_at>UTC_TIMESTAMP(6)) AS unexpired
                FROM tm_order_lines l LEFT JOIN tm_reservations r ON r.order_id=l.order_id AND r.sku=l.sku
                WHERE l.order_id=? ORDER BY l.sku FOR UPDATE');
            $lines->execute([$orderId]);$items=$lines->fetchAll(PDO::FETCH_ASSOC);
            $sum=0;
            $stock=$this->db->prepare('SELECT on_hand,reserved FROM tm_stock WHERE sku=? FOR UPDATE');
            foreach($items as $item) {
                $sum+=(int)$item['line_minor'];
                $stock->execute([$item['sku']]);$balance=$stock->fetch(PDO::FETCH_ASSOC);
                if (!$balance || $item['status']!=='reserved' || (int)$item['unexpired']!==1
                    || (int)$item['line_qty']!==(int)$item['reserved_qty']
                    || (int)$balance['reserved']<(int)$item['line_qty']
                    || (int)$balance['on_hand']<(int)$item['line_qty']) {
                    $ready=false;
                    break;
                }
            }
            if (!$items || !$ready || $sum!==(int)$order['subtotal_minor']) {
                $this->holdOrder($orderId,$order);
                return false;
            }

            $consume=$this->db->prepare('UPDATE tm_stock SET on_hand=on_hand-?,reserved=reserved-?
                WHERE sku=? AND on_hand>=? AND reserved>=?');
            $release=$this->db->prepare("UPDATE tm_reservations SET status='consumed'
                WHERE order_id=? AND sku=? AND status='reserved' AND expires_at>UTC_TIMESTAMP(6)");
            foreach($items as $item) {
                $qty=(int)$item['line_qty'];
                $consume->execute([$qty,$qty,$item['sku'],$qty,$qty]);
                $release->execute([$orderId,$item['sku']]);
                if ($consume->rowCount()!==1 || $release->rowCount()!==1) {
                    throw new \RuntimeException('Settlement conflict; reconcile capture before retry.');
                }
            }
            $this->db->prepare("UPDATE tm_orders SET status='paid',fulfillment_status='queued' WHERE id=?")->execute([$orderId]);
            $this->db->prepare("INSERT INTO tm_fulfillment_outbox(order_id,generation) VALUES (?,?)")
                ->execute([$orderId,$generation]);
            $ledger=new \Dcc\TmSite\Notifications\SandboxNotificationLedger($this->db,$this->gate);
            if (!$ledger->record($orderId,\Dcc\TmSite\Notifications\BusinessEvent::OrderPaid,$generation,$recipients)) {
                throw new \RuntimeException('Duplicate business event; settlement rolled back.');
            }
            return true;
        });
    }

    private function holdOrder(string $id,array $order):void
    {
        // A late capture is preserved even if the order was cancelled.
        // Do not rewrite a paid/queued order or erase a shipment here.
        if ($order['fulfillment_status']==='blocked' && $order['status']!=='paid') {
            $this->db->prepare("UPDATE tm_orders SET status='reconciliation_required' WHERE id=?")->execute([$id]);
        }
    }

    private function withAttempt(string $orderId,string $id,string $generation,callable $action):mixed
    {
        return $this->gate->dispatch(DispatchChannel::Payment,$generation,function() use($orderId,$id,$generation,$action):mixed {
            return $this->transaction(function() use($orderId,$id,$generation,$action):mixed {
                $order=$this->lockOrder($orderId);
                $query=$this->db->prepare('SELECT * FROM tm_payment_attempts WHERE id=? AND order_id=? FOR UPDATE');
                $query->execute([$id,$orderId]);$row=$query->fetch(PDO::FETCH_ASSOC);
                if (!$row || $row['generation']!==$generation || $row['environment']!=='sandbox') {
                    throw new DispatchBlocked('Payment intent not authorized for this generation.');
                }
                return $action($row,$order);
            });
        });
    }

    private function lockOrder(string $id):array
    {
        $query=$this->db->prepare('SELECT *,HEX(guest_token_hash) AS token_hash FROM tm_orders WHERE id=? FOR UPDATE');
        $query->execute([$id]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('Order unavailable.');
        return $row;
    }

    private function intent(array $row):PaymentIntent
    {
        return new PaymentIntent($row['id'],$row['order_id'],$row['provider'],$row['merchant_id'],$row['currency'],
            (int)$row['amount_minor'],$row['create_key'],$row['capture_key'],$row['generation'],$row['status'],$row['provider_order_id']);
    }

    private function transaction(callable $action):mixed
    {
        if ($this->db->inTransaction()) throw new \LogicException('Payment repository owns its transaction.');
        $this->db->beginTransaction();
        try {
            $result=$action();$this->db->commit();return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
