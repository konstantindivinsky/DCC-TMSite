<?php
declare(strict_types=1);

namespace Dcc\TmSite\Orders;

final readonly class CatalogItem
{
    public function __construct(
        public string $sku,
        public string $name,
        public int $unitMinor,
        public bool $available,
        public ?int $catalogVersion = null,
    ) {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $sku)
            || trim($name) === '' || strlen($name) > 200
            || $unitMinor < 1 || $unitMinor > 1000000
            || ($catalogVersion !== null && $catalogVersion < 1)) {
            throw new \InvalidArgumentException('Invalid catalog item.');
        }
    }
}

final readonly class OrderLine
{
    public int $lineMinor;

    public function __construct(
        public string $sku,
        public string $name,
        public int $unitMinor,
        public int $quantity,
        public ?int $catalogVersion = null,
    ) {
        if ($quantity < 1 || $quantity > 10 || $unitMinor < 1 || $unitMinor > 1000000) {
            throw new \InvalidArgumentException('Invalid order line.');
        }
        $this->lineMinor = $unitMinor * $quantity;
    }
}

/**
 * Immutable server-generated USD quote. Catalog, shipping and tax inputs
 * MUST be supplied by trusted server-side services, not request parameters.
 * A quote is not an inventory reservation, order authorization or shipping
 * eligibility determination. Those gates remain separate.
 */
final readonly class OrderQuote
{
    private function __construct(
        public array $lines,
        public string $currency,
        public int $subtotalMinor,
        public int $shippingMinor,
        public int $taxMinor,
        public int $totalMinor,
    ) {}

    /**
     * @param array<string,int> $quantities untrusted SKU/quantity map
     * @param array<string,CatalogItem> $catalog trusted catalog snapshot
     * @param int $shippingMinor trusted, eligible shipping quote
     * @param int $taxMinor trusted tax calculation
     */
    public static function calculate(
        array $quantities,
        array $catalog,
        int $shippingMinor,
        int $taxMinor,
    ): self {
        if (!$quantities || count($quantities) > 50
            || $shippingMinor < 0 || $shippingMinor > 1000000
            || $taxMinor < 0 || $taxMinor > 1000000) {
            throw new \InvalidArgumentException('Invalid order quote.');
        }
        $lines = [];
        $subtotal = 0;
        foreach ($quantities as $sku => $quantity) {
            if (!is_string($sku) || !is_int($quantity) || $quantity < 1 || $quantity > 10) {
                throw new \InvalidArgumentException('Invalid cart quantity or SKU.');
            }
            $item = $catalog[$sku] ?? null;
            if (!$item instanceof CatalogItem || $item->sku !== $sku || !$item->available) {
                throw new \DomainException('Product is unavailable.');
            }
            $line = new OrderLine($item->sku, $item->name, $item->unitMinor, $quantity, $item->catalogVersion);
            $lines[] = $line;
            $subtotal += $line->lineMinor;
        }
        $total = $subtotal + $shippingMinor + $taxMinor;
        // Deliberately bound the maximum order size for this initial domain.
        if ($total > 10000000) {
            throw new \DomainException('Order exceeds supported amount.');
        }
        return new self($lines, 'USD', $subtotal, $shippingMinor, $taxMinor, $total);
    }
}
