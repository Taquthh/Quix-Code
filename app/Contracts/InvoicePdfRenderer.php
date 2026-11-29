<?php

declare(strict_types=1);

namespace App\Contracts;

/** Mengubah HTML dokumen invoice menjadi biner PDF. Dipisah agar mesin render bisa diganti dan diuji. */
interface InvoicePdfRenderer
{
    public function render(string $html): string;
}
