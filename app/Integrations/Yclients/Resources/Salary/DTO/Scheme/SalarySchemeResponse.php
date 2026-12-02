<?php

namespace App\Integrations\Yclients\Resources\Salary\DTO\Scheme;

use App\Integrations\Yclients\Core\ValidateResponse;

/**
 * Получить информацию схемы расчета по Id
 */
final class SalarySchemeResponse extends ValidateResponse
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly bool $is_use_discount,
        public readonly bool $is_calc_cost_with_discount_after_minus_net_cost,
        public readonly int $weight,
        public readonly ServiceRulesDTO $service_rules,
        public readonly RecordCreatedRulesDTO $record_created_rules,
        public readonly RecordClosedRulesDTO $record_closed_rules,
        public readonly GoodsRulesDTO $goods_rules,
        public readonly PeriodRulesDTO $period_rules,
        public readonly GuaranteeMinimumRulesDTO $guarantee_minimum_rules,
        public readonly RetroBonusRulesDTO $retro_bonus_rules,
        public readonly LoyaltySettingsDTO $loyalty_settings,
        public readonly ActivityRulesDTO $activity_rules,
        public readonly LoyaltyDiscountRulesDTO $loyalty_discount_rules,
        public readonly ?VatRuleDTO $vat_service_rule,
        public readonly ?VatRuleDTO $vat_good_rule,
    ) {}

    protected static function rules(): array
    {
        return [
            'id'                                              => ['required', 'integer'],
            'title'                                           => ['required', 'string'],
            'is_use_discount'                                 => ['required', 'boolean'],
            'is_calc_cost_with_discount_after_minus_net_cost' => ['required', 'boolean'],
            'weight'                                          => ['required', 'integer'],
            'service_rules'                                   => ['required', 'array'],
            'record_created_rules'                            => ['required', 'array'],
            'record_closed_rules'                             => ['required', 'array'],
            'goods_rules'                                     => ['required', 'array'],
            'period_rules'                                    => ['required', 'array'],
            'guarantee_minimum_rules'                         => ['required', 'array'],
            'retro_bonus_rules'                               => ['required', 'array'],
            'loyalty_settings'                                => ['required', 'array'],
            'activity_rules'                                  => ['required', 'array'],
            'loyalty_discount_rules'                          => ['required', 'array'],
            'vat_service_rule'                                => ['nullable', 'array'],
            'vat_good_rule'                                   => ['nullable', 'array'],
        ];
    }

    protected static function casts(): array
    {
        return [
            'service_rules'           => ServiceRulesDTO::class,
            'record_created_rules'    => RecordCreatedRulesDTO::class,
            'record_closed_rules'     => RecordClosedRulesDTO::class,
            'goods_rules'             => GoodsRulesDTO::class,
            'period_rules'            => PeriodRulesDTO::class,
            'guarantee_minimum_rules' => GuaranteeMinimumRulesDTO::class,
            'retro_bonus_rules'       => RetroBonusRulesDTO::class,
            'loyalty_settings'        => LoyaltySettingsDTO::class,
            'activity_rules'          => ActivityRulesDTO::class,
            'loyalty_discount_rules'  => LoyaltyDiscountRulesDTO::class,
            'vat_service_rule'        => VatRuleDTO::class,
            'vat_good_rule'           => VatRuleDTO::class,
        ];
    }

    protected static function build(array $validated): static
    {
        return new self(
            id: $validated['id'],
            title: $validated['title'],
            is_use_discount: $validated['is_use_discount'],
            is_calc_cost_with_discount_after_minus_net_cost: $validated['is_calc_cost_with_discount_after_minus_net_cost'],
            weight: $validated['weight'],
            service_rules: $validated['service_rules'],
            record_created_rules: $validated['record_created_rules'],
            record_closed_rules: $validated['record_closed_rules'],
            goods_rules: $validated['goods_rules'],
            period_rules: $validated['period_rules'],
            guarantee_minimum_rules: $validated['guarantee_minimum_rules'],
            retro_bonus_rules: $validated['retro_bonus_rules'],
            loyalty_settings: $validated['loyalty_settings'],
            activity_rules: $validated['activity_rules'],
            loyalty_discount_rules: $validated['loyalty_discount_rules'],
            vat_service_rule: $validated['vat_service_rule'] ?? null,
            vat_good_rule: $validated['vat_good_rule'] ?? null,
        );
    }
}
