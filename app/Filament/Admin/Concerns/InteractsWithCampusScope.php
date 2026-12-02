<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

trait InteractsWithCampusScope
{
    protected static function currentTenantUser(): ?User
    {
        $user = auth('web')->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected static function applyActiveCampusScope(
        Builder $query,
        string $column = 'campus_id',
        bool $includeGlobalNull = false,
    ): Builder {
        if (!tenancy()->initialized) {
            return $query;
        }

        $activeCampusId = app(ActiveCampusContext::class)->getActiveCampusId(static::currentTenantUser());

        if ($activeCampusId === null) {
            return $query;
        }

        if ($includeGlobalNull) {
            return $query->where(static function (Builder $nested) use ($column, $activeCampusId): void {
                $nested->whereNull($column)->orWhere($column, $activeCampusId);
            });
        }

        return $query->where($column, $activeCampusId);
    }

    protected static function accessibleCampusSelect(
        string $column = 'campus_id',
        string $label = 'Campus',
        bool $required = true,
    ): Select {
        return Select::make($column)
            ->label($label)
            ->options(static function (ActiveCampusContext $campusContext): array {
                return $campusContext->accessibleCampuses(static::currentTenantUser())
                    ->pluck('name', 'id')
                    ->all();
            })
            ->default(static function (ActiveCampusContext $campusContext): ?int {
                return $campusContext->getActiveCampusId(static::currentTenantUser());
            })
            ->required($required)
            ->searchable();
    }
}
