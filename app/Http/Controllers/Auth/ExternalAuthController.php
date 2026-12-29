<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ExternalLoginRequest;
use App\Http\Resources\User\ExternalSessionResource;
use App\Models\User\ExternalAccessToken;
use App\Responses\JsonResponse;
use Illuminate\Http\Request;

final class ExternalAuthController extends Controller
{
    /**
     * Вход: выдаём токен пользователя
     */
    public function login(ExternalLoginRequest $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->authenticate();

        [$plainToken, $token] = ExternalAccessToken::issue($user);

        return JsonResponse::Send([
            'token'      => $plainToken,
            'expires_at' => $token->expires_at->toIso8601String(),
            ...(new ExternalSessionResource($user))->resolve(),
        ]);
    }

    /**
     * Проверка сессии
     */
    public function session(Request $request): \Illuminate\Http\JsonResponse
    {
        return JsonResponse::Send([
            'expires_at' => $request->attributes->get('external_token')->expires_at->toIso8601String(),
            ...(new ExternalSessionResource($request->user()))->resolve(),
        ]);
    }

    /**
     * Выход: удаляется только текущий токен
     */
    public function logout(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->attributes->get('external_token')->delete();

        return JsonResponse::Send(null, trans('auth.logout'));
    }
}
