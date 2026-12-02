<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/**
 * Deterministic in-memory PDF test double capturing sanitized HTML for Pest assertions
 * without requiring a Chromium binary during headless CI runs.
 */
class FakePdfRenderer implements PdfRendererInterface
{
    public ?string $lastRenderedHtml = null;

    /**
     * @var array<string, mixed>
     */
    public array $lastOptions = [];

    /**
     * @param  array<string, mixed>  $options
     */
    public function renderHtmlToPdf(string $html, array $options = []): string
    {
        $this->lastRenderedHtml = $html;
        $this->lastOptions = $options;

        return "%PDF-1.4\n% FakePdfRenderer output\n%%EOF\n";
    }
}
