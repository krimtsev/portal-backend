<?php

namespace App\Observers\User;

use App\Models\User\ExternalAccessToken;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserObserver
{
    /**
     * Handle the User "created" event.
     */
    public function created(User $user): void
    {
        $accessData = request()->input('access', []);

        $user->access()->create([
            'location_map' => $accessData['location_map'] ?? false,
        ]);
    }

    /**
     * Handle the User "updated" event.
     */
    public function updated(User $user): void
    {
        if ($user->wasChanged('disabled') && $user->disabled) {
            $this->revokeAccess($user);
        }
    }

    /**
     * Handle the User "deleted" event.
     */
    public function deleted(User $user): void
    {
        //
    }

    /**
     * Handle the User "restored" event.
     */
    public function restored(User $user): void
    {
        //
    }

    /**
     * Handle the User "force deleted" event.
     */
    public function forceDeleted(User $user): void
    {
        //
    }

    /**
     * Завершаем все входы заблокированного пользователя, чтобы они не ожили после разблокировки
     */
    private function revokeAccess(User $user): void
    {
        DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $user->id)
            ->delete();

        ExternalAccessToken::query()->where('user_id', $user->id)->delete();

        // Чтобы не сработало «запомнить меня»
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();
    }
}
