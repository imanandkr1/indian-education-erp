<?php

declare(strict_types=1);

namespace App\Filament\Admin\Concerns;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Throwable;

trait InteractsWithPiiReveal
{
    /**
     * Build a table row action that performs RBAC-checked, reason-required,
     * SHA-256 audited PII revelation via PiiRevealService.
     *
     * @param  Closure(Model): (?string)  $rawValueResolver
     * @param  null|Closure(Model): (?int)  $campusIdResolver
     */
    protected static function piiRevealAction(
        string $name,
        string $label,
        string $fieldName,
        string $displayLabel,
        Closure $rawValueResolver,
        ?Closure $campusIdResolver = null,
    ): Action {
        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-eye')
            ->modalDescription('Accessing unmasked PII is recorded permanently in the tamper-evident SHA-256 audit log without storing plaintext.')
            ->schema([
                Textarea::make('reveal_reason')
                    ->label('Mandatory Audit Reason')
                    ->required()
                    ->maxLength(300),
            ])
            ->visible(static function (Model $record) use ($fieldName, $rawValueResolver): bool {
                $actor = auth('web')->user();
                if (!$actor instanceof User) {
                    return false;
                }

                $raw = $rawValueResolver($record);
                if ($raw === null || $raw === '') {
                    return false;
                }

                return app(PiiRevealService::class)->canReveal($actor, $fieldName);
            })
            ->action(static function (Model $record, array $data, PiiRevealService $revealService) use ($fieldName, $displayLabel, $rawValueResolver, $campusIdResolver): void {
                $actor = auth('web')->user();
                if (!$actor instanceof User) {
                    return;
                }

                $raw = (string) ($rawValueResolver($record) ?? '');
                $campusId = $campusIdResolver !== null ? $campusIdResolver($record) : null;

                try {
                    $revealed = $revealService->reveal(
                        actor: $actor,
                        subjectType: $record::class,
                        subjectId: (int) $record->getKey(),
                        fieldName: $fieldName,
                        rawValue: $raw,
                        revealReason: (string) $data['reveal_reason'],
                        campusId: $campusId,
                    );

                    Notification::make()
                        ->title("{$displayLabel} Revealed (Audited)")
                        ->body("{$displayLabel}: {$revealed}")
                        ->info()
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()
                        ->title($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
