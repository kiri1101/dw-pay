<?php

namespace App\Http\Requests;

use App\Rules\CleanText;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string|ValidationRule>> */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', new CleanText, 'max:255', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required' => 'Veuillez saisir votre adresse e-mail.',
            'email.string' => 'Adresse e-mail invalide.',
            'email.max' => 'L\'adresse e-mail ne doit pas dépasser 255 caractères.',
            'email.email' => 'Adresse e-mail invalide.',
            'password.required' => 'Veuillez saisir votre mot de passe.',
            'password.string' => 'Mot de passe invalide.',
        ];
    }

    public function authenticate(): void
    {
        $email = Str::lower(trim($this->string('email')->toString()));
        $key = 'login:'.hash('sha256', $email.'|'.$this->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout($this));

            throw ValidationException::withMessages([
                'email' => 'Trop de tentatives de connexion. Réessayez dans '.RateLimiter::availableIn($key).' secondes.',
            ]);
        }

        $password = $this->string('password')->toString();

        if (! Auth::attempt(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => 'Identifiants incorrects.',
            ]);
        }

        RateLimiter::clear($key);
    }
}
