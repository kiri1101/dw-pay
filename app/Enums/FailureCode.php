<?php

namespace App\Enums;

enum FailureCode: string
{
    case InsufficientFunds = 'INSUFFICIENT_FUNDS';
    case ProcessingError = 'PROCESSING_ERROR';
}
