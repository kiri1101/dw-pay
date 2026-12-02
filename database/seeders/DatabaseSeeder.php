<?php

namespace Database\Seeders;

use App\Actions\OpenAccount;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    private const PASSWORD = 'demo-password-only';

    public function run(OpenAccount $openAccount): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Le seeder est réservé aux environnements local et testing.');
        }

        $accounts = [
            ['Awa Ngono', 'awa@example.test', '100000'],
            ['Brice Talla', 'brice@example.test', '20000'],
            ['Carine Mbarga', 'carine@example.test', '1000.5'],
        ];

        foreach ($accounts as [$name, $email, $balance]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            $openAccount->handle($name, $email, self::PASSWORD, $balance);
        }
    }
}
