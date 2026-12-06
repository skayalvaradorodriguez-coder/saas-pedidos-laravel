<?php

namespace App\Services\Payments;

final class PaymentResult
{
    public function __construct(
        public readonly bool $approved,
        public readonly string $reference,
        public readonly ?string $cardLast4 = null,
        public readonly ?string $failureReason = null,
    ) {}
}
