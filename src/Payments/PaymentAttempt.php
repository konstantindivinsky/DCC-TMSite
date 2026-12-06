<?php
declare(strict_types=1);

namespace Dcc\TmSite\Payments;

enum PaymentState: string
{
    case AwaitingApproval = 'awaiting_approval';
    case ReconciliationRequired = 'reconciliation_required';
    case Captured = 'captured';
}

enum CaptureStatus: string
{
    case Pending = 'pending';
    case Failed = 'failed';
    case Completed = 'completed';
}

/**
 * An observation produced ONLY by an authenticated server-to-provider lookup
 * or capture response. Never hydrate this from a browser return or webhook body.
 * The adapter must independently verify merchant identity and provider status.
 */
final readonly class CaptureObservation
{
    public function __construct(
        public string $provider,
        public string $environment,
        public string $providerOrderId,
        public string $merchantId,
        public string $currency,
        public int $amountMinor,
        public CaptureStatus $status,
        public ?string $captureId,
    ) {}
}

final class PaymentMismatch extends \DomainException {}

/**
 * Pure, immutable payment state transition. This is not a database repository
 * or authorization boundary. Persist transitions under an order lock, enforce
 * unique capture identifiers, and verify order ownership in the application layer.
 */
final readonly class PaymentAttempt
{
    private function __construct(
        public string $orderId,
        public string $provider,
        public string $environment,
        public string $providerOrderId,
        public string $merchantId,
        public string $currency,
        public int $amountMinor,
        public PaymentState $state,
        public ?string $captureId,
    ) {}

    public static function awaitingApproval(
        string $orderId,
        string $provider,
        string $environment,
        string $providerOrderId,
        string $merchantId,
        string $currency,
        int $amountMinor,
    ): self {
        foreach ([$orderId, $providerOrderId, $merchantId] as $id) {
            if ($id === '' || trim($id) !== $id || strlen($id) > 191) {
                throw new \InvalidArgumentException('Invalid payment identifier.');
            }
        }
        if (!preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $provider)
            || $environment !== 'sandbox'
            || $currency !== 'USD'
            || $amountMinor <= 0) {
            throw new \InvalidArgumentException('Unsupported payment configuration.');
        }

        return new self($orderId, $provider, $environment, $providerOrderId,
            $merchantId, $currency, $amountMinor, PaymentState::AwaitingApproval, null);
    }

    /**
     * An interrupted or ambiguous capture must be reconciled with the provider.
     * It must not reset a previously confirmed capture.
     */
    public function markAmbiguous(): self
    {
        if ($this->state === PaymentState::Captured ||
            $this->state === PaymentState::ReconciliationRequired) {
            return $this;
        }
        return $this->withState(PaymentState::ReconciliationRequired, null);
    }

    public function reconcile(CaptureObservation $observation): self
    {
        if ($observation->provider !== $this->provider
            || $observation->environment !== $this->environment
            || $observation->providerOrderId !== $this->providerOrderId
            || $observation->merchantId !== $this->merchantId
            || $observation->currency !== $this->currency
            || $observation->amountMinor !== $this->amountMinor) {
            throw new PaymentMismatch('Provider observation does not match the payment attempt.');
        }

        if ($observation->status !== CaptureStatus::Completed) {
            return $this->markAmbiguous();
        }

        $capture = $observation->captureId;
        if ($capture === null || $capture === '' || trim($capture) !== $capture
            || strlen($capture) > 191) {
            throw new PaymentMismatch('Completed capture is missing a valid identifier.');
        }

        if ($this->state === PaymentState::Captured) {
            if ($this->captureId !== $capture) {
                throw new PaymentMismatch('Conflicting completed capture identifier.');
            }
            return $this;
        }

        return $this->withState(PaymentState::Captured, $capture);
    }

    private function withState(PaymentState $state, ?string $captureId): self
    {
        return new self($this->orderId, $this->provider, $this->environment,
            $this->providerOrderId, $this->merchantId, $this->currency,
            $this->amountMinor, $state, $captureId);
    }
}
