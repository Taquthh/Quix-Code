<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T2-06. Jejak PDF invoice yang dihasilkan server (dompdf, disk privat).
 * pdf_checksum = sha1 HTML yang dirender: PDF dibuat ulang hanya bila isi dokumen berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('pdf_path')->nullable();
            $table->string('pdf_checksum', 40)->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['pdf_path', 'pdf_checksum', 'pdf_generated_at']);
        });
    }
};
