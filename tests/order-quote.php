<?php
declare(strict_types=1);

require __DIR__ . '/../src/Orders/OrderQuote.php';

use Dcc\TmSite\Orders\CatalogItem;
use Dcc\TmSite\Orders\OrderQuote;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rejects(callable $action, string $exception): void
{
    try {
        $action();
    } catch (Throwable $e) {
        check($e instanceof $exception, 'Unexpected exception: ' . $e::class);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $exception);
}

$catalog = [
    'blackout' => new CatalogItem('blackout', 'Blackout', 3499, true),
    'discovery-kit' => new CatalogItem('discovery-kit', 'Discovery kit', 999, true),
    'retired' => new CatalogItem('retired', 'Retired', 1999, false),
];
$quote = OrderQuote::calculate(['blackout' => 2, 'discovery-kit' => 1], $catalog, 699, 480);
check($quote->currency === 'USD', 'Currency');
check($quote->subtotalMinor === 7997, 'Subtotal from catalog');
check($quote->shippingMinor === 699 && $quote->taxMinor === 480, 'Shipping and tax');
check($quote->totalMinor === 9176, 'Integer total');
check($quote->lines[0]->lineMinor === 6998 && $quote->lines[0]->name === 'Blackout', 'Immutable line snapshot');
$catalog['blackout'] = new CatalogItem('blackout', 'Renamed', 1, true);
check($quote->lines[0]->unitMinor === 3499 && $quote->totalMinor === 9176, 'Catalog changes do not alter quote');
foreach ([[], ['blackout' => 0], ['blackout' => -1], ['blackout' => 11],
    ['blackout' => '2'], ['blackout' => 1.5], ['blackout' => ['price' => 1]],
    [42 => 1]] as $bad) {
    rejects(fn () => OrderQuote::calculate($bad, $catalog, 0, 0), InvalidArgumentException::class);
}
foreach (['unknown', 'retired'] as $sku) {
    rejects(fn () => OrderQuote::calculate([$sku => 1], $catalog, 0, 0), DomainException::class);
}
rejects(fn () => OrderQuote::calculate(['blackout' => 1], ['blackout' => $catalog['retired']], 0, 0), DomainException::class);
rejects(fn () => OrderQuote::calculate(['blackout' => 1], $catalog, -1, 0), InvalidArgumentException::class);
rejects(fn () => OrderQuote::calculate(['blackout' => 1], $catalog, 0, -1), InvalidArgumentException::class);
rejects(fn () => new CatalogItem('blackout', 'Blackout', 0, true), InvalidArgumentException::class);
rejects(fn () => OrderQuote::calculate(['expensive' => 10], [
    'expensive' => new CatalogItem('expensive', 'Test', 1000000, true),
], 1, 0), DomainException::class);
echo "Server-side order quote checks passed.\n";
