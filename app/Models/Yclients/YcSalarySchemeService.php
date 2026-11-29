<?php

namespace App\Models\Yclients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YcSalarySchemeService extends Model
{
    protected $table = 'yc_salary_scheme_service';

    protected $fillable = [
        'company_id',
        'salary_id',
        'item_id',
        'category_id',
        'type',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'company_id'  => 'integer',
            'salary_id'   => 'integer',
            'item_id'     => 'integer',
            'category_id' => 'integer',
            'type'        => 'integer',
            'value'       => 'decimal:2',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(YcSalaryScheme::class, 'salary_id', 'salary_id');
    }
}
