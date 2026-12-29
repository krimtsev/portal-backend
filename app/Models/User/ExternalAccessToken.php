<?php

declare(strict_types=1);

namespace App\Models\User;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Токен пользователя для внешнего сервиса.
 * Не связан с Sanctum и сессией портала, действует только на роутах external/v1.
 */
final class ExternalAccessToken extends Model
{
    use Prunable;

    protected $table = 'external_access_tokens';

    protected $fillable = [
        'user_id',
        'token_hash',
        'password_fingerprint',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Выпуск нового токена. Открытое значение нигде не сохраняется
     *
     * @return array{0: string, 1: self}
     */
    public static function issue(User $user): array
    {
        $plainToken = Str::random(64);

        $token = self::create([
            'user_id'              => $user->id,
            'token_hash'           => self::hash($plainToken),
            'password_fingerprint' => self::hash($user->password),
            'expires_at'           => now()->addMinutes(config('api_tokens.user_token_ttl')),
        ]);

        return [$plainToken, $token];
    }

    /**
     * Действующий токен незаблокированного пользователя, не менявшего пароль после входа
     */
    public static function findActive(string $plainToken): ?self
    {
        $token = self::query()
            ->with('user')
            ->where('token_hash', self::hash($plainToken))
            ->where('expires_at', '>', now())
            ->first();

        $user = $token?->user;

        if ($user === null || $user->disabled) {
            return null;
        }

        return hash_equals($token->password_fingerprint, self::hash($user->password)) ? $token : null;
    }

    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<=', now());
    }

    private static function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
