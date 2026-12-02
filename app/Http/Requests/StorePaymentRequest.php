<?php

namespace App\Http\Requests;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    private ?BigDecimal $parsedAmount = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:140'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => 'Veuillez saisir un montant.',
            'amount.string' => 'Montant invalide.',
            'description.string' => 'Description invalide.',
            'description.max' => 'La description ne doit pas dépasser 140 caractères.',
            'idempotency_key.required' => 'Clé d\'idempotence manquante.',
            'idempotency_key.uuid' => 'Clé d\'idempotence invalide.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('amount')) {
                    return;
                }

                $parsed = Money::parse($this->string('amount')->toString());

                if ($parsed === null) {
                    $validator->errors()->add('amount', 'Montant invalide.');

                    return;
                }

                $this->parsedAmount = $parsed;
            },
        ];
    }

    public function amount(): BigDecimal
    {
        return $this->parsedAmount ?? BigDecimal::zero();
    }

    public function descriptionValue(): ?string
    {
        $value = $this->validated('description');

        return is_string($value) ? $value : null;
    }

    public function idempotencyKey(): string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) ? $value : '';
    }
}
