<?php

namespace Tests\Feature;

use App\Models\User\ExternalAccessToken;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class BlockedUserAccessTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = ['Origin' => 'http://localhost'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'session.driver'   => 'database',
            'sanctum.stateful' => ['localhost'],
        ]);

        Storage::fake();

        $this->user = $this->createUser('admin', 'sysadmin');
    }

    public function test_block_ends_portal_session_and_remember_me(): void
    {
        $cookies = $this->portalLogin();

        $this->portalGet('/api/v1/user-data', $cookies)->assertOk();

        // Без сессии вход восстанавливается по «запомнить меня»
        DB::table('sessions')->delete();
        $this->portalGet('/api/v1/user-data', $cookies)->assertOk();
        $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);

        $this->user->refresh()->update(['disabled' => true]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
        $this->portalGet('/api/v1/user-data', $cookies)->assertUnauthorized();

        $this->user->update(['disabled' => false]);

        $this->portalGet('/api/v1/user-data', $cookies)->assertUnauthorized();
    }

    public function test_block_from_dashboard_revokes_access_of_that_user_only(): void
    {
        $employee = $this->createUser('employee', 'user');

        foreach ([$this->user, $employee] as $user) {
            ExternalAccessToken::issue($user);

            DB::table('sessions')->insert([
                'id'            => "session-{$user->id}",
                'user_id'       => $user->id,
                'payload'       => '',
                'last_activity' => time(),
            ]);
        }

        $this->actingAs($this->user)
            ->putJson("/api/v1/dashboard/users/user/{$employee->id}", ['disabled' => true])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertDatabaseMissing('external_access_tokens', ['user_id' => $employee->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
        $this->assertDatabaseHas('external_access_tokens', ['user_id' => $this->user->id]);
    }

    private function createUser(string $login, string $role): User
    {
        return User::create([
            'name'     => $login,
            'login'    => $login,
            'password' => 'secret-password',
            'role'     => $role,
        ]);
    }

    /**
     * Вход в портал с «запомнить меня»
     *
     * @return array<string, string> cookies сессии и «запомнить меня»
     */
    private function portalLogin(): array
    {
        $response = $this->postJson('/api/v1/login', [
            'login'    => 'admin',
            'password' => 'secret-password',
            'remember' => true,
        ], self::ORIGIN)->assertOk();

        $names = [config('session.cookie'), Auth::guard('web')->getRecallerName()];

        return collect($names)
            ->mapWithKeys(fn (string $name) => [$name => $response->getCookie($name)->getValue()])
            ->all();
    }

    private function portalGet(string $uri, array $cookies): TestResponse
    {
        // Каждый запрос как новый: без пользователя и сессии, оставшихся в памяти от предыдущего
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        return $this->withCredentials()->withCookies($cookies)->getJson($uri, self::ORIGIN);
    }
}
