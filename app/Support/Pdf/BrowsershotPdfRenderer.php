<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Spatie\Browsershot\Browsershot;

/**
 * Headless Chromium PDF Renderer powered by Spatie Browsershot + Noto Sans Devanagari.
 *
 * Security (Safeguard #2):
 *  - JavaScript execution & redirects disabled via Chromium flags / Browsershot options.
 *  - Certificate templates enforce CSP (`default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:`).
 */
class BrowsershotPdfRenderer implements PdfRendererInterface
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function renderHtmlToPdf(string $html, array $options = []): string
    {
        $browsershot = Browsershot::html($html)
            ->disableJavascript()
            ->disableRedirects()
            ->showBackground()
            ->format(is_string($options['format'] ?? null) ? $options['format'] : 'A4');

        $chromePath = config('erp.browsershot.chrome_path');
        if (is_string($chromePath) && trim($chromePath) !== '') {
            $browsershot->setChromePath($chromePath);
        }

        $nodeBinary = config('erp.browsershot.node_binary');
        if (is_string($nodeBinary) && trim($nodeBinary) !== '') {
            $browsershot->setNodeBinary($nodeBinary);
        }

        $npmBinary = config('erp.browsershot.npm_binary');
        if (is_string($npmBinary) && trim($npmBinary) !== '') {
            $browsershot->setNpmBinary($npmBinary);
        }

        if ((bool) config('erp.browsershot.no_sandbox', false)) {
            $browsershot->noSandbox();
        }

        $timeout = (int) config('erp.browsershot.timeout_seconds', 60);
        if ($timeout > 0) {
            $browsershot->timeout($timeout);
        }

        return $browsershot->pdf();
    }
}
