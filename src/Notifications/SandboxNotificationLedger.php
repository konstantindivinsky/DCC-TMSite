<?php
declare(strict_types=1);

namespace Dcc\TmSite\Notifications;

use PDO;
use PDOException;
use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel};

enum BusinessEvent: string
{
    case OrderPaid = 'order_paid';
    case OrderShipped = 'order_shipped';
}

enum NotificationType: string
{
    case StaffNewOrder = 'staff_new_order';
    case CustomerConfirmation = 'customer_confirmation';
    case CustomerShipped = 'customer_shipped';
}

final readonly class NotificationRecipient
{
    public function __construct(public NotificationType $type, public string $key)
    {
        // Logical, stable recipient identity, not a recipient-supplied address.
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9:_-]{0,190}$/D',$key)) {
            throw new \InvalidArgumentException('Invalid notification recipient identity.');
        }
    }
}

/**
 * Sandbox ledger only: no SMTP or network implementation.
 * The trusted business transition service must hold the order lock and call
 * record() in the SAME transaction as a newly authorized transition. A paid
 * status alone is not evidence of a newly created business event. Never call
 * record() from an import, migration, row observer, or historical scan.
 * The generation must come from the original authorized operation under the
 * installation fence; never derive it from a restored row or browser input.
 */
final class SandboxNotificationLedger
{
    public function __construct(private readonly PDO $db, private readonly DispatchGate $gate)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') {
            throw new \InvalidArgumentException('MariaDB connection required.');
        }
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    }

    /** Returns false for an already recorded business event, without adding intents. */
    public function record(string $orderId,BusinessEvent $event,string $generation,array $recipients):bool
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('Business event requires an enclosing transaction.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D',$generation) || !$recipients || count($recipients)>100) {
            throw new \InvalidArgumentException('Invalid event generation or recipients.');
        }
        $unique=[];
        foreach ($recipients as $recipient) {
            if (!$recipient instanceof NotificationRecipient
                || ($event===BusinessEvent::OrderPaid && $recipient->type===NotificationType::CustomerShipped)
                || ($event===BusinessEvent::OrderShipped && $recipient->type!==NotificationType::CustomerShipped)) {
                throw new \InvalidArgumentException('Notification does not match event.');
            }
            $key=$recipient->type->value.':'.$recipient->key;
            if (isset($unique[$key])) throw new \InvalidArgumentException('Duplicate recipient.');
            $unique[$key]=true;
        }

        $order=$this->db->prepare('SELECT status,fulfillment_status FROM tm_orders WHERE id=? FOR UPDATE');
        $order->execute([$orderId]);
        $row=$order->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['status']!=='paid'
            || ($event===BusinessEvent::OrderShipped && $row['fulfillment_status']!=='fulfilled')) {
            throw new \DomainException('Order not eligible for this event.');
        }
        $exists=$this->db->prepare('SELECT id FROM tm_business_events WHERE order_id=? AND event_type=? FOR UPDATE');
        $exists->execute([$orderId,$event->value]);
        if ($exists->fetchColumn()!==false) return false;

        $insert=$this->db->prepare('INSERT INTO tm_business_events(order_id,event_type,generation) VALUES (?,?,?)');
        $insert->execute([$orderId,$event->value,$generation]);
        $id=$this->db->lastInsertId();
        $intent=$this->db->prepare('INSERT INTO tm_notification_intents(event_id,generation,notification_type,recipient_key) VALUES (?,?,?,?)');
        foreach($recipients as $recipient) {
            $intent->execute([$id,$generation,$recipient->type->value,$recipient->key]);
        }
        return true;
    }

    /**
     * Privileged recovery service only, after the independent gate has been
     * closed and workers drained. Never automatically retag or requeue work.
     * Sent/suppressed history is unchanged. The outer restore service must
     * retain recovery mode until validation and authorized cutover succeed.
     */
    public function quarantineRestored():int
    {
        if ($this->db->inTransaction()) throw new \LogicException('Recovery requires independent transaction.');
        return $this->db->exec("UPDATE tm_notification_intents SET status='quarantined'
            WHERE status IN ('pending','sending','ambiguous')");
    }

    /**
     * Initial fake-transport dispatch seam. A claim is committed BEFORE the
     * callback, so a crash never leaves a send eligible for automatic retry.
     * A callback exception is ambiguous, not proof of failure to deliver.
     * Do not connect a real sender until recipient resolution, authorization,
     * eligibility, timeout, audit and reconciliation gates are implemented.
     */
    public function dispatchPending(int $id,callable $fakeTransport):bool
    {
        if ($this->db->inTransaction()) throw new \LogicException('Dispatch cannot join business transaction.');
        $read=$this->db->prepare('SELECT id,event_id,generation,notification_type,recipient_key,status FROM tm_notification_intents WHERE id=?');
        $read->execute([$id]);
        $row=$read->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['status']!=='pending') return false;
        return $this->gate->dispatch(DispatchChannel::Email,$row['generation'],function() use ($id,$row,$fakeTransport):bool {
            $claim=$this->db->prepare("UPDATE tm_notification_intents SET status='sending',attempt_count=attempt_count+1
                WHERE id=? AND generation=? AND status='pending'");
            $claim->execute([$id,$row['generation']]);
            if ($claim->rowCount()!==1) return false;
            try {
                $fakeTransport($row);
            } catch (\Throwable $e) {
                $this->db->prepare("UPDATE tm_notification_intents SET status='ambiguous' WHERE id=? AND status='sending'")->execute([$id]);
                throw new \RuntimeException('Notification delivery outcome requires reconciliation.',0,$e);
            }
            $done=$this->db->prepare("UPDATE tm_notification_intents SET status='sent',sent_at=UTC_TIMESTAMP(6) WHERE id=? AND status='sending'");
            $done->execute([$id]);
            if ($done->rowCount()!==1) throw new \RuntimeException('Notification state requires reconciliation.');
            return true;
        });
    }
}
