<?php

namespace App\Models;

use App\Enums\LedgerType;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property int|null $payment_id
 * @property LedgerType $type
 * @property string $amount
 * @property string $balance_before
 * @property string $balance_after
 */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'amount' => 'string',
            'balance_before' => 'string',
            'balance_after' => 'string',
        ];
    }
}
