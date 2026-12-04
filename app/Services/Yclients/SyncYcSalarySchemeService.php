<?php

declare(strict_types=1);

namespace App\Services\Yclients;

use App\Integrations\Yclients\Resources\Salary\DTO\Scheme\RuleItemSettingDTO;
use App\Integrations\Yclients\Resources\Salary\DTO\Scheme\SalarySchemeResponse;
use App\Integrations\Yclients\Resources\Salary\SalaryResource;
use App\Integrations\Yclients\YclientsException;
use App\Jobs\Reports\SendSalarySchemeNotificationJob;
use App\Models\Partner\Partner;
use App\Models\Yclients\YcSalaryScheme;
use App\Models\Yclients\YcSalarySchemeGoods;
use App\Models\Yclients\YcSalarySchemeService;
use App\Services\Formatters\SalarySchemeFormatter;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class SyncYcSalarySchemeService
{
    public function __construct(
        private SalaryResource $salaryResource,
        private SalarySchemeFormatter $formatter,
    ) {}

    /**
     * @throws YclientsException
     * @throws Throwable
     */
    public function sync(
        int $companyId,
        int $salaryId,
        bool $skipNotification = false
    ): void
    {
        $rawResponse = $this->salaryResource->getSalaryById($companyId, $salaryId);
        $schemeData = $rawResponse['data'] ?? [];

        if (!is_array($schemeData) || empty($schemeData)) {
            return;
        }

        /** @var SalarySchemeResponse $dto */
        $dto = SalarySchemeResponse::from($schemeData);

        $salaryId = $dto->id;

        /** @var YcSalaryScheme|null $existingScheme */
        $existingScheme = YcSalaryScheme::query()
            ->where('company_id', $companyId)
            ->where('salary_id', $salaryId)
            ->first();

        $rulesChanges = DB::transaction(function () use ($companyId, $dto): array {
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

            $serviceResult = $this->syncServiceRules(
                $scheme,
                $dto->service_rules?->item_settings ?? []
            );

            $goodsResult = $this->syncGoodsRules(
                $scheme,
                $dto->goods_rules?->item_settings ?? []
            );

            return [
                'service_changed' => $this->hasRuleChanges($serviceResult),
                'goods_changed'   => $this->hasRuleChanges($goodsResult),
            ];
        });

        if ($skipNotification || !$this->shouldNotify()) {
            return;
        }

        $branchName = $this->resolveBranchName($companyId);

        // Добавлена новая схема
        if ($existingScheme === null) {
            $items = $this->buildAllItemsFromDto($dto);

            SendSalarySchemeNotificationJob::dispatch(
                $companyId,
                $salaryId,
                $this->formatter->formatSchemeAdded(
                    branchName: $branchName,
                    schemeTitle: (string) $dto->title,
                    items: $items,
                    companyId: $companyId,
                    salaryId: $salaryId,
                ),
            );

            return;
        }

        // Изменения в схеме
        $oldTitle = (string) $existingScheme->title;
        $newTitle = (string) $dto->title;

        $changed = $this->diffFields(
            $this->extractFieldsFromModel($existingScheme),
            $this->extractFieldsFromDto($dto),
        );

        $serviceRulesChanged = $rulesChanges['service_changed'];
        $goodsRulesChanged = $rulesChanges['goods_changed'];

        if (
            $oldTitle === $newTitle &&
            $changed === [] &&
            !$serviceRulesChanged &&
            !$goodsRulesChanged
        ) {
            return;
        }

        SendSalarySchemeNotificationJob::dispatch(
            $companyId,
            $salaryId,
            $this->formatter->formatSchemeUpdated(
                branchName: $branchName,
                oldTitle: $oldTitle,
                newTitle: $newTitle,
                items: $changed,
                companyId: $companyId,
                salaryId: $salaryId,
                serviceRulesChanged: $serviceRulesChanged,
                goodsRulesChanged: $goodsRulesChanged,
            ),
        );
    }

    /**
     * @param  array{upserted: int, deleted: int, skipped: int}  $result
     */
    private function hasRuleChanges(array $result): bool
    {
        return $result['upserted'] > 0 || $result['deleted'] > 0;
    }

    /**
     * Удаляет схемы компании, которых больше нет в актуальном списке из YClients,
     * и по каждой отправляет уведомление «Удалено правило расчёта».
     *
     * ⚠️ Если $activeSalaryIds пуст — ничего не удаляем: пустой ответ API
     * может быть временным сбоем, а каскадное удаление необратимо.
     *
     * @param  int[]  $activeSalaryIds
     *
     * @throws Throwable
     */
    public function deleteMissingSchemes(
        int $companyId,
        array $activeSalaryIds,
        bool $skipNotification = false
    ): void
    {
        $normalizedIds = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $activeSalaryIds,
        )));

        if ($normalizedIds === []) {
            if (!$skipNotification && $this->shouldNotify()) {
                SendSalarySchemeNotificationJob::dispatch(
                    $companyId,
                    0,
                    $this->formatter->formatNoActiveSchemes(
                        $this->resolveBranchName($companyId),
                        $companyId,
                    ),
                );
            }

            return;
        }

        $schemesToDelete = YcSalaryScheme::query()
            ->where('company_id', $companyId)
            ->whereNotIn('salary_id', $normalizedIds)
            ->get();

        if ($schemesToDelete->isEmpty()) {
            return;
        }

        $shouldNotify = $this->shouldNotify();
        $branchName = $shouldNotify ? $this->resolveBranchName($companyId) : null;

        foreach ($schemesToDelete as $scheme) {
            $snapshotTitle = (string) $scheme->title;
            $snapshotSalaryId = (int) $scheme->salary_id;
            $snapshotItems = $shouldNotify
                ? $this->buildAllItemsFromModel($scheme)
                : [];

            $scheme->delete();

            if ($shouldNotify) {
                SendSalarySchemeNotificationJob::dispatch(
                    $companyId,
                    $snapshotSalaryId,
                    $this->formatter->formatSchemeDeleted(
                        branchName: $branchName,
                        schemeTitle: $snapshotTitle,
                        items: $snapshotItems,
                        companyId: $companyId,
                    ),
                );
            }
        }
    }

    // ========================================================================
    //  Notifications
    // ========================================================================

    private function shouldNotify(): bool
    {
        return (bool) config('jobs.salary_scheme_notifications')
            && (bool) config('telegram.channels.salary_scheme_updates.chat_id');
    }

    private function resolveBranchName(int $companyId): string
    {
        $partner = Partner::query()->where('yclients_id', $companyId)->first();

        return $partner?->name ?? "Филиал #{$companyId}";
    }

    // ========================================================================
    //  Field extraction
    // ========================================================================

    /**
     * @return array<string, array{label: string, value: string, is_set: bool}>
     */
    private function extractFieldsFromDto(SalarySchemeResponse $dto): array
    {
        $fix = (float) ($dto->period_rules->fix_for_period ?? 0);
        $minFix = (float) ($dto->guarantee_minimum_rules->min_salary_fix ?? 0);
        $retro = (float) ($dto->retro_bonus_rules->percent ?? 0);
        $service = (float) ($dto->service_rules->value ?? 0);
        $goods = (float) ($dto->goods_rules->value ?? 0);
        $discount = (bool) ($dto->is_use_discount ?? false);

        return [
            'fix_for_period' => [
                'label'  => __('reports.salary_scheme.fields.fix_for_period'),
                'value'  => $this->formatFixForPeriod($fix, (string) ($dto->period_rules->period_name ?? 'hour')),
                'is_set' => $fix !== 0.0,
            ],
            'min_salary_fix' => [
                'label'  => __('reports.salary_scheme.fields.min_salary_fix'),
                'value'  => $this->formatMinSalaryFix($minFix, (int) ($dto->guarantee_minimum_rules->min_salary_period_type ?? 0)),
                'is_set' => $minFix !== 0.0,
            ],
            'retro_bonus_percent' => [
                'label'  => __('reports.salary_scheme.fields.retro_bonus_percent'),
                'value'  => $this->formatRetroBonus($retro, (int) ($dto->retro_bonus_rules->targets_type ?? 0)),
                'is_set' => $retro !== 0.0,
            ],
            'service_value' => [
                'label'  => __('reports.salary_scheme.fields.service_value'),
                'value'  => $this->formatServiceValue($service, (int) ($dto->service_rules->type ?? 0)),
                'is_set' => $service !== 0.0,
            ],
            'goods_value' => [
                'label'  => __('reports.salary_scheme.fields.goods_value'),
                'value'  => $this->formatGoodsValue($goods, (int) ($dto->goods_rules->type ?? 0)),
                'is_set' => $goods !== 0.0,
            ],
            'is_use_discount' => [
                'label' => __('reports.salary_scheme.fields.is_use_discount'),
                'value' => $discount
                    ? __('reports.salary_scheme.yes')
                    : __('reports.salary_scheme.no'),
                'is_set' => $discount,
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, value: string, is_set: bool}>
     */
    private function extractFieldsFromModel(YcSalaryScheme $scheme): array
    {
        $fix = (float) $scheme->fix_for_period;
        $minFix = (float) $scheme->min_salary_fix;
        $retro = (float) $scheme->retro_bonus_percent;
        $service = (float) $scheme->service_value;
        $goods = (float) $scheme->goods_value;
        $discount = (bool) $scheme->is_use_discount;

        return [
            'fix_for_period' => [
                'label'  => __('reports.salary_scheme.fields.fix_for_period'),
                'value'  => $this->formatFixForPeriod($fix, (string) $scheme->period_name),
                'is_set' => $fix !== 0.0,
            ],
            'min_salary_fix' => [
                'label'  => __('reports.salary_scheme.fields.min_salary_fix'),
                'value'  => $this->formatMinSalaryFix($minFix, (int) $scheme->min_salary_period_type),
                'is_set' => $minFix !== 0.0,
            ],
            'retro_bonus_percent' => [
                'label'  => __('reports.salary_scheme.fields.retro_bonus_percent'),
                'value'  => $this->formatRetroBonus($retro, (int) $scheme->retro_bonus_targets_type),
                'is_set' => $retro !== 0.0,
            ],
            'service_value' => [
                'label'  => __('reports.salary_scheme.fields.service_value'),
                'value'  => $this->formatServiceValue($service, (int) $scheme->service_type),
                'is_set' => $service !== 0.0,
            ],
            'goods_value' => [
                'label'  => __('reports.salary_scheme.fields.goods_value'),
                'value'  => $this->formatGoodsValue($goods, (int) $scheme->goods_type),
                'is_set' => $goods !== 0.0,
            ],
            'is_use_discount' => [
                'label' => __('reports.salary_scheme.fields.is_use_discount'),
                'value' => $discount
                    ? __('reports.salary_scheme.yes')
                    : __('reports.salary_scheme.no'),
                'is_set' => $discount,
            ],
        ];
    }

    /**
     * Все НЕПУСТЫЕ поля новой схемы — для «Добавлено».
     *
     * @return array<int, array{label: string, value: string, format: string}>
     */
    private function buildAllItemsFromDto(SalarySchemeResponse $dto): array
    {
        return $this->filterSetFields($this->extractFieldsFromDto($dto));
    }

    /**
     * Все НЕПУСТЫЕ поля удаляемой схемы — для «Удалено».
     *
     * @return array<int, array{label: string, value: string, format: string}>
     */
    private function buildAllItemsFromModel(YcSalaryScheme $scheme): array
    {
        return $this->filterSetFields($this->extractFieldsFromModel($scheme));
    }

    /**
     * @param  array<string, array{label: string, value: string, is_set: bool}>  $fields
     * @return array<int, array{label: string, value: string, format: string}>
     */
    private function filterSetFields(array $fields): array
    {
        $items = [];

        foreach ($fields as $field) {
            if (!$field['is_set']) {
                continue;
            }

            $items[] = [
                'label'  => $field['label'],
                'value'  => $field['value'],
                'format' => 'raw',
            ];
        }

        return $items;
    }

    /**
     * Только изменившиеся поля — для «Изменено».
     * Сравнение по отформатированной строке (ловит в т.ч. смену типа 38% ↔ 38 ₽).
     *
     * @param  array<string, array{label: string, value: string, is_set: bool}>  $oldFields
     * @param  array<string, array{label: string, value: string, is_set: bool}>  $newFields
     * @return array<int, array{label: string, old: string, new: string, format: string}>
     */
    private function diffFields(array $oldFields, array $newFields): array
    {
        $changed = [];

        foreach ($newFields as $key => $newField) {
            $oldField = $oldFields[$key] ?? null;

            if ($oldField === null) {
                continue;
            }

            if ($oldField['value'] === $newField['value']) {
                continue;
            }

            $changed[] = [
                'label'  => $newField['label'],
                'old'    => $oldField['value'],
                'new'    => $newField['value'],
                'format' => 'raw',
            ];
        }

        return $changed;
    }

    // ========================================================================
    //  Value formatters
    // ========================================================================

    private function formatFixForPeriod(float $value, string $periodName): string
    {
        $suffix = match ($periodName) {
            'hour'  => __('reports.salary_scheme.period.hour'),
            'day'   => __('reports.salary_scheme.period.day'),
            'month' => __('reports.salary_scheme.period.month'),
            default => '',
        };

        return $this->joinWithSuffix($this->formatMoney($value), $suffix);
    }

    private function formatMinSalaryFix(float $value, int $periodType): string
    {
        $suffix = match ($periodType) {
            0       => __('reports.salary_scheme.min_salary_period.day'),
            1       => __('reports.salary_scheme.min_salary_period.month'),
            default => '',
        };

        return $this->joinWithSuffix($this->formatMoney($value), $suffix);
    }

    private function formatRetroBonus(float $value, int $targetsType): string
    {
        $suffix = match ($targetsType) {
            0       => __('reports.salary_scheme.retro_bonus_target.services'),
            1       => __('reports.salary_scheme.retro_bonus_target.goods'),
            2       => __('reports.salary_scheme.retro_bonus_target.both'),
            default => '',
        };

        return $this->joinWithSuffix($this->formatPercent($value), $suffix);
    }

    private function formatServiceValue(float $value, int $type): string
    {
        return $type === 1
            ? $this->formatMoney($value)
            : $this->formatPercent($value);
    }

    private function formatGoodsValue(float $value, int $type): string
    {
        return $type === 1
            ? $this->formatMoney($value)
            : $this->formatPercent($value);
    }

    private function formatMoney(float $value): string
    {
        $decimals = ($value === floor($value)) ? 0 : 2;

        return number_format($value, $decimals, '.', ' ') . ' ₽';
    }

    private function formatPercent(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $formatted . '%';
    }

    private function joinWithSuffix(string $base, string $suffix): string
    {
        return $suffix !== '' ? "{$base} {$suffix}" : $base;
    }

    // ========================================================================
    //  Rules sync (без изменений)
    // ========================================================================

    /**
     * @param  RuleItemSettingDTO[]  $itemSettings
     */
    private function syncServiceRules(YcSalaryScheme $scheme, array $itemSettings): array
    {
        return $this->syncRuleItems(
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
    private function syncGoodsRules(YcSalaryScheme $scheme, array $itemSettings): array
    {
        return $this->syncRuleItems(
            relation: $scheme->goodsRules(),
            model: YcSalarySchemeGoods::class,
            salaryId: $scheme->salary_id,
            companyId: $scheme->company_id,
            itemSettings: $itemSettings,
        );
    }

    /**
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
                ['salary_id', 'category_id', 'item_id'],
                ['company_id', 'type', 'value', 'updated_at'],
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
}
