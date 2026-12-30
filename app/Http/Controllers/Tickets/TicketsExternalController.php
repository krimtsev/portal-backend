<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tickets;

use App\Enums\Ticket\TicketSource;
use App\Enums\Ticket\TicketState;
use App\Enums\Ticket\TicketType;
use App\Helpers\MessageHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\TicketRefundCreateRequest;
use App\Models\Department\Department;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketMessage;
use App\Models\User\User;
use App\Notifications\Ticket\TicketCreatedNotification;
use App\Responses\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Заявки из внешнего сервиса
 */
final class TicketsExternalController extends Controller
{
    /**
     * Создать заявление на возврат средств
     * Анонимная заявка без пользователя и филиала, уходит в бухгалтерию
     */
    public function createRefund(TicketRefundCreateRequest $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validated();
        $departmentId = Department::where('slug', 'office_manager')->valueOrFail('id');

        [$ticket, $ticketMessage] = DB::transaction(function () use ($data, $departmentId) {
            $ticket = Ticket::create([
                'title'      => 'Заявка на возврат средств',
                'attributes' => [
                    'name'  => $data['name'],
                    'phone' => $data['phone'],
                    'code'  => $data['code'],
                    'sum'   => (float) $data['sum'],
                ],
                'type'          => TicketType::Refund->value,
                'source'        => TicketSource::External,
                'department_id' => $departmentId,
                'partner_id'    => null,
                'user_id'       => null,
                'state'         => TicketState::New,
            ]);

            // Сообщение клиента без автора, к нему же крепятся файлы
            $ticketMessage = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id'   => null,
                'text'      => MessageHelper::sanitize(MessageHelper::normalize($data['message'] ?? null)),
            ]);

            return [$ticket, $ticketMessage];
        });

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                TicketsFilesController::add($ticket->id, $ticketMessage->id, $file);
            }
        }

        Notification::send(
            User::activeInDepartment($ticket->department_id)->get(),
            new TicketCreatedNotification($ticket, $ticketMessage)
        );

        return JsonResponse::Created();
    }
}
