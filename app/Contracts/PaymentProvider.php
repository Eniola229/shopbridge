<?php

namespace App\Contracts;

use App\Models\Connection;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentProvider
{
    /** @return array{url: string, ref: ?string} the hosted page to send the buyer to */
    public function start(Connection $c, Payment $p, string $email, string $name, string $returnUrl): array;

    /** Asks the provider. @return ?array{amount_minor: int, currency: string} only when it is paid */
    public function verify(Connection $c, Payment $p): ?array;

    public function signed(Connection $c, Request $request): bool;

    /** Our reference inside a webhook body. */
    public function reference(array $body): ?string;
}
