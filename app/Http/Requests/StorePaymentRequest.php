<?php

namespace App\Http\Requests;

use App\Rules\CleanText;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    private ?BigDecimal $parsedAmount = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string|ValidationRule>> */
    public function rules(): array
    {
        return [
            'amount' => ['bail', 'required', 'string', new CleanText],
            'description' => ['bail', 'nullable', 'string', new CleanText, 'max:140'],
            'receiver_phone' => ['bail', 'required', 'string', new CleanText, 'regex:/^[0-9]{8,15}$/D'],
            'receiver_name' => ['bail', 'required', 'string', new CleanText, 'max:120'],
            'idempotency_key' => ['bail', 'required', 'string', new CleanText, 'uuid'],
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
            'receiver_phone.required' => 'Veuillez saisir le numéro de téléphone du bénéficiaire.',
            'receiver_phone.string' => 'Numéro de téléphone invalide.',
            'receiver_phone.regex' => 'Le numéro de téléphone doit contenir de 8 à 15 chiffres.',
            'receiver_name.required' => 'Veuillez saisir le nom complet du bénéficiaire.',
            'receiver_name.string' => 'Nom du bénéficiaire invalide.',
            'receiver_name.max' => 'Le nom ne doit pas dépasser 120 caractères.',
            'idempotency_key.required' => 'Clé d\'idempotence manquante.',
            'idempotency_key.string' => 'Clé d\'idempotence invalide.',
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

    public function receiverPhone(): string
    {
        return $this->string('receiver_phone')->toString();
    }

    public function receiverName(): string
    {
        return $this->string('receiver_name')->toString();
    }

    public function idempotencyKey(): string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) ? $value : '';
    }
}
