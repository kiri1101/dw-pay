<?php

namespace App\Enums;

enum LedgerType: string
{
    case Opening = 'OPENING';
    case Debit = 'DEBIT';
}
