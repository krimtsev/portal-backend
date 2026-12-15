<?php

declare(strict_types=1);

namespace App\Models\Yclients;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class YcCompanyRetention extends Model
{
    /**
     * @var string
     */
    protected $table = 'yc_company_retention';

    /**
     * @var bool
     */
    public $timestamps = false;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'company_id',
        'period_start',
        'period_end',
        'past_start',
        'past_end',
        'past_clients',
        'returning_clients',
        'retention_percent',
        'computed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id'        => 'integer',
            'period_start'      => 'date:Y-m-d',
            'period_end'        => 'date:Y-m-d',
            'past_start'        => 'date:Y-m-d',
            'past_end'          => 'date:Y-m-d',
            'past_clients'      => 'integer',
            'returning_clients' => 'integer',
            'retention_percent' => 'float',
            'computed_at'       => 'datetime',
        ];
    }

    /**
     * Scope для конкретной компании — по аналогии с YcCompanyStat::forCompany().
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope для конкретного периода (по дате окончания окна).
     * Именно по period_end группирует дашборд "за месяц".
     */
    public function scopeForPeriodEnd(Builder $query, string $periodEnd): Builder
    {
        return $query->where('period_end', $periodEnd);
    }
}
