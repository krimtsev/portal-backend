<?php

namespace Tests\Feature;

use App\Enums\Ticket\TicketSource;
use App\Enums\Ticket\TicketState;
use App\Models\Partner\Partner;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketFile;
use App\Models\User\User;
use App\Notifications\Ticket\TicketCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TicketRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['api_tokens.tokens' => [
            'service-token' => ['portal' => 'external', 'abilities' => ['external.access']],
        ]]);

        Storage::fake();
        Storage::fake('tickets');
        Notification::fake();

        $this->partner = Partner::create(['name' => 'Филиал 1', 'disabled' => false]);

        $this->user = User::create([
            'name'       => 'Иван',
            'login'      => 'ivanov',
            'password'   => 'secret-password',
            'role'       => 'user',
            'partner_id' => $this->partner->id,
        ]);
    }

    public function test_refund_goes_to_accounting(): void
    {
        $accountant = $this->userWithRole('support');
        $accountant->update(['email' => 'accounting@example.com']);
        $accountant->departments()->attach(9);

        $this->submit($this->refund([
            'files' => [
                UploadedFile::fake()->create('check.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('passport.jpg', 100, 'image/jpeg'),
            ],
        ]))->assertCreated()->assertJsonMissingPath('id');

        $ticket = Ticket::sole();

        $this->assertSame(TicketSource::External, $ticket->source);
        $this->assertNull($ticket->user_id);
        $this->assertNull($ticket->partner_id);
        $this->assertSame(9, $ticket->department_id);
        $this->assertSame(['name' => 'Пётр', 'phone' => '79991234567', 'code' => 'C-100', 'sum' => 5000], $ticket->attributes);
        $this->assertDatabaseCount('tickets_files', 2);
        Notification::assertSentTo($accountant, TicketCreatedNotification::class);
    }

    public function test_refund_is_accepted_without_message_and_files(): void
    {
        $this->submit($this->refund())->assertCreated();

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseHas('tickets_messages', ['user_id' => null, 'text' => null]);
        $this->assertDatabaseCount('tickets_files', 0);
    }

    public function test_refund_keeps_client_message(): void
    {
        $this->submit($this->refund(['message' => "Верните деньги.\r\n\r\n\r\nСертификат   не подошёл."]))
            ->assertCreated();

        $this->assertDatabaseHas('tickets_messages', [
            'user_id' => null,
            'text'    => "Верните деньги.\n\nСертификат не подошёл.",
        ]);
    }

    public function test_refund_message_cannot_carry_html(): void
    {
        $this->submit($this->refund(['message' => '<img src="x" onerror=\'alert(1)\'>']))->assertCreated();

        $this->assertDatabaseHas('tickets_messages', ['text' => '‹img src=”x” onerror=’alert(1)’›']);
    }

    public function test_refund_fields_are_cleaned(): void
    {
        $this->submit($this->refund([
            'name'  => '<b>Иванов  И.И.</b> (Анна-Мария)!',
            'phone' => '8 (999) 123-45-67',
            'code'  => '№ АБ_100-7',
            'sum'   => '5 000',
        ]))->assertCreated();

        $this->assertSame(
            ['name' => 'bИванов И.И.b Анна-Мария', 'phone' => '79991234567', 'code' => 'АБ100-7', 'sum' => 5000],
            Ticket::sole()->attributes
        );
    }

    #[DataProvider('realNames')]
    public function test_refund_keeps_real_name(string $name): void
    {
        $this->submit($this->refund(['name' => $name]))->assertCreated();

        $this->assertSame($name, Ticket::sole()->attributes['name']);
    }

    public static function realNames(): array
    {
        return [
            'апостроф'            => ["O'Brien"],
            'типографский'        => ['Д’Артаньян'],
            'инициалы и суффикс'  => ['Smith, John Jr.'],
            'диакритика'          => ['José Müller-Łukasz'],
            'казахский'           => ['Әсел Нұрланқызы'],
            'китайский'           => ['王小明'],
            'японский'            => ['ジョン・スミス'],
            'арабский'            => ['مُحَمَّد'],
            'хинди'               => ['प्रिया शर्मा'],
            'персидский'          => ["علی\u{200C}رضا"],
            'иврит'               => ['ג׳ורג׳'],
            'каталанский'         => ['Gal·la'],
            'цифры'               => ['Людовик 14'],
        ];
    }

    public function test_refund_sum_keeps_kopecks(): void
    {
        $cases = ['15.50' => 15.5, '15,50' => 15.5, '0.01' => 0.01, '5 000,99' => 5000.99, '5000.00' => 5000];

        foreach ($cases as $input => $expected) {
            $this->submit($this->refund(['sum' => (string) $input]))->assertCreated();

            $this->assertSame($expected, Ticket::latest('id')->first()->attributes['sum'], (string) $input);
        }
    }

    public function test_refund_sum_must_be_a_positive_number(): void
    {
        foreach (['0', '-5', '15.505', '5,000', '5.000,50', '5000 ₽', '1e3'] as $sum) {
            $this->submit($this->refund(['sum' => $sum]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['sum']);
        }

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_refund_with_nothing_left_after_cleaning_is_rejected(): void
    {
        $this->submit($this->refund(['name' => '...', 'phone' => 'нет', 'code' => '№', 'sum' => 'бесплатно']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'code', 'sum']);

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_refund_is_rejected(): void
    {
        $this->submit([])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'code', 'sum']);

        $pdf = fn (int $kilobytes = 100) => UploadedFile::fake()->create('doc.pdf', $kilobytes, 'application/pdf');
        $doc = UploadedFile::fake()->create('doc.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $invalidFiles = [
            'files.0' => [[$doc], [$pdf(5121)]],
            'files'   => [array_map(fn () => $pdf(), range(1, 6))],
        ];

        foreach ($invalidFiles as $error => $cases) {
            foreach ($cases as $files) {
                $this->submit($this->refund(['files' => $files]))
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors([$error]);
            }
        }

        $this->submit($this->refund(['message' => str_repeat('а', 2001)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        $this->postJson('/api/external/v1/tickets/refund', $this->refund())->assertUnauthorized();

        $this->assertDatabaseCount('tickets', 0);
    }

    #[DataProvider('rolesWithAccess')]
    public function test_refund_is_processed_by_allowed_roles(string $role): void
    {
        [$ticket, $file] = $this->refundWithFile();
        $url = "/api/v1/dashboard/tickets/ticket/{$ticket->id}";

        $this->actingAs($this->userWithRole($role));

        $this->postJson('/api/v1/dashboard/tickets/list', ['sortOrder' => 'desc'])
            ->assertOk()
            ->assertJsonCount(1, 'list')
            ->assertJsonPath('list.0.partner', null);
        $this->getJson('/api/v1/dashboard/tickets/export')->assertOk()->assertJsonCount(1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.is_external', true);
        $this->get("{$url}/download/{$file->name}")->assertOk();

        $this->postJson($url, $this->processing($ticket))->assertOk();

        $this->assertSame(TicketState::InProgress, $ticket->refresh()->state);
        $this->assertNull($ticket->partner_id);
        $this->assertDatabaseCount('tickets_messages', 2);

        $other = Ticket::create([
            'title'         => 'Тема',
            'type'          => 'general',
            'department_id' => 1,
            'partner_id'    => $this->partner->id,
            'user_id'       => $this->user->id,
            'state'         => TicketState::New,
        ]);

        $this->getJson("/api/v1/dashboard/tickets/ticket/{$other->id}/download/{$file->name}")->assertNotFound();
    }

    public static function rolesWithAccess(): array
    {
        return [
            'sysadmin'       => ['sysadmin'],
            'admin'          => ['admin'],
            'office_manager' => ['office_manager'],
            'support'        => ['support'],
        ];
    }

    public function test_refund_is_hidden_from_marketing(): void
    {
        [$ticket, $file] = $this->refundWithFile();
        $url = "/api/v1/dashboard/tickets/ticket/{$ticket->id}";

        $this->actingAs($this->userWithRole('marketing'));

        $this->postJson('/api/v1/dashboard/tickets/list', ['sortOrder' => 'desc'])->assertOk()->assertJsonCount(0, 'list');
        $this->getJson('/api/v1/dashboard/tickets/export')->assertOk()->assertJsonCount(0);
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, $this->processing($ticket))->assertForbidden();
        $this->getJson("{$url}/download/{$file->name}")->assertForbidden();
    }

    public function test_refund_is_hidden_from_portal(): void
    {
        [$ticket, $file] = $this->refundWithFile();
        $url = "/api/v1/tickets/ticket/{$ticket->id}";

        $this->actingAs($this->user);

        $this->getJson($url)->assertForbidden();
        $this->getJson("{$url}/download/{$file->name}")->assertForbidden();
    }

    public function test_access_depends_on_source_not_on_author(): void
    {
        $ticket = Ticket::create([
            'title'         => 'Тема',
            'type'          => 'general',
            'source'        => TicketSource::External,
            'department_id' => 1,
            'partner_id'    => $this->partner->id,
            'user_id'       => $this->user->id,
            'state'         => TicketState::New,
        ]);

        $this->actingAs($this->user);

        $this->getJson("/api/v1/tickets/ticket/{$ticket->id}")->assertForbidden();
        $this->postJson('/api/v1/tickets/list', ['sortOrder' => 'desc'])->assertOk()->assertJsonCount(0, 'list');
    }

    private function submit(array $data): TestResponse
    {
        return $this->post('/api/external/v1/tickets/refund', $data, ['Authorization' => 'Bearer service-token']);
    }

    private function refund(array $overrides = []): array
    {
        return array_merge([
            'name'  => 'Пётр',
            'phone' => '+79991234567',
            'code'  => 'C-100',
            'sum'   => 5000,
        ], $overrides);
    }

    private function refundWithFile(): array
    {
        $this->submit($this->refund([
            'files' => [UploadedFile::fake()->create('check.pdf', 100, 'application/pdf')],
        ]))->assertCreated();

        return [Ticket::sole(), TicketFile::sole()];
    }

    private function processing(Ticket $ticket): array
    {
        return [
            'title'         => $ticket->title,
            'department_id' => $ticket->department_id,
            'state'         => TicketState::InProgress->value,
            'message'       => 'Позвонили клиенту',
        ];
    }

    private function userWithRole(string $role): User
    {
        return User::create([
            'name'     => $role,
            'login'    => "test-{$role}",
            'password' => 'secret-password',
            'role'     => $role,
        ]);
    }
}
