<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\GenerateInvoicePdf;
use App\Models\Invoice;
use App\Services\InvoicePdfService;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Unduh PDF invoice. Otorisasi sama dengan halaman cetak; PDF dibuat lewat job bila belum ada atau sudah usang. */
class InvoicePdfController extends Controller
{
    public function __invoke(string $invoice): StreamedResponse
    {
        $record = Invoice::query()
            ->visibleTo(auth()->user())
            ->findOrFail($invoice);

        $this->authorize('download', $record);

        // Sinkron agar unduhan langsung tersedia; ensure() hanya merender ulang bila isi dokumen berubah.
        GenerateInvoicePdf::dispatchSync($record->id);
        $record->refresh();

        $disk = Storage::disk(InvoicePdfService::disk());

        if ($record->pdf_path === null || ! $disk->exists($record->pdf_path)) {
            throw new RuntimeException("PDF invoice {$record->invoice_number} tidak tersedia setelah pembuatan.");
        }

        $response = $disk->download($record->pdf_path, InvoicePdfService::downloadName($record), [
            'Content-Type' => 'application/pdf',
        ]);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
