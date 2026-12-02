<?php

namespace App\Models;

use App\Enums\FailureCode;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $reference
 * @property string $idempotency_key
 * @property string $amount
 * @property string|null $description
 * @property string|null $receiver_phone
 * @property string|null $receiver_name
 * @property PaymentStatus $status
 * @property FailureCode|null $failure_code
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 * @property LedgerEntry|null $ledgerEntry
 */
class Payment extends Model
{
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'string',
            'status' => PaymentStatus::class,
            'failure_code' => FailureCode::class,
            'processed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<LedgerEntry, $this> */
    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(LedgerEntry::class);
    }
}
