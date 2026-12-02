<?php

namespace App\Http\Controllers;

use App\Actions\ProcessPayment;
use App\Exceptions\IdempotencyConflict;
use App\Http\Requests\StorePaymentRequest;
use App\Models\Payment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    private const NOT_FOUND = 'Aucun paiement ne correspond à cette référence.';

    private const REFERENCE_PATTERN = '/^PAY-[0-9A-HJKMNP-TV-Z]{26}$/D';

    public function store(StorePaymentRequest $request, ProcessPayment $process): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $known = $user->payments()->where('idempotency_key', $request->idempotencyKey())->exists();
        $balance = User::query()->whereKey($user->getKey())->value('balance');

        if (! $known && $request->amount()->isGreaterThan(BigDecimal::of(is_string($balance) ? $balance : '0'))) {
            return back()->withErrors([
                'amount' => "Le solde est insuffisant. Aucun paiement n'a été créé.",
            ]);
        }

        try {
            $payment = $process->handle(
                $user,
                $request->amount(),
                $request->descriptionValue(),
                $request->idempotencyKey(),
                $request->receiverPhone(),
                $request->receiverName(),
            );
        } catch (IdempotencyConflict) {
            return back()->withErrors([
                'idempotency_key' => "Cette demande a déjà été envoyée avec un autre montant, une autre description ou un autre bénéficiaire. Vérifiez l'historique avant de payer à nouveau.",
            ]);
        }

        return redirect()->route('payments.show', ['reference' => $payment->reference], 303);
    }

    public function show(Request $request, string $reference): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        if (preg_match(self::REFERENCE_PATTERN, $reference) !== 1) {
            throw (new ModelNotFoundException)->setModel(Payment::class);
        }

        $payment = $user->payments()
            ->with('ledgerEntry')
            ->where('reference', $reference)
            ->firstOrFail();

        return Inertia::render('PaymentShow', [
            'payment' => self::detail($payment),
        ]);
    }

    public function search(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $input = $request->query('reference');
        $reference = is_string($input) ? strtoupper(trim($input)) : '';

        $found = preg_match(self::REFERENCE_PATTERN, $reference) === 1
            && $user->payments()->where('reference', $reference)->exists();

        if (! $found) {
            return redirect()->route('dashboard')->with('error', self::NOT_FOUND);
        }

        return redirect()->route('payments.show', ['reference' => $reference]);
    }

    /**
     * @return array{reference: string, amount: string, description: string|null, receiverPhone: string|null, receiverName: string|null, status: string, failureCode: string|null, createdAt: string}
     */
    public static function row(Payment $payment): array
    {
        return [
            'reference' => $payment->reference,
            'amount' => $payment->amount,
            'description' => $payment->description,
            'receiverPhone' => $payment->receiver_phone,
            'receiverName' => $payment->receiver_name,
            'status' => $payment->status->value,
            'failureCode' => $payment->failure_code?->value,
            'createdAt' => $payment->created_at->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array{reference: string, amount: string, description: string|null, receiverPhone: string|null, receiverName: string|null, status: string, failureCode: string|null, createdAt: string, idempotencyKey: string, processedAt: string|null, balanceBefore: string|null, balanceAfter: string|null}
     */
    private static function detail(Payment $payment): array
    {
        return self::row($payment) + [
            'idempotencyKey' => $payment->idempotency_key,
            'processedAt' => $payment->processed_at?->toIso8601ZuluString(),
            'balanceBefore' => $payment->ledgerEntry?->balance_before,
            'balanceAfter' => $payment->ledgerEntry?->balance_after,
        ];
    }
}
