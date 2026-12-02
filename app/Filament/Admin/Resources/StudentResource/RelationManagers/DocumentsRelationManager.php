<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\RelationManagers;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentDocument;
use App\Modules\Student\Services\DocumentVaultService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('document_type')
                ->options([
                    'birth_certificate' => 'Birth Certificate',
                    'transfer_certificate_prev' => 'Previous Transfer Certificate',
                    'marksheet_prev' => 'Previous Marksheet',
                    'residence_proof' => 'Residence Proof',
                    'bpl_certificate' => 'BPL Certificate',
                    'caste_certificate' => 'Category Certificate',
                    'other' => 'Other Verified Document',
                ])
                ->required(),
            FileUpload::make('document_file')
                ->label('Document File (PDF, JPG, PNG, DOCX; private tenant_s3)')
                ->storeFiles(false)
                ->acceptedFileTypes([
                    'application/pdf',
                    'image/jpeg',
                    'image/png',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ])
                ->maxSize(10240)
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('document_type')->badge(),
                TextColumn::make('original_filename')->searchable(),
                TextColumn::make('mime_type')->label('MIME'),
                TextColumn::make('file_size_bytes')->label('Bytes')->numeric(),
                TextColumn::make('verified_at')->dateTime()->placeholder('Pending'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Upload Vault Document')
                    ->using(function (array $data, DocumentVaultService $vaultService): StudentDocument {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();
                        $actor = auth('web')->user();
                        $file = $data['document_file'] ?? null;

                        if (!$file instanceof TemporaryUploadedFile) {
                            throw new \InvalidArgumentException('Uploaded file is missing.');
                        }

                        try {
                            return $vaultService->storeStudentDocument(
                                student: $student,
                                documentType: (string) $data['document_type'],
                                originalFilename: $file->getClientOriginalName(),
                                mimeType: (string) $file->getMimeType(),
                                contents: (string) $file->get(),
                                verifiedByUserId: $actor instanceof User ? (int) $actor->id : null,
                            );
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ])
            ->recordActions([
                Action::make('downloadVaultDocument')
                    ->label('Download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function (StudentDocument $record): StreamedResponse {
                        return response()->streamDownload(
                            static function () use ($record): void {
                                echo (string) Storage::disk('tenant_s3')->get($record->s3_path);
                            },
                            $record->original_filename,
                            ['Content-Type' => $record->mime_type],
                        );
                    }),
            ]);
    }
}
