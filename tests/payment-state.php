<?php
declare(strict_types=1);

require __DIR__ . '/../src/Payments/PaymentAttempt.php';
require __DIR__ . '/../src/Payments/PaymentGateway.php';

use Dcc\TmSite\Payments\CaptureObservation;
use Dcc\TmSite\Payments\CaptureStatus;
use Dcc\TmSite\Payments\PaymentAttempt;
use Dcc\TmSite\Payments\PaymentMismatch;
use Dcc\TmSite\Payments\PaymentState;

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
        check($e instanceof $exception, 'Unexpected exception class: ' . $e::class);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $exception);
}

$attempt = PaymentAttempt::awaitingApproval('order-demo', 'paypal', 'sandbox',
    'provider-demo', 'merchant-demo', 'USD', 3499);
function observation(
    CaptureStatus $status = CaptureStatus::Completed,
    ?string $capture = 'capture-demo',
    string $provider = 'paypal',
    string $environment = 'sandbox',
    string $order = 'provider-demo',
    string $merchant = 'merchant-demo',
    string $currency = 'USD',
    int $amount = 3499,
): CaptureObservation {
    return new CaptureObservation($provider, $environment, $order, $merchant,
        $currency, $amount, $status, $capture);
}

check($attempt->state === PaymentState::AwaitingApproval && $attempt->captureId === null, 'Initial state');
$uncertain = $attempt->markAmbiguous();
check($uncertain->state === PaymentState::ReconciliationRequired, 'Interrupted capture must reconcile');
check($uncertain->markAmbiguous() === $uncertain, 'Repeated ambiguity is stable');
foreach ([CaptureStatus::Pending, CaptureStatus::Failed] as $status) {
    $result = $attempt->reconcile(observation(status: $status, capture: null));
    check($result->state === PaymentState::ReconciliationRequired && $result->captureId === null, 'Noncompleted capture is not paid');
}
$paid = $uncertain->reconcile(observation());
check($paid->state === PaymentState::Captured && $paid->captureId === 'capture-demo', 'Verified completed capture');
check($attempt->state === PaymentState::AwaitingApproval, 'Original attempt immutable');
check($paid->reconcile(observation()) === $paid, 'Duplicate observation is a no-op');
check($paid->reconcile(observation(status: CaptureStatus::Pending, capture: null)) === $paid, 'Delayed pending event cannot downgrade capture');
check($paid->markAmbiguous() === $paid, 'Ambiguous retry cannot downgrade capture');

foreach ([
    observation(provider: 'other'),
    observation(environment: 'live'),
    observation(order: 'wrong'),
    observation(merchant: 'wrong'),
    observation(currency: 'EUR'),
    observation(amount: 3498),
    observation(amount: 3500),
    observation(capture: null),
    observation(capture: ' '),
] as $bad) {
    rejects(fn () => $attempt->reconcile($bad), PaymentMismatch::class);
}
rejects(fn () => $paid->reconcile(observation(capture: 'different')), PaymentMismatch::class);
rejects(fn () => $paid->reconcile(observation(amount: 1)), PaymentMismatch::class);
rejects(fn () => PaymentAttempt::awaitingApproval('o','paypal','live','p','m','USD',1), InvalidArgumentException::class);
rejects(fn () => PaymentAttempt::awaitingApproval('o','paypal','sandbox','p','m','USD',0), InvalidArgumentException::class);
rejects(fn () => PaymentAttempt::awaitingApproval('o','paypal','sandbox','p','m','EUR',1), InvalidArgumentException::class);
rejects(fn () => PaymentAttempt::awaitingApproval('','paypal','sandbox','p','m','USD',1), InvalidArgumentException::class);
echo "Payment state transition checks passed.\n";
