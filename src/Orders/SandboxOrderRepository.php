<?php
declare(strict_types=1);

namespace Dcc\TmSite\Orders;

use PDO;

final class StockUnavailable extends \DomainException {}
final class OrderAccessDenied extends \DomainException {}
final class CatalogQuoteChanged extends \DomainException {}

final readonly class ReservedOrder
{
    public function __construct(public string $id, public string $guestToken) {}
}

/**
 * Unconnected sandbox persistence service. Caller must supply a trusted quote
 * after shipping/tax eligibility checks. No public routes or payment creation.
 * Owns its transaction; every future payment operation must lock the order first.
 */
final class SandboxOrderRepository
{
    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new \InvalidArgumentException('MariaDB connection required.');
        }
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    /**
     * Legacy synthetic fixtures only. Never use as the storefront entry point.
     * Refuses catalog-backed and versioned items even in test environments.
     */
    public function reserve(OrderQuote $quote): ReservedOrder
    {
        return $this->reserveInternal($quote, false);
    }

    /**
     * Catalog-backed reservation seam. The caller must supply an immutable
     * trusted server quote that the customer has reviewed, including trusted
     * tax and shipping. Product versions are rechecked under locks.
     * No public checkout, authentication or shipping integration yet.
     */
    public function reserveCatalogQuote(OrderQuote $quote): ReservedOrder
    {
        return $this->reserveInternal($quote, true);
    }

    private function reserveInternal(OrderQuote $quote, bool $requireCatalog): ReservedOrder
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('Reservation repository owns its transaction.');
        }
        $id = self::uuid();
        $token = bin2hex(random_bytes(32));
        $lines = $quote->lines;
        usort($lines, static fn (OrderLine $a, OrderLine $b) => strcmp($a->sku, $b->sku));
        $this->db->beginTransaction();
        try {
            // Lock all catalog identities first, in the same order as stock
            // updates. Hold these locks through reservation commit so a hide,
            // price change or archive cannot interleave with order creation.
            $product = $this->db->prepare('SELECT name,price_minor,status,version
                FROM tm_products WHERE sku=? FOR UPDATE');
            foreach ($lines as $item) {
                $product->execute([$item->sku]);
                $current = $product->fetch(PDO::FETCH_ASSOC);
                $product->closeCursor();
                if (!$requireCatalog) {
                    if ($current || $item->catalogVersion !== null) {
                        throw new CatalogQuoteChanged('Catalog-backed items require a reviewed catalog quote.');
                    }
                    continue;
                }
                if (!$current || $current['status'] !== 'active'
                    || $item->catalogVersion === null
                    || (int)$current['version'] !== $item->catalogVersion
                    || (int)$current['price_minor'] !== $item->unitMinor
                    || $current['name'] !== $item->name) {
                    throw new CatalogQuoteChanged('Product details or availability changed; review your cart.');
                }
            }
            $insert = $this->db->prepare('INSERT INTO tm_orders
                (id,guest_token_hash,currency,subtotal_minor,shipping_minor,tax_minor,total_minor)
                VALUES (?,UNHEX(?),?,?,?,?,?)');
            $insert->execute([$id, hash('sha256', $token), $quote->currency,
                $quote->subtotalMinor, $quote->shippingMinor, $quote->taxMinor, $quote->totalMinor]);

            $line = $this->db->prepare('INSERT INTO tm_order_lines
                (order_id,sku,product_name,unit_minor,quantity,line_minor) VALUES (?,?,?,?,?,?)');
            // Atomic conditional update acquires the stock row lock. Always lock in SKU order.
            $stock = $this->db->prepare('UPDATE tm_stock SET reserved=reserved+?
                WHERE sku=? AND on_hand-reserved>=?');
            $reservation = $this->db->prepare("INSERT INTO tm_reservations
                (order_id,sku,quantity,expires_at,status)
                VALUES (?,?,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 15 MINUTE),'reserved')");
            foreach ($lines as $item) {
                $stock->execute([$item->quantity, $item->sku, $item->quantity]);
                if ($stock->rowCount() !== 1) {
                    throw new StockUnavailable('Requested stock is unavailable.');
                }
                $line->execute([$id,$item->sku,$item->name,$item->unitMinor,$item->quantity,$item->lineMinor]);
                $reservation->execute([$id,$item->sku,$item->quantity]);
            }
            $this->db->commit();
            return new ReservedOrder($id, $token);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel only an unpaid reservation with no payment attempt.
     * After any provider operation intent exists, reconciliation is mandatory.
     * Repeated authorized cancellation is a no-op.
     */
    public function cancelUnstarted(string $orderId, string $guestToken): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $guestToken)) {
            throw new OrderAccessDenied('Order unavailable.');
        }
        $this->db->beginTransaction();
        try {
            $order = $this->db->prepare('SELECT status,fulfillment_status,HEX(guest_token_hash) AS token_hash
                FROM tm_orders WHERE id=? FOR UPDATE');
            $order->execute([$orderId]);
            $record = $order->fetch(PDO::FETCH_ASSOC);
            if (!$record || !hash_equals(strtolower($record['token_hash']), hash('sha256',$guestToken))) {
                throw new OrderAccessDenied('Order unavailable.');
            }
            if ($record['status'] === 'cancelled') {
                $this->db->commit();
                return;
            }
            if ($record['status'] !== 'awaiting_payment' || $record['fulfillment_status'] !== 'blocked') {
                throw new \DomainException('Order requires reconciliation.');
            }
            $attempt = $this->db->prepare('SELECT id FROM tm_payment_attempts WHERE order_id=? LIMIT 1 FOR UPDATE');
            $attempt->execute([$orderId]);
            if ($attempt->fetchColumn() !== false) {
                throw new \DomainException('Order requires reconciliation.');
            }
            $rows = $this->db->prepare('SELECT sku,quantity,status FROM tm_reservations
                WHERE order_id=? ORDER BY sku FOR UPDATE');
            $rows->execute([$orderId]);
            $reservations = $rows->fetchAll(PDO::FETCH_ASSOC);
            if (!$reservations) {
                throw new \DomainException('Order reservations missing.');
            }
            $stock = $this->db->prepare('UPDATE tm_stock SET reserved=reserved-? WHERE sku=? AND reserved>=?');
            $release = $this->db->prepare("UPDATE tm_reservations SET status='released'
                WHERE order_id=? AND sku=? AND status='reserved'");
            foreach ($reservations as $row) {
                if ($row['status'] !== 'reserved') {
                    throw new \DomainException('Order reservation state inconsistent.');
                }
                $stock->execute([$row['quantity'],$row['sku'],$row['quantity']]);
                $release->execute([$orderId,$row['sku']]);
                if ($stock->rowCount() !== 1 || $release->rowCount() !== 1) {
                    throw new \DomainException('Stock reservation inconsistent.');
                }
            }
            $this->db->prepare("UPDATE tm_orders SET status='cancelled' WHERE id=?")->execute([$orderId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
    }
}
