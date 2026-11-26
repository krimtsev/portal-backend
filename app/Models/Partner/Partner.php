<?php

namespace App\Models\Partner;

use App\Enums\NotificationChannel;
use App\Enums\Partner\PartnerTariff;
use App\Models\BankDetail\BankDetail;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Partner extends Model
{
    use SoftDeletes;

    protected $table = 'partners';

    protected $casts = [
        'organization'    => 'string',
        'inn'             => 'string',
        'ogrnip'          => 'string',
        'name'            => 'string',
        'contract_number' => 'string',
        'email'           => 'string',
        'yclients_id'     => 'string',
        'mango_telnum'    => 'string',
        'address'         => 'string',
        'tariff'          => PartnerTariff::class,
        'pay_end'         => 'datetime:Y-m-d H:i:s',
        'start_at'        => 'date:Y-m-d',
        'opened_at'       => 'date:Y-m-d',
        'disabled'        => 'boolean',
    ];

    protected $fillable = [
        'organization',
        'inn',
        'ogrnip',
        'name',
        'contract_number',
        'email',
        'address',
        'tariff',
        'start_at',
        'opened_at',
        'yclients_id',
        'mango_telnum',
        'disabled',
        'group_id',
    ];

    public function telnums(): HasMany
    {
        return $this->hasMany(PartnerTelnum::class, 'partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PartnerGroup::class, 'group_id');
    }

    /**
     * Настройки отчетов
     */
    public function reportSettings(): HasOne
    {
        return $this->hasOne(PartnerReportSetting::class, 'partner_id');
    }

    /**
     * Каналы уведомлений
     */
    public function notificationChannel(): HasOne
    {
        return $this->hasOne(PartnerNotificationChannel::class, 'partner_id');
    }

    /**
     * Получение активных партнеров с выборкой динамических полей
     *
     * @param  Builder  $query
     * @param  array  $fields  - какие поля вернуть
     */
    public function scopeActiveWhere($query, array $fields = ['id', 'name']): Builder
    {
        $query->where('disabled', 0);

        $selectFields = array_filter(
            $fields,
            fn ($field) => in_array($field, $this->fillable) || $field === 'id'
        );

        return $query->select($selectFields);
    }

    /**
     * Scope для получения только активных партнеров, готовых к синхронизации с YClients
     */
    public function scopeWithRoyalty(Builder $query): Builder
    {
        return $query->whereNotNull('yclients_id')
            ->whereNotNull('start_at')
            ->where('start_at', '>=', '2026-01-01')
            ->where('disabled', false);
    }

    public function scopeWithActiveYclients(Builder $query): Builder
    {
        return $query->whereNotNull('yclients_id')
            ->where('disabled', false);
    }

    /**
     * Универсальный Scope для проверки доступности канала связи
     */
    public function scopeHasReadyNotificationChannel(
        Builder $query,
        NotificationChannel $channel = NotificationChannel::TELEGRAM
    ): Builder {
        return $query->where('disabled', false)
            ->whereHas('notificationChannel', function (Builder $q) use ($channel) {
                $q->where($channel->flagColumn(), true)
                    ->whereNotNull($channel->identifierColumn())
                    ->hasActiveSubscription();
            });
    }

    public function bankDetails(): HasMany
    {
        return $this->hasMany(BankDetail::class, 'partner_id');
    }
}
