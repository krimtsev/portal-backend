<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User\ExternalAccessToken;
use App\Responses\JsonResponse;
use Closure;
use Illuminate\Http\Request;

final readonly class ExternalUserAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = ExternalAccessToken::findActive((string) $request->header('X-User-Token'));

        if ($token === null) {
            return JsonResponse::Send(null, trans('auth.session_invalid'), 401);
        }

        // Пользователь известен только этому запросу: guard и сессия портала не затрагиваются
        $request->setUserResolver(fn () => $token->user);
        $request->attributes->set('external_token', $token);

        return $next($request);
    }
}
