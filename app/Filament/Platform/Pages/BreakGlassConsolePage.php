<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Services\BreakGlassService;
use App\Modules\Platform\Models\Central\Tenant;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use UnitEnum;

class BreakGlassConsolePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'Governance';

    protected static ?string $navigationLabel = 'Break-Glass Console';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.platform.pages.break-glass-console';

    public ?string $tenant_id = null;

    public string $ticket_ref = '';

    public string $reason = '';

    public int $ttl_minutes = 30;

    public ?string $issuedPlainToken = null;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('tenant_id')
                ->label('Target Tenant')
                ->options(fn () => Tenant::on('central')->pluck('name', 'id')->all())
                ->required()
                ->searchable(),
            TextInput::make('ticket_ref')
                ->label('Support Ticket Reference')
                ->required()
                ->maxLength(80),
            Textarea::make('reason')
                ->label('Mandatory Diagnostic Justification')
                ->required(),
            TextInput::make('ttl_minutes')
                ->label('TTL Minutes (max 60)')
                ->numeric()
                ->minValue(1)
                ->maxValue(60)
                ->default(30)
                ->required(),
        ]);
    }

    public function issueToken(BreakGlassService $breakGlassService): void
    {
        /** @var PlatformUser $actor */
        $actor = auth('platform')->user();

        $result = $breakGlassService->issue(
            platformUser: $actor,
            tenantId: (string) $this->tenant_id,
            ticketRef: $this->ticket_ref,
            reason: $this->reason,
            ttlMinutes: $this->ttl_minutes,
        );

        $this->issuedPlainToken = $result['plain_token'];

        Notification::make()
            ->title('Break-Glass token issued and logged to Central + Tenant SHA-256 audit chains')
            ->warning()
            ->send();
    }
}
