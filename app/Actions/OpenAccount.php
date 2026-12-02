<?php

namespace App\Actions;

use App\Enums\LedgerType;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SensitiveParameter;

class OpenAccount
{
    public function handle(string $name, string $email, #[SensitiveParameter] string $password, string $balance): User
    {
        $opening = BigDecimal::of($balance);

        if ($opening->isNegative()) {
            throw new InvalidArgumentException('The opening balance cannot be negative.');
        }

        $stored = Money::store($opening);

        return DB::transaction(function () use ($name, $email, $password, $stored): User {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => Str::lower(trim($email)),
                'password' => $password,
                'balance' => $stored,
            ])->save();

            $entry = new LedgerEntry;
            $entry->forceFill([
                'user_id' => $user->id,
                'payment_id' => null,
                'type' => LedgerType::Opening,
                'amount' => $stored,
                'balance_before' => Money::store(BigDecimal::zero()),
                'balance_after' => $stored,
            ])->save();

            return $user;
        });
    }
}
