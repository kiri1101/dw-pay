<?php

namespace App\Actions;

use App\Models\User;
use SensitiveParameter;

class OpenAccount
{
    public function handle(string $name, string $email, #[SensitiveParameter] string $password, string $balance): User
    {
        return new User;
    }
}
