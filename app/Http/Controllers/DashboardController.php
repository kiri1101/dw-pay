<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const PER_PAGE = 15;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $balance = User::query()->whereKey($user->getKey())->value('balance');

        $total = $user->payments()->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($this->requestedPage($request), $lastPage);

        $paginator = $user->payments()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return Inertia::render('Dashboard', [
            'balance' => is_string($balance) ? $balance : '0',
            'stats' => [
                'completed' => $user->payments()->where('status', PaymentStatus::Completed)->count(),
                'failed' => $user->payments()->where('status', PaymentStatus::Failed)->count(),
            ],
            'payments' => [
                'data' => $paginator->getCollection()
                    ->map(fn (Payment $payment): array => PaymentController::row($payment))
                    ->values()
                    ->all(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    private function requestedPage(Request $request): int
    {
        $page = $request->query('page');

        if (! is_string($page) || ! ctype_digit($page) || strlen($page) > 9) {
            return 1;
        }

        return max(1, (int) $page);
    }
}
