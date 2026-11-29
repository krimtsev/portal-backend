<?php

namespace App\Integrations\Yclients\Resources\Salary;

use App\Integrations\Yclients\Core\ApiResource;
use App\Integrations\Yclients\YclientsException;

final class SalaryResource extends ApiResource
{
    /**
     * Получить список схем расчета
     *
     * @throws YclientsException
     */
    public function getSalaryList(int $companyId): array
    {
        return $this->client->get("company/{$companyId}/salary/param/list");
    }

    /**
     * Получить информацию по схеме расчета
     *
     * @throws YclientsException
     */
    public function getSalaryById(int $companyId, int $salaryId): array
    {
        return $this->client->get("company/{$companyId}/salary/param/{$salaryId}");
    }
}
