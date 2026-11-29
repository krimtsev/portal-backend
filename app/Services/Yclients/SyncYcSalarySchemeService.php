<?php

declare(strict_types=1);

namespace App\Services\Yclients;

use App\Integrations\Yclients\Resources\Salary\DTO\Scheme\RuleItemSettingDTO;
use App\Integrations\Yclients\Resources\Salary\DTO\Scheme\SalarySchemeResponse;
use App\Integrations\Yclients\Resources\Salary\SalaryResource;
use App\Integrations\Yclients\YclientsException;
use App\Models\Yclients\YcSalaryScheme;
use App\Models\Yclients\YcSalarySchemeGoods;
use App\Models\Yclients\YcSalarySchemeService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class SyncYcSalarySchemeService
{
    public function __construct(
        private SalaryResource $salaryResource,
    ) {}

    /**
     * @throws YclientsException
     * @throws Throwable
     */
    public function sync(int $companyId, int $salaryId): void
    {
        $rawResponse = $this->salaryResource->getSalaryById(
            $companyId,
            $salaryId
        );

        $schemeData = $rawResponse['data'] ?? [];

        if (!is_array($schemeData) || empty($schemeData)) {
            return;
        }

        /** @var SalarySchemeResponse $dto */
        $dto = SalarySchemeResponse::from($schemeData);

        DB::transaction(function () use (
            $companyId,
            $dto,
        ): void {
            $scheme = YcSalaryScheme::updateOrCreate(
                [
                    'company_id' => $companyId,
                    'salary_id'  => $dto->id,
                ],
                [
                    'title'                    => $dto->title,
                    'is_use_discount'          => $dto->is_use_discount ?? false,
                    'service_value'            => $dto->service_rules->value ?? 0,
                    'service_type'             => $dto->service_rules->type ?? 0,
                    'service_use_net_cost'     => $dto->service_rules->use_net_cost ?? false,
                    'goods_value'              => $dto->goods_rules->value ?? 0,
                    'goods_type'               => $dto->goods_rules->type ?? 0,
                    'goods_use_net_cost'       => $dto->goods_rules->use_net_cost ?? false,
                    'fix_for_period'           => $dto->period_rules->fix_for_period ?? 0,
                    'period_name'              => $dto->period_rules->period_name ?? 'hour',
                    'min_salary_fix'           => $dto->guarantee_minimum_rules->min_salary_fix ?? 0,
                    'min_salary_period_type'   => $dto->guarantee_minimum_rules->min_salary_period_type ?? 0,
                    'retro_bonus_percent'      => $dto->retro_bonus_rules->percent ?? 0,
                    'retro_bonus_targets_type' => $dto->retro_bonus_rules->targets_type ?? 0,
                    'retro_bonus_use_net_cost' => $dto->retro_bonus_rules->use_net_cost ?? false,
                ]
            );

            $this->syncServiceRules(
                $scheme,
                $dto->service_rules?->item_settings ?? [],
            );

            $this->syncGoodsRules(
                $scheme,
                $dto->goods_rules?->item_settings ?? [],
            );
        });
    }

    /**
     * @param  RuleItemSettingDTO[]  $itemSettings
     */
    private function syncServiceRules(YcSalaryScheme $scheme, array $itemSettings): void
    {
        $this->syncRuleItems(
            relation: $scheme->serviceRules(),
            model: YcSalarySchemeService::class,
            salaryId: $scheme->salary_id,
            companyId: $scheme->company_id,
            itemSettings: $itemSettings,
        );
    }

    /**
     * @param  RuleItemSettingDTO[]  $itemSettings
     */
    private function syncGoodsRules(YcSalaryScheme $scheme, array $itemSettings): void
    {
        $this->syncRuleItems(
            relation: $scheme->goodsRules(),
            model: YcSalarySchemeGoods::class,
            salaryId: $scheme->salary_id,
            companyId: $scheme->company_id,
            itemSettings: $itemSettings,
        );
    }

    /**
     * Идемпотентная синхронизация набора правил:
     *   1 SELECT → 1 UPSERT → 1 DELETE.
     *
     * @param  HasMany<YcSalarySchemeService|YcSalarySchemeGoods>  $relation
     * @param  class-string<YcSalarySchemeService|YcSalarySchemeGoods>  $model
     * @param  RuleItemSettingDTO[]  $itemSettings
     * @return array{upserted: int, deleted: int, skipped: int}
     */
    private function syncRuleItems(
        HasMany $relation,
        string $model,
        int $salaryId,
        int $companyId,
        array $itemSettings,
    ): array {
        /** @var Collection<string, YcSalarySchemeService|YcSalarySchemeGoods> $existing */
        $existing = $relation
            ->get(['id', 'category_id', 'item_id', 'type', 'value'])
            ->keyBy(static fn ($row) => "{$row->category_id}:{$row->item_id}");

        $now = now();
        $toUpsert = [];
        $activeKeys = [];
        $skipped = 0;

        foreach ($itemSettings as $setting) {
            $key = "{$setting->category_id}:{$setting->item_id}";
            $activeKeys[$key] = true;

            $current = $existing->get($key);
            $newType = $setting->type ?? 0;
            $newValue = $setting->value ?? 0;

            if (
                $current !== null
                && (int) $current->type === (int) $newType
                && (float) $current->value === (float) $newValue
            ) {
                $skipped++;

                continue;
            }

            $toUpsert[] = [
                'salary_id'   => $salaryId,
                'company_id'  => $companyId,
                'category_id' => $setting->category_id,
                'item_id'     => $setting->item_id,
                'type'        => $newType,
                'value'       => $newValue,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        if ($toUpsert !== []) {
            $model::upsert(
                $toUpsert,
                [
                    'salary_id',
                    'category_id',
                    'item_id',
                ],
                [
                    'company_id',
                    'type',
                    'value',
                    'updated_at',
                ],
            );
        }

        $idsToDelete = $existing
            ->reject(static fn ($row) => isset($activeKeys["{$row->category_id}:{$row->item_id}"]))
            ->pluck('id')
            ->all();

        if ($idsToDelete !== []) {
            $model::query()->whereIn('id', $idsToDelete)->delete();
        }

        return [
            'upserted' => count($toUpsert),
            'deleted'  => count($idsToDelete),
            'skipped'  => $skipped,
        ];
    }

    /**
     * Удаляет схемы компании, которых больше нет в актуальном списке из YClients.
     *
     * ⚠️ Если $activeSalaryIds пуст — ничего не удаляем: пустой ответ API
     * может быть временным сбоем, а каскадное удаление необратимо.
     *
     * @param  int[]  $activeSalaryIds
     *
     * @throws Throwable
     */
    public function deleteMissingSchemes(int $companyId, array $activeSalaryIds): void
    {
        $normalizedIds = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $activeSalaryIds,
        )));

        if ($normalizedIds === []) {
            Log::channel('yclients')->warning(
                'delete_missing_schemes: пустой список активных схем — удаление пропущено',
                ['company_id' => $companyId],
            );

            return;
        }

        YcSalaryScheme::query()
            ->where('company_id', $companyId)
            ->whereNotIn('salary_id', $normalizedIds)
            ->delete();
    }
}
