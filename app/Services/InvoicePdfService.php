<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\InvoicePdfRenderer;
use App\Enums\Currency;
use App\Models\Invoice;
use App\Support\InvoiceDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * PDF invoice di disk privat (T2-06). HTML dirender dari partial yang sama dengan halaman cetak;
 * PDF dibuat ulang hanya bila checksum HTML berubah atau berkasnya hilang.
 */
class InvoicePdfService
{
    public function __construct(private readonly InvoicePdfRenderer $renderer) {}

    public static function disk(): string
    {
        return (string) config('quix.pdf.disk', 'local');
    }

    public static function pathFor(Invoice $invoice): string
    {
        return 'invoices/'.$invoice->getKey().'.pdf';
    }

    /** Nama berkas unduhan yang aman, mis. QC-2026-0001.pdf. */
    public static function downloadName(Invoice $invoice): string
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $invoice->invoice_number), '-');

        return ($name !== '' ? $name : 'invoice').'.pdf';
    }

    /**
     * Format angka mengikuti mata uang invoice (IDR: id, lainnya: en) agar PDF tidak bergantung pada
     * bahasa pengguna yang memicu job.
     */
    public function html(Invoice $invoice): string
    {
        $invoice->loadMissing(['project.client:id,name,email', 'items']);

        $previous = app()->getLocale();
        app()->setLocale($invoice->getAttribute('currency') === Currency::IDR ? 'id' : 'en');

        try {
            return view('invoices.pdf', ['invoice' => $invoice] + InvoiceDocument::data())->render();
        } finally {
            app()->setLocale($previous);
        }
    }

    /** Menjamin PDF terkini tersimpan di disk privat dan mengembalikan path-nya. */
    public function ensure(Invoice $invoice, bool $force = false): string
    {
        $html = $this->html($invoice);
        $checksum = sha1($html);
        $path = self::pathFor($invoice);
        $disk = Storage::disk(self::disk());

        if (! $force
            && $invoice->pdf_path === $path
            && $invoice->pdf_checksum === $checksum
            && $disk->exists($path)) {
            return $path;
        }

        $binary = $this->renderer->render($html);

        if (! $disk->put($path, $binary)) {
            throw new RuntimeException("Gagal menyimpan PDF invoice {$invoice->invoice_number} ke disk.");
        }

        $generatedAt = now();

        // Query langsung: jejak PDF bukan perubahan data keuangan, jadi updated_at dan audit tidak ikut berubah.
        DB::table($invoice->getTable())->where($invoice->getKeyName(), $invoice->getKey())->update([
            'pdf_path' => $path,
            'pdf_checksum' => $checksum,
            'pdf_generated_at' => $generatedAt,
        ]);

        $invoice->setRawAttributes(array_merge($invoice->getAttributes(), [
            'pdf_path' => $path,
            'pdf_checksum' => $checksum,
            'pdf_generated_at' => $generatedAt->toDateTimeString(),
        ]), true);

        return $path;
    }
}
