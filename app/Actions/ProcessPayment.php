<?php

namespace App\Actions;

use App\Enums\FailureCode;
use App\Enums\LedgerType;
use App\Enums\PaymentStatus;
use App\Exceptions\IdempotencyConflict;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

class ProcessPayment
{
    public function handle(User $user, BigDecimal $amount, ?string $description, string $idempotencyKey, string $receiverPhone, string $receiverName): Payment
    {
        if (DB::transactionLevel() > 0) {
            throw new LogicException('ProcessPayment cannot run inside an outer transaction.');
        }

        $description = $description === '' ? null : $description;

        $payment = $this->claim($user->id, $amount, $description, $idempotencyKey, $receiverPhone, $receiverName);

        if (! BigDecimal::of($payment->amount)->isEqualTo($amount)
            || $payment->description !== $description
            || $payment->receiver_phone !== $receiverPhone
            || $payment->receiver_name !== $receiverName) {
            throw new IdempotencyConflict('This idempotency key was already used for a different request.');
        }

        if ($payment->status !== PaymentStatus::Pending) {
            return $payment;
        }

        try {
            $this->settle($payment->id);
        } catch (Throwable $e) {
            Log::error('Payment settlement failed.', ['reference' => $payment->reference, 'exception' => $e::class]);

            $this->markProcessingError($payment);
        }

        return Payment::query()->findOrFail($payment->id);
    }

    private function claim(int $userId, BigDecimal $amount, ?string $description, string $idempotencyKey, string $receiverPhone, string $receiverName): Payment
    {
        $now = now();

        DB::table('payments')->insertOrIgnore([
            'user_id' => $userId,
            'reference' => 'PAY-'.strtoupper((string) Str::ulid()),
            'idempotency_key' => $idempotencyKey,
            'amount' => Money::store($amount),
            'description' => $description,
            'receiver_phone' => $receiverPhone,
            'receiver_name' => $receiverName,
            'status' => PaymentStatus::Pending->value,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $payment = Payment::query()
            ->where('user_id', $userId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($payment === null) {
            throw new RuntimeException('The payment could not be claimed.');
        }

        return $payment;
    }

    private function settle(int $paymentId): void
    {
        DB::transaction(function () use ($paymentId): void {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::Pending) {
                return;
            }

            $user = User::query()->lockForUpdate()->findOrFail($payment->user_id);
            $amount = BigDecimal::of($payment->amount);
            $before = BigDecimal::of($user->balance);

            if ($before->isLessThan($amount)) {
                $this->fail($payment, FailureCode::InsufficientFunds);

                return;
            }

            $after = $before->minus($amount);

            $user->forceFill(['balance' => Money::store($after)])->save();

            $entry = new LedgerEntry;
            $entry->forceFill([
                'user_id' => $user->id,
                'payment_id' => $payment->id,
                'type' => LedgerType::Debit,
                'amount' => Money::store($amount),
                'balance_before' => Money::store($before),
                'balance_after' => Money::store($after),
            ])->save();

            $payment->forceFill([
                'status' => PaymentStatus::Completed,
                'processed_at' => now(),
            ])->save();
        });
    }

    private function markProcessingError(Payment $payment): void
    {
        try {
            DB::transaction(function () use ($payment): void {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                if ($locked->status === PaymentStatus::Pending) {
                    $this->fail($locked, FailureCode::ProcessingError);
                }
            });
        } catch (Throwable $e) {
            Log::critical('Payment could not be marked as failed.', ['reference' => $payment->reference, 'exception' => $e::class]);
        }
    }

    private function fail(Payment $payment, FailureCode $code): void
    {
        $payment->forceFill([
            'status' => PaymentStatus::Failed,
            'failure_code' => $code,
            'processed_at' => now(),
        ])->save();
    }
}
