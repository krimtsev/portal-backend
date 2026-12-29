<?php

declare(strict_types=1);

namespace App\Http\Resources\User;

use App\Models\Partner\Partner;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Кто вошёл через внешний сервис: пользователь, роль и филиалы
 *
 * @mixin User
 */
final class ExternalSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $partners = Partner::query()
            ->whereIn('id', $this->allowedPartnerIds())
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'user' => [
                'id'    => $this->id,
                'login' => $this->login,
                'name'  => $this->name,
                'role'  => $this->role,
            ],
            'partner'  => $partners->firstWhere('id', $this->partner_id),
            'partners' => $partners,
        ];
    }
}
