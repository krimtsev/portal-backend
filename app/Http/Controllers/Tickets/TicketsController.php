<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tickets;

use App\Enums\Ticket\TicketState;
use App\Enums\Ticket\TicketType;
use App\Helpers\Pagination\Pagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\TicketCreateRequest;
use App\Http\Requests\Ticket\TicketExternalCreateRequest;
use App\Http\Requests\Ticket\TicketUpdateMessageRequest;
use App\Http\Requests\Ticket\TicketUpdateRequest;
use App\Http\Resources\Ticket\TicketExportResource;
use App\Http\Resources\Ticket\TicketListResource;
use App\Http\Resources\Ticket\TicketResource;
use App\Models\Partner\Partner;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketMessage;
use App\Models\User\User;
use App\Notifications\Ticket\TicketCreatedNotification;
use App\Notifications\Ticket\TicketUpdatedNotification;
use App\Responses\JsonResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class TicketsController extends Controller
{
    private function isDashboard(): bool
    {
        return (bool) request()->attributes->get('is_dashboard', false);
    }

    private function getPartnerIds(): array
    {
        $user = auth()->user();
        if (!$user || !$user->partner_id) {
            return [];
        }

        $partner = Partner::with('group.partners')->find($user->partner_id);
        if (!$partner) {
            return [];
        }

        return $partner->group
            ? $partner->group->partners->pluck('id')->toArray()
            : [$partner->id];
    }

    private function ticketAccess(Ticket $ticket): bool
    {
        if (!$this->isDashboard()) {
            if (!in_array($ticket->partner_id, $this->getPartnerIds())) {
                return false;
            }
        }

        return true;
    }

    private function sendTicketNotification(Ticket $ticket, mixed $notification): void
    {
        $departmentUsers = User::activeInDepartment($ticket->department_id)->get();

        $ticketCreator = User::find($ticket->user_id);

        if ($ticketCreator) {
            $users = $departmentUsers->push($ticketCreator)->unique('id');
        } else {
            $users = $departmentUsers;
        }

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }

    private function paginatedList(Builder $query, Request $request): \Illuminate\Http\JsonResponse
    {
        $showDeleted = filter_var($request->input('show_deleted', false), FILTER_VALIDATE_BOOLEAN);

        if (!$showDeleted) {
            $query->whereNull('tickets.deleted_at');
        }

        $query->with([
            'partner:id,name',
            'user:id,login,name',
        ])
            ->select(
                'id',
                'title',
                'department_id',
                'partner_id',
                'user_id',
                'state',
                'created_at',
            )
            ->selectSub(
                DB::table('tickets_messages')
                    ->selectRaw('MAX(tickets_messages.created_at)')
                    ->whereColumn('tickets_messages.ticket_id', 'tickets.id')
                    ->whereNull('tickets_messages.deleted_at'),
                'last_message_at'
            )
            ->orderBy('tickets.created_at', 'desc');

        $result = Pagination::paginate(
            $query,
            $request,
            ['title'],
            ['id'],
            ['department_id', 'partner_id', 'state'],
        );

        $result['list'] = TicketListResource::collection($result['list']);

        return JsonResponse::Send($result);
    }

    /**
     * Получить список
     */
    public function list(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = Ticket::query();

        if (!$this->isDashboard()) {
            $allowedIds = $this->getPartnerIds();

            if (empty($allowedIds)) {
                return JsonResponse::Send([
                    'list' => [],
                ]);
            }

            $query->whereIn('partner_id', $allowedIds);
        }

        return $this->paginatedList(
            $query,
            $request
        );
    }

    /**
     * Получить заявление по id
     */
    public function get(Request $request, Ticket $ticket): \Illuminate\Http\JsonResponse
    {
        if (!$this->ticketAccess($ticket)) {
            return JsonResponse::Forbidden();
        }

        $ticket->load([
            'partner:id,name',
            'user:id,name,login',
            'messages.user:id,name,login',
            'messages.files',
            'events.user:id,name,login',
        ]);

        return JsonResponse::Send([
            'data' => new TicketResource($ticket),
        ]);
    }

    /**
     * Создать заявление
     */
    public function create(TicketCreateRequest $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validated();

        if (!$this->isDashboard()) {
            $allowedIds = $this->getPartnerIds();

            if (!in_array($data['partner_id'], $allowedIds)) {
                return JsonResponse::Forbidden();
            }
        }

        [$ticket, $ticketMessage] = DB::transaction(function () use ($data) {
            $userId = Auth::id();

            $attributes = $this->prepareAttributes($data);

            $ticketPayload = [
                'title'         => $data['title'],
                'attributes'    => $attributes,
                'type'          => $data['type'],
                'department_id' => $data['department_id'],
                'partner_id'    => $data['partner_id'],
                'user_id'       => $userId,
                'state'         => TicketState::New,
            ];

            $ticket = Ticket::create($ticketPayload);

            $ticketMessagePayload = [
                'ticket_id' => $ticket->id,
                'user_id'   => $userId,
                'text'      => $this->normalizeMessage($data['message']),
            ];

            $ticketMessage = TicketMessage::create($ticketMessagePayload);

            return [$ticket, $ticketMessage];
        });

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                TicketsFilesController::add($ticket->id, $ticketMessage->id, $file);
            }
        }

        $this->sendTicketNotification(
            $ticket,
            new TicketCreatedNotification($ticket, $ticketMessage)
        );

        return JsonResponse::Created();
    }

    /**
     * Создать заявление из внешнего сервиса
     * Пользователь берётся из запроса
     */
    public function createExternal(TicketExternalCreateRequest $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $partnerId = (int) ($data['partner_id'] ?? $user->partner_id);

        if (!in_array($partnerId, $user->allowedPartnerIds(), true)) {
            return JsonResponse::Forbidden();
        }

        [$ticket, $ticketMessage] = DB::transaction(function () use ($data, $user, $partnerId) {
            $ticket = Ticket::create([
                'title'         => "Заявка на возврат средств",
                'attributes'    => $this->prepareAttributes($data),
                'type'          => TicketType::Refund->value,
                'department_id' => $data['department_id'],
                'partner_id'    => $partnerId,
                'user_id'       => $user->id,
                'state'         => TicketState::New,
            ]);

            $ticketMessage = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id'   => $user->id,
                'text'      => $this->normalizeMessage($data['message']),
            ]);

            return [$ticket, $ticketMessage];
        });

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                TicketsFilesController::add($ticket->id, $ticketMessage->id, $file);
            }
        }

        $this->sendTicketNotification(
            $ticket,
            new TicketCreatedNotification($ticket, $ticketMessage)
        );

        return JsonResponse::Created(['id' => $ticket->id]);
    }

    /**
     * Обновить заявление
     * Выполняется только для активного статуса [new, in_progress, waiting]
     */
    public function update(TicketUpdateRequest $request, Ticket $ticket): \Illuminate\Http\JsonResponse
    {
        if (!$this->ticketAccess($ticket)) {
            return JsonResponse::Forbidden();
        }

        if (!$this->canEdit($ticket)) {
            return JsonResponse::Forbidden(trans('ticket.not_editable'));
        }

        $data = $request->validated();
        $userId = Auth::id();
        $ticketMessage = null;

        DB::transaction(function () use ($ticket, $data, $request, $userId, &$ticketMessage) {
            $original = clone $ticket;

            $ticket->update([
                'title'         => $data['title'],
                'department_id' => $data['department_id'],
                'partner_id'    => $data['partner_id'],
                'state'         => $data['state'],
            ]);

            if (!empty($data['message']) || $request->hasFile('files')) {
                $ticketMessagePayload = [
                    'ticket_id' => $ticket->id,
                    'user_id'   => $userId,
                    'text'      => $this->normalizeMessage($data['message']),
                ];

                $ticketMessage = TicketMessage::create($ticketMessagePayload);

                if ($request->hasFile('files')) {
                    foreach ($request->file('files') as $file) {
                        TicketsFilesController::add($ticket->id, $ticketMessage->id, $file);
                    }
                }
            }

            $eventsController = new TicketsEventsController();
            $eventsController->create($original, $ticket);
        });

        $isStatusChanged = $ticket->wasChanged('state');

        if ($ticketMessage || $isStatusChanged) {
            $this->sendTicketNotification(
                $ticket,
                new TicketUpdatedNotification(
                    $ticket,
                    $ticketMessage,
                    $isStatusChanged,
                )
            );
        }

        $ticketsController = new TicketsController();

        return $ticketsController->get(new Request(), $ticket);
    }

    /**
     * Обновление сообщения
     * Выполняется пользователем, ожидает только сообщение и файлы
     */
    public function updateMessage(TicketUpdateMessageRequest $request, Ticket $ticket): \Illuminate\Http\JsonResponse
    {
        if (!$this->ticketAccess($ticket)) {
            return JsonResponse::Forbidden();
        }

        if (!$this->canEdit($ticket)) {
            return JsonResponse::Forbidden(trans('ticket.not_editable'));
        }

        $data = $request->validated();

        $ticketMessage = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id'   => Auth::id(),
            'text'      => $this->normalizeMessage($data['message']),
        ]);

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                TicketsFilesController::add($ticket->id, $ticketMessage->id, $file);
            }
        }

        $this->sendTicketNotification(
            $ticket,
            new TicketUpdatedNotification($ticket, $ticketMessage, false)
        );

        $ticketsController = new TicketsController();

        return $ticketsController->get(new Request(), $ticket);
    }

    /**
     * Закрыть заявление
     * Перевод в статус Closed, закрывается пользователем
     */
    public function remove(Request $request, Ticket $ticket): \Illuminate\Http\JsonResponse
    {
        if (!$this->ticketAccess($ticket)) {
            return JsonResponse::Forbidden();
        }

        if (!$this->canEdit($ticket)) {
            return JsonResponse::Forbidden(trans('ticket.not_modifiable'));
        }

        DB::transaction(function () use ($ticket) {
            $original = clone $ticket;

            $ticket->state = TicketState::Closed->value;
            $ticket->save();

            $eventsController = new TicketsEventsController();
            $eventsController->create($original, $ticket);
        });

        return JsonResponse::Removed();
    }

    /**
     * Очистка массива атрибутов от пустых значений
     */
    private function prepareAttributes(array $data): ?array
    {
        if (!isset($data['attributes']) || !is_array($data['attributes'])) {
            return null;
        }

        $filtered = array_filter($data['attributes'], function ($value) {
            if (is_array($value)) {
                return !empty($value);
            }

            return $value !== null && $value !== '';
        });

        return empty($filtered) ? null : $filtered;
    }

    private function normalizeMessage(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Преобразуем любые переносы в единые \n
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        // Убираем пробелы в начале каждой строки
        $value = preg_replace('/^[ \t]+/m', '', $value);

        // Схлопываем 3 и более переносов в два
        $value = preg_replace("/\n{3,}/", "\n\n", $value);

        // Схлопываем несколько пробелов подряд в один
        $value = preg_replace('/[ \t]{2,}/', ' ', $value);

        // Обрезаем пробелы и переносы в начале и конце всего текста
        return trim($value);
    }

    private function canEdit(Ticket $ticket): bool
    {
        return !in_array($ticket->state, [
            TicketState::Success,
            TicketState::Closed,
            TicketState::Cancel,
        ], true);
    }

    public function export(): array
    {
        $tickets = Ticket::query()
            ->select(
                'id',
                'title',
                'type',
                'state',
                'department_id',
                'created_at',
            )
            ->latest()
            ->limit(500)
            ->get();

        return TicketExportResource::collection($tickets)->resolve();
    }
}
