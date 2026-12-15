<?php

declare(strict_types=1);

namespace App\Models\Yclients;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class YcStaffRetention extends Model
{
    protected $table = 'yc_staff_retention';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'staff_id',
        'period_start',
        'period_end',
        'past_start',
        'past_end',
        'past_clients',
        'returning_clients',
        'retention_percent',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id'        => 'integer',
            'staff_id'          => 'integer',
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

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeForPeriodEnd(Builder $query, string $periodEnd): Builder
    {
        return $query->where('period_end', $periodEnd);
    }
}
