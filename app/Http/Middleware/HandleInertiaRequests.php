<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $error = $request->session()->get('error');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user === null ? null : ['name' => $user->name, 'email' => $user->email],
            ],
            'flash' => [
                'error' => is_string($error) ? $error : null,
            ],
        ];
    }
}
