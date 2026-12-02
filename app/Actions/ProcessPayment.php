<?php

namespace App\Actions;

use App\Models\Payment;
use App\Models\User;
use Brick\Math\BigDecimal;

class ProcessPayment
{
    public function handle(User $user, BigDecimal $amount, ?string $description, string $idempotencyKey): Payment
    {
        return new Payment;
    }
}
