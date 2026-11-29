<?php

declare(strict_types=1);

namespace App\Services\Pdf;

use App\Contracts\InvoicePdfRenderer;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/** Render PDF di server dengan dompdf. Tanpa akses jaringan, PHP, atau JavaScript dari dalam dokumen. */
final class DompdfInvoiceRenderer implements InvoicePdfRenderer
{
    public function render(string $html): string
    {
        if (! class_exists(Dompdf::class)) {
            throw new RuntimeException('dompdf/dompdf belum terpasang. Jalankan: composer require dompdf/dompdf');
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
