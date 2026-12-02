<?php

use App\Actions\ProcessPayment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

require __DIR__.'/../../vendor/autoload.php';

ini_set('display_errors', 'stderr');

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['logging.default' => 'null']);

[, $userId, $amount, $key] = $argv;

$errors = 0;
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$errors) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $errors++;
    }
});

$reference = null;
$status = null;
$exception = null;

try {
    $payment = app(ProcessPayment::class)->handle(
        User::query()->findOrFail((int) $userId),
        BigDecimal::of($amount),
        null,
        $key,
        '690000001',
        'Brice Talla',
    );
    $reference = $payment->reference;
    $status = $payment->status?->value;
} catch (Throwable $e) {
    $exception = $e::class;
}

fwrite(STDOUT, json_encode([
    'reference' => $reference,
    'status' => $status,
    'errors' => $errors,
    'exception' => $exception,
])."\n");
