<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CertificateIssueResource\Pages;

use App\Filament\Admin\Resources\CertificateIssueResource;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

class ListCertificateIssues extends ListRecords
{
    protected static string $resource = CertificateIssueResource::class;

    #[On('campus-switched')]
    public function refreshOnCampusSwitch(): void
    {
        $this->resetTable();
    }
}
