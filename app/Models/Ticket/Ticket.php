<?php

namespace App\Models\Ticket;

use App\Enums\Ticket\TicketSource;
use App\Enums\Ticket\TicketState;
use App\Enums\User\UserRole;
use App\Models\Department\Department;
use App\Models\Partner\Partner;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Ticket extends Model
{
    use SoftDeletes;

    // Роли, которым доступны заявки из внешнего сервиса
    private const EXTERNAL_ROLES = [
        UserRole::Sysadmin,
        UserRole::Admin,
        UserRole::OfficeManager,
        UserRole::Support,
    ];

    protected $fillable = [
        'title',
        'attributes',
        'type',
        'source',
        'department_id',
        'partner_id',
        'user_id',
        'state',
    ];

    protected $table = 'tickets';

    protected $casts = [
        'partner_id'    => 'integer',
        'department_id' => 'integer',
        'created_at'    => 'date:Y-m-d',
        'state'         => TicketState::class,
        'source'        => TicketSource::class,
        'attributes'    => 'array',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class, 'ticket_id');
    }

    public function isExternal(): bool
    {
        return $this->source === TicketSource::External;
    }

    public function isVisibleFor(?User $user): bool
    {
        return !$this->isExternal() || self::canSeeExternal($user);
    }

    public function scopeVisibleFor(Builder $query, ?User $user): void
    {
        if (!self::canSeeExternal($user)) {
            $query->where('tickets.source', '!=', TicketSource::External);
        }
    }

    private static function canSeeExternal(?User $user): bool
    {
        return in_array(UserRole::tryFrom($user?->role ?? ''), self::EXTERNAL_ROLES, true);
    }
}
