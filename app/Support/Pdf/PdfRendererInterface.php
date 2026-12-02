<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/**
 * Abstract HTML-to-PDF renderer contract.
 *
 * Production uses Headless Chromium via Spatie Browsershot (`BrowsershotPdfRenderer`)
 * with `Noto Sans Devanagari` fonts for accurate Hindi/Devanagari rendering (NO DomPDF).
 */
interface PdfRendererInterface
{
    /**
     * Render sanitized UTF-8 HTML into raw PDF binary bytes.
     *
     * @param  array<string, mixed>  $options
     */
    public function renderHtmlToPdf(string $html, array $options = []): string;
}
