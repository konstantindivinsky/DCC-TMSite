<?php
declare(strict_types=1);

namespace Dcc\TmSite\Payments;

/**
 * Initial reconciliation/capture port. A future hosted-order creation port and
 * webhook/refund ports require separate contracts and integration tests.
 *
 * Implementations must use authenticated provider APIs, never trust client
 * data, reject a mismatched adapter/environment, and use a stable persisted
 * idempotency key for capture retries. Network ambiguity must be surfaced to
 * the caller, which must retrieve provider state before retrying.
 */
interface PaymentGateway
{
    public function retrieveCapture(PaymentAttempt $attempt): CaptureObservation;

    public function capture(PaymentAttempt $attempt, string $idempotencyKey): CaptureObservation;
}
