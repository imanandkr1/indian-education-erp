<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CertificateTemplateResource\Pages;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CertificateTemplateResource extends Resource
{
    protected static ?string $model = CertificateTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 25;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(120),
            Select::make('certificate_type')
                ->options([
                    'tc' => 'Transfer Certificate (TC)',
                    'bonafide' => 'Bonafide Certificate',
                    'character' => 'Character Certificate',
                    'id_card' => 'Student ID Card',
                ])
                ->required(),
            Select::make('locale')
                ->options([
                    'en' => 'English (en)',
                    'hi' => 'Hindi / Bilingual (hi)',
                    'bi' => 'Bilingual English + Hindi (bi)',
                ])
                ->default('bi')
                ->required(),
            Toggle::make('is_active')->default(true),
            Textarea::make('html_template')
                ->label('Sanitized HTML Template (placeholders: {{institution_name}}, {{campus_name}}, {{student_name}}, {{admission_number}}, {{sr_number}}, {{academic_unit}}, {{section}}, {{session_code}}, {{serial_number}}, {{issued_date}})')
                ->rows(12)
                ->required()
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->badge()->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('certificate_type')->badge(),
                TextColumn::make('locale')->badge(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCertificateTemplates::route('/'),
            'create' => Pages\CreateCertificateTemplate::route('/create'),
            'edit' => Pages\EditCertificateTemplate::route('/{record}/edit'),
        ];
    }
}
