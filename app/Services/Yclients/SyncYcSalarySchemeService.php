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
use Illuminate\Support\Facades\Log;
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
    public function sync(int $companyId, int $salaryId): void
    {
        $rawResponse = $this->salaryResource->getSalaryById($companyId, $salaryId);
        $schemeData = $rawResponse['data'] ?? [];

        if (!is_array($schemeData) || empty($schemeData)) {
            return;
        }

        /** @var SalarySchemeResponse $dto */
        $dto = SalarySchemeResponse::from($schemeData);

        $shouldNotify = $this->shouldNotify();

        /** @var YcSalaryScheme|null $existingScheme */
        $existingScheme = YcSalaryScheme::query()
            ->where('company_id', $companyId)
            ->where('salary_id', $dto->id)
            ->first();

        $changes = DB::transaction(function () use ($companyId, $dto, $existingScheme): array {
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

            $this->syncServiceRules($scheme, $dto->service_rules?->item_settings ?? []);
            $this->syncGoodsRules($scheme, $dto->goods_rules?->item_settings ?? []);

            return $existingScheme === null
                ? $this->detectNewSchemeFields($dto)
                : $this->detectSchemeChanges($existingScheme, $dto);
        });

        if (!$shouldNotify) {
            return;
        }

        $hasBodyChanges = !empty($changes['added']) || !empty($changes['updated']) || !empty($changes['deleted']);

        $titleChanged = $existingScheme !== null && (string) $existingScheme->title !== (string) $dto->title;

        if (!$hasBodyChanges && !$titleChanged) {
            return;
        }

        $this->dispatchNotifications(
            $companyId,
            $dto,
            $existingScheme,
            $changes
        );
    }

    private function shouldNotify(): bool
    {
        return config('jobs.salary_scheme_notifications') &&
            config('telegram.channels.salary_scheme_updates.chat_id');
    }

    /**
     * @param  array{added: array, updated: array, deleted: array}  $changes
     */
    private function dispatchNotifications(
        int $companyId,
        SalarySchemeResponse $dto,
        ?YcSalaryScheme $existingScheme,
        array $changes,
    ): void {
        $partner = Partner::query()->where('yclients_id', $companyId)->first();
        $branchName = $partner?->name ?? "Филиал #{$companyId}";

        $newTitle = $dto->title;
        $oldTitle = $existingScheme !== null
            ? (string) $existingScheme->title
            : $newTitle;

        if (!empty($changes['added'])) {
            SendSalarySchemeNotificationJob::dispatch(
                $companyId,
                $dto->id,
                $this->formatter->formatSchemeAdded(
                    $branchName,
                    $newTitle,
                    $changes['added']
                ),
            );
        }

        if (
            !empty($changes['updated']) ||
            ($existingScheme !== null && $oldTitle !== $newTitle)
        ) {
            SendSalarySchemeNotificationJob::dispatch(
                $companyId,
                $dto->id,
                $this->formatter->formatSchemeUpdated(
                    $branchName,
                    $oldTitle,
                    $newTitle,
                    $changes['updated'],
                ),
            );
        }

        if (!empty($changes['deleted'])) {
            SendSalarySchemeNotificationJob::dispatch(
                $companyId,
                $dto->id,
                $this->formatter->formatSchemeDeleted(
                    $branchName,
                    $newTitle,
                    $changes['deleted']
                ),
            );
        }
    }

    /**
     * Схема создана.
     *
     * @return array{added: array, updated: array, deleted: array}
     */
    private function detectNewSchemeFields(SalarySchemeResponse $dto): array
    {
        $added = [];

        // Фиксированный оклад
        $fix_for_period = (float) ($dto->period_rules->fix_for_period ?? 0);
        if ($fix_for_period !== 0.0) {
            $added[] = [
                'label' => __('reports.salary_scheme.fields.fix_for_period'),
                'value' => $this->formatFixForPeriod(
                    $fix_for_period,
                    (string) ($dto->period_rules->period_name ?? 'hour')
                ),
                'format' => 'raw',
            ];
        }

        // Гарантированный минимум
        $min_salary_fix = (float) ($dto->guarantee_minimum_rules->min_salary_fix ?? 0);
        if ($min_salary_fix !== 0.0) {
            $added[] = [
                'label' => __('reports.salary_scheme.fields.min_salary_fix'),
                'value' => $this->formatMinSalaryFix(
                    $min_salary_fix,
                    (int) ($dto->guarantee_minimum_rules->min_salary_period_type ?? 0)
                ),
                'format' => 'raw',
            ];
        }

        // Процент от оборота или прибыли
        $retro_bonus_rules = (float) ($dto->retro_bonus_rules->percent ?? 0);
        if ($retro_bonus_rules !== 0.0) {
            $added[] = [
                'label' => __('reports.salary_scheme.fields.retro_bonus_percent'),
                'value' => $this->formatRetroBonus(
                    $retro_bonus_rules,
                    (int) ($dto->retro_bonus_rules->targets_type ?? 0)
                ),
                'format' => 'raw',
            ];
        }

        // Услуги
        $service_rules = (float) ($dto->service_rules->value ?? 0);
        if ($service_rules !== 0.0) {
            $added[] = [
                'label' => __('reports.salary_scheme.fields.service_value'),
                'value' => $this->formatServiceValue(
                    $service_rules,
                    (int) ($dto->service_rules->type ?? 0)
                ),
                'format' => 'raw',
            ];
        }

        // Товары
        $goods_rules = (float) ($dto->goods_rules->value ?? 0);
        if ($goods_rules !== 0.0) {
            $added[] = [
                'label' => __('reports.salary_scheme.fields.goods_value'),
                'value' => $this->formatGoodsValue(
                    $goods_rules,
                    (int) ($dto->goods_rules->type ?? 0)
                ),
                'format' => 'raw',
            ];
        }

        // Учитывать скидку
        // $is_use_discount = (bool) $dto->is_use_discount;
        // if ($is_use_discount) {
        //    $added[] = [
        //        'label'  => __('reports.salary_scheme.fields.is_use_discount'),
        //        'value'  => true,
        //        'format' => 'bool',
        //    ];
        // }

        if ($added === []) {
            return [];
        }

        return [
            'added'   => $added,
            'updated' => [],
            'deleted' => [],
        ];
    }

    /**
     * Схема изменена.
     *
     * @return array{added: array, updated: array, deleted: array}
     */
    private function detectSchemeChanges(YcSalaryScheme $existing, SalarySchemeResponse $dto): array
    {
        $changes = [
            'added'   => [],
            'updated' => [],
            'deleted' => [],
        ];

        // Фиксированный оклад
        $this->trackFormatted(
            $changes,
            (float) $existing->fix_for_period,
            (float) ($dto->period_rules->fix_for_period ?? 0),
            $this->formatFixForPeriod(
                (float) $existing->fix_for_period,
                (string) $existing->period_name
            ),
            $this->formatFixForPeriod(
                (float) ($dto->period_rules->fix_for_period ?? 0),
                (string) ($dto->period_rules->period_name ?? 'hour'),
            ),
            __('reports.salary_scheme.fields.fix_for_period'),
        );

        // Гарантированный минимум
        $this->trackFormatted(
            $changes,
            (float) $existing->min_salary_fix,
            (float) ($dto->guarantee_minimum_rules->min_salary_fix ?? 0),
            $this->formatMinSalaryFix(
                (float) $existing->min_salary_fix,
                (int) $existing->min_salary_period_type
            ),
            $this->formatMinSalaryFix(
                (float) ($dto->guarantee_minimum_rules->min_salary_fix ?? 0),
                (int) ($dto->guarantee_minimum_rules->min_salary_period_type ?? 0),
            ),
            __('reports.salary_scheme.fields.min_salary_fix'),
        );

        // Процент от оборота или прибыли
        $this->trackFormatted(
            $changes,
            (float) $existing->retro_bonus_percent,
            (float) ($dto->retro_bonus_rules->percent ?? 0),
            $this->formatRetroBonus(
                (float) $existing->retro_bonus_percent,
                (int) $existing->retro_bonus_targets_type
            ),
            $this->formatRetroBonus(
                (float) ($dto->retro_bonus_rules->percent ?? 0),
                (int) ($dto->retro_bonus_rules->targets_type ?? 0),
            ),
            __('reports.salary_scheme.fields.retro_bonus_percent'),
        );

        // Услуги
        $this->trackFormatted(
            $changes,
            (float) $existing->service_value,
            (float) ($dto->service_rules->value ?? 0),
            $this->formatServiceValue(
                (float) $existing->service_value,
                (int) $existing->service_type
            ),
            $this->formatServiceValue(
                (float) ($dto->service_rules->value ?? 0),
                (int) ($dto->service_rules->type ?? 0),
            ),
            __('reports.salary_scheme.fields.service_value'),
        );

        // Товары
        $this->trackFormatted(
            $changes,
            (float) $existing->goods_value,
            (float) ($dto->goods_rules->value ?? 0),
            $this->formatGoodsValue(
                (float) $existing->goods_value,
                (int) $existing->goods_type
            ),
            $this->formatGoodsValue(
                (float) ($dto->goods_rules->value ?? 0),
                (int) ($dto->goods_rules->type ?? 0),
            ),
            __('reports.salary_scheme.fields.goods_value'),
        );

        // Учитывать скидку
        // if ((bool) $existing->is_use_discount !== (bool) ($dto->is_use_discount ?? false)) {
        //    $changes['updated'][] = [
        //        'label'  => __('reports.salary_scheme.fields.is_use_discount'),
        //        'old'    => (bool) $existing->is_use_discount,
        //        'new'    => (bool) ($dto->is_use_discount ?? false),
        //        'format' => 'bool',
        //   ];
        // }

        return $changes;
    }

    /**
     * Сравниваем и по «сырому» значению (для zero-detect), и по отформатированной строке
     * (чтобы ловить смену типа: 38% -> 38 ₽ и т.п.).
     *
     * @param  array{added: array, updated: array, deleted: array}  $changes
     */
    private function trackFormatted(
        array &$changes,
        float $oldRaw,
        float $newRaw,
        string $oldFormatted,
        string $newFormatted,
        string $label,
    ): void {
        // Оба нуля — показывать нечего
        if ($oldRaw === 0.0 && $newRaw === 0.0) {
            return;
        }

        // Отображение идентично — ничего не изменилось
        if ($oldFormatted === $newFormatted) {
            return;
        }

        // Добавление: 0 -> N
        if ($oldRaw === 0.0 && $newRaw !== 0.0) {
            $changes['added'][] = [
                'label'  => $label,
                'value'  => $newFormatted,
                'format' => 'raw',
            ];

            return;
        }

        // Удаление: N -> 0
        if ($oldRaw !== 0.0 && $newRaw === 0.0) {
            $changes['deleted'][] = [
                'label'  => $label,
                'value'  => $oldFormatted,
                'format' => 'raw',
            ];

            return;
        }

        // Изменение: N -> M (в т.ч. смена типа при том же числе)
        $changes['updated'][] = [
            'label'  => $label,
            'old'    => $oldFormatted,
            'new'    => $newFormatted,
            'format' => 'raw',
        ];
    }

    private function formatFixForPeriod(float $value, string $periodName): string
    {
        $suffix = match ($periodName) {
            'hour'  => __('reports.salary_scheme.period.hour'),
            'day'   => __('reports.salary_scheme.period.day'),
            'month' => __('reports.salary_scheme.period.month'),
            default => '',
        };

        $money = $this->formatMoney($value);

        return $suffix !== '' ? "{$money} {$suffix}" : $money;
    }

    private function formatMinSalaryFix(float $value, int $periodType): string
    {
        $suffix = match ($periodType) {
            0       => __('reports.salary_scheme.min_salary_period.day'),
            1       => __('reports.salary_scheme.min_salary_period.month'),
            default => '',
        };

        $money = $this->formatMoney($value);

        return $suffix !== '' ? "{$money} {$suffix}" : $money;
    }

    private function formatRetroBonus(float $value, int $targetsType): string
    {
        $percent = $this->formatPercent($value);
        $suffix = match ($targetsType) {
            0       => __('reports.salary_scheme.retro_bonus_target.services'),
            1       => __('reports.salary_scheme.retro_bonus_target.goods'),
            2       => __('reports.salary_scheme.retro_bonus_target.both'),
            default => '',
        };

        return $suffix !== '' ? "{$percent} {$suffix}" : $percent;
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
