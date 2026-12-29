<?php

namespace Tests\Feature;

use App\Models\Partner\Partner;
use App\Models\User\ExternalAccessToken;
use App\Models\User\User;
use App\Notifications\Ticket\TicketCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ExternalApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Partner $partner;

    private Partner $groupPartner;

    private Partner $foreignPartner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['api_tokens.tokens' => [
            'service-token' => ['portal' => 'external', 'abilities' => ['external.access']],
            'partner-token' => ['portal' => 'partner', 'abilities' => ['partner.read']],
        ]]);

        Storage::fake();
        Storage::fake('tickets');
        Notification::fake();

        $groupId = DB::table('partner_groups')->insertGetId(['title' => 'Группа']);

        $this->partner = Partner::create(['name' => 'Филиал 1', 'group_id' => $groupId, 'disabled' => false]);
        $this->groupPartner = Partner::create(['name' => 'Филиал 2', 'group_id' => $groupId, 'disabled' => false]);
        $this->foreignPartner = Partner::create(['name' => 'Чужой филиал', 'disabled' => false]);

        $this->user = User::create([
            'name'       => 'Иван',
            'login'      => 'ivanov',
            'password'   => 'secret-password',
            'role'       => 'user',
            'partner_id' => $this->partner->id,
        ]);
    }

    public function test_login_returns_token_role_and_partners(): void
    {
        $response = $this->login()
            ->assertOk()
            ->assertJsonPath('user.login', 'ivanov')
            ->assertJsonPath('user.role', 'user')
            ->assertJsonPath('partner.id', $this->partner->id)
            ->assertJsonCount(2, 'partners')
            ->assertJsonStructure(['token', 'expires_at']);

        $this->assertDatabaseMissing('external_access_tokens', ['token_hash' => $response->json('token')]);
        $this->assertGuest('web');
    }

    public function test_login_is_rejected(): void
    {
        $credentials = ['login' => 'ivanov', 'password' => 'secret-password'];

        $this->postJson('/api/external/v1/login', $credentials)->assertUnauthorized();
        $this->postJson('/api/external/v1/login', $credentials, ['Authorization' => 'Bearer partner-token'])->assertForbidden();
        $this->login('wrong')->assertUnprocessable();
        $this->post('/api/external/v1/login', [], $this->headers())->assertUnprocessable();

        $this->user->update(['disabled' => true]);
        $this->login()->assertUnprocessable();

        $this->assertDatabaseCount('external_access_tokens', 0);
    }

    public function test_login_is_limited_after_five_failures(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->login('wrong')->assertUnprocessable();
        }

        $this->login()->assertUnprocessable();
    }

    public function test_logout_removes_only_current_token(): void
    {
        $first = $this->login()->json('token');
        $second = $this->login()->json('token');

        $this->getJson('/api/external/v1/session', $this->headers($first))
            ->assertOk()
            ->assertJsonPath('user.id', $this->user->id)
            ->assertJsonMissingPath('token');

        $this->postJson('/api/external/v1/logout', [], $this->headers($first))->assertOk();

        $this->getJson('/api/external/v1/session', $this->headers($first))->assertUnauthorized();
        $this->getJson('/api/external/v1/session', $this->headers($second))->assertOk();
    }

    public function test_token_stops_working(): void
    {
        $token = $this->login()->json('token');

        $this->user->update(['disabled' => true]);
        $this->getJson('/api/external/v1/session', $this->headers($token))->assertUnauthorized();

        $this->user->update(['disabled' => false]);
        $this->getJson('/api/external/v1/session', $this->headers($token))->assertUnauthorized();

        $token = $this->login()->json('token');
        $this->user->update(['password' => 'another-password']);
        $this->getJson('/api/external/v1/session', $this->headers($token))->assertUnauthorized();

        $token = $this->login('another-password')->json('token');
        $this->travel(25)->hours();
        $this->getJson('/api/external/v1/session', $this->headers($token))->assertUnauthorized();

        $this->artisan('model:prune', ['--model' => [ExternalAccessToken::class]])->assertSuccessful();
        $this->assertDatabaseCount('external_access_tokens', 0);
    }

    public function test_ticket_is_created_for_own_partner(): void
    {
        $token = $this->login()->json('token');

        $response = $this->post('/api/external/v1/tickets', $this->ticket([
            'files' => [UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')],
        ]), $this->headers($token))->assertCreated();

        $this->assertDatabaseHas('tickets', [
            'id'         => $response->json('id'),
            'user_id'    => $this->user->id,
            'partner_id' => $this->partner->id,
        ]);
        $this->assertDatabaseCount('tickets_files', 1);
        Notification::assertSentTo($this->user, TicketCreatedNotification::class);

        $this->postJson('/api/external/v1/tickets', $this->ticket(['partner_id' => $this->groupPartner->id]), $this->headers($token))
            ->assertCreated();
    }

    public function test_ticket_is_rejected(): void
    {
        $token = $this->login()->json('token');

        $this->postJson('/api/external/v1/tickets', $this->ticket(['partner_id' => $this->foreignPartner->id]), $this->headers($token))
            ->assertForbidden();

        $this->post('/api/external/v1/tickets', ['title' => 'Тема'], $this->headers($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message', 'department_id', 'type']);

        $this->postJson('/api/external/v1/tickets', $this->ticket(), $this->headers())->assertUnauthorized();

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_external_token_does_not_open_portal(): void
    {
        $token = $this->login()->json('token');

        $this->getJson('/api/v1/user-data', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
        $this->getJson('/api/v1/user-data', $this->headers($token))->assertUnauthorized();
        $this->postJson('/api/v1/tickets/ticket', $this->ticket(), $this->headers($token))->assertUnauthorized();
        $this->assertGuest('web');
    }

    private function login(string $password = 'secret-password'): TestResponse
    {
        return $this->postJson('/api/external/v1/login', ['login' => 'ivanov', 'password' => $password], $this->headers());
    }

    private function headers(?string $userToken = null): array
    {
        return array_filter([
            'Authorization' => 'Bearer service-token',
            'X-User-Token'  => $userToken,
        ]);
    }

    private function ticket(array $overrides = []): array
    {
        return array_merge([
            'title'         => 'Тема',
            'message'       => 'Текст заявки',
            'department_id' => 1,
            'type'          => 'general',
        ], $overrides);
    }
}
