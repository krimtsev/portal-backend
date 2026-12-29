<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\User\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExternalLoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Проверка логина и пароля без входа в guard портала
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            $this->reject(trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]));
        }

        $user = User::query()->where('login', $this->input('login'))->first();

        if (!$user || !Hash::check($this->input('password'), $user->password)) {
            RateLimiter::hit($key);

            $this->reject(trans('auth.failed'));
        }

        if ($user->disabled) {
            $this->reject(trans('auth.blocked'));
        }

        RateLimiter::clear($key);

        return $user;
    }

    /**
     * Все запросы приходят с IP внешнего сервиса, поэтому лимит считается только по логину
     */
    private function throttleKey(): string
    {
        return 'external-login|' . Str::transliterate(Str::lower((string) $this->string('login')));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['login' => $message]);
    }
}
