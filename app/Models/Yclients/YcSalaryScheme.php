<?php

namespace App\Models\Yclients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YcSalaryScheme extends Model
{
    protected $table = 'yc_salary_schemes';

    protected $fillable = [
        'salary_id',
        'company_id',
        'title',
        'is_use_discount',
        'service_value',
        'service_type',
        'service_use_net_cost',
        'goods_value',
        'goods_type',
        'goods_use_net_cost',
        'fix_for_period',
        'period_name',
        'min_salary_fix',
        'min_salary_period_type',
        'retro_bonus_percent',
        'retro_bonus_targets_type',
        'retro_bonus_use_net_cost',
    ];

    protected function casts(): array
    {
        return [
            'salary_id'                => 'integer',
            'company_id'               => 'integer',
            'is_use_discount'          => 'boolean',
            'service_value'            => 'decimal:2',
            'service_type'             => 'integer',
            'service_use_net_cost'     => 'boolean',
            'goods_value'              => 'decimal:2',
            'goods_type'               => 'integer',
            'goods_use_net_cost'       => 'boolean',
            'fix_for_period'           => 'decimal:2',
            'min_salary_fix'           => 'decimal:2',
            'min_salary_period_type'   => 'integer',
            'retro_bonus_percent'      => 'decimal:2',
            'retro_bonus_targets_type' => 'integer',
            'retro_bonus_use_net_cost' => 'boolean',
        ];
    }

    public function serviceRules(): HasMany
    {
        return $this->hasMany(YcSalarySchemeService::class, 'salary_id', 'salary_id');
    }

    public function goodsRules(): HasMany
    {
        return $this->hasMany(YcSalarySchemeGoods::class, 'salary_id', 'salary_id');
    }
}
