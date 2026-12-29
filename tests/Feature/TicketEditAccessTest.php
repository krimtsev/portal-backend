<?php

namespace Tests\Feature;

use App\Enums\Ticket\TicketState;
use App\Models\Partner\Partner;
use App\Models\Ticket\Ticket;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TicketEditAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        Notification::fake();

        $this->partner = Partner::create(['name' => 'Филиал 1', 'disabled' => false]);

        $this->user = User::create([
            'name'       => 'Админ',
            'login'      => 'admin',
            'password'   => 'secret-password',
            'role'       => 'sysadmin',
            'partner_id' => $this->partner->id,
        ]);

        $this->actingAs($this->user);
    }

    #[DataProvider('finishedStates')]
    public function test_finished_ticket_cannot_be_changed(TicketState $state): void
    {
        $ticket = $this->ticket($state);

        $this->assertTrue(Lang::has('ticket.not_editable'));
        $this->assertTrue(Lang::has('ticket.not_modifiable'));

        $this->postJson("/api/v1/tickets/ticket/{$ticket->id}/message", ['message' => 'Ответ'])
            ->assertForbidden()
            ->assertJsonPath('message', trans('ticket.not_editable'));

        $this->deleteJson("/api/v1/tickets/ticket/{$ticket->id}")
            ->assertForbidden()
            ->assertJsonPath('message', trans('ticket.not_modifiable'));

        $this->postJson("/api/v1/dashboard/tickets/ticket/{$ticket->id}", $this->update(TicketState::InProgress))
            ->assertForbidden()
            ->assertJsonPath('message', trans('ticket.not_editable'));

        $this->assertSame($state, $ticket->refresh()->state);
        $this->assertDatabaseCount('tickets_messages', 0);
    }

    #[DataProvider('activeStates')]
    public function test_active_ticket_can_be_changed(TicketState $state): void
    {
        $ticket = $this->ticket($state);

        $this->postJson("/api/v1/tickets/ticket/{$ticket->id}/message", ['message' => 'Ответ'])->assertOk();
        $this->postJson("/api/v1/dashboard/tickets/ticket/{$ticket->id}", $this->update($state))->assertOk();
        $this->deleteJson("/api/v1/tickets/ticket/{$ticket->id}")->assertOk();

        $this->assertSame(TicketState::Closed, $ticket->refresh()->state);
    }

    public static function finishedStates(): array
    {
        return [
            'success' => [TicketState::Success],
            'closed'  => [TicketState::Closed],
            'cancel'  => [TicketState::Cancel],
        ];
    }

    public static function activeStates(): array
    {
        return [
            'new'         => [TicketState::New],
            'in_progress' => [TicketState::InProgress],
            'waiting'     => [TicketState::Waiting],
        ];
    }

    private function ticket(TicketState $state): Ticket
    {
        return Ticket::create([
            'title'         => 'Тема',
            'type'          => 'general',
            'department_id' => 1,
            'partner_id'    => $this->partner->id,
            'user_id'       => $this->user->id,
            'state'         => $state,
        ]);
    }

    private function update(TicketState $state): array
    {
        return [
            'title'         => 'Тема',
            'department_id' => 1,
            'partner_id'    => $this->partner->id,
            'state'         => $state->value,
        ];
    }
}
