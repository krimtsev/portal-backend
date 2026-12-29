<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Responses\JsonResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->user()?->disabled) {
            return $next($request);
        }

        // Заблокированный пользователь: завершаем его сессию
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return JsonResponse::Send(null, trans('auth.blocked'), 401);
    }
}
