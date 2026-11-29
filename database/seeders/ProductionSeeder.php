<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ActivityAction;
use App\Enums\Currency;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data awal produksi (T1-13): admin pertama, pengaturan bawaan, template notifikasi ID/EN.
 * Tanpa data demo. Idempoten: aman dijalankan ulang, tidak menimpa pengaturan yang sudah
 * diubah admin dan tidak membuat admin kedua atau mereset kata sandi.
 *
 *   php artisan db:seed --class=ProductionSeeder --force
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedSettings();
            $this->seedFirstAdmin();
        });

        $this->call(NotificationTemplateSeeder::class);
    }

    private function seedSettings(): void
    {
        foreach ($this->defaultSettings() as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /** @return array<string, array<string, mixed>> Bentuk nilai sama dengan yang disimpan halaman Pengaturan admin. */
    private function defaultSettings(): array
    {
        return [
            'company.name' => ['value' => 'Quix Code'],
            'company.address' => ['value' => ''],
            'company.npwp' => ['value' => ''],
            'bank.name' => ['value' => 'Bank (isi di Pengaturan)'],
            'bank.account_name' => ['value' => 'Nama pemilik rekening (isi di Pengaturan)'],
            'bank.account_number' => ['value' => '0000000000'],
            'tax.rate_bp' => ['basis_points' => 1100],
            'invoice.footer.id' => ['value' => 'Terima kasih atas kepercayaan Anda. Pembayaran dilakukan melalui transfer ke rekening di atas; sertakan nomor invoice pada berita transfer.'],
            'invoice.footer.en' => ['value' => 'Thank you for your trust. Please pay by bank transfer to the account above and include the invoice number in the transfer note.'],
            'quotation.terms.id' => ['value' => "1. Penawaran berlaku sampai tanggal yang tercantum.\n2. Pekerjaan dimulai setelah pembayaran DP terverifikasi.\n3. Revisi di luar batas gratis dan permintaan fitur baru ditagihkan terpisah sebagai Change Request.\n4. Serah terima dilakukan setelah pelunasan."],
            'quotation.terms.en' => ['value' => "1. This quotation is valid until the date shown.\n2. Work starts once the down payment is verified.\n3. Revisions beyond the free limit and new feature requests are billed separately as Change Requests.\n4. Handover takes place after full payment."],
        ];
    }

    private function seedFirstAdmin(): void
    {
        // Idempoten: bila sudah ada admin (termasuk yang dihapus lunak), tidak ada yang dibuat atau diubah.
        if (User::withTrashed()->where('role', UserRole::Admin)->exists()) {
            return;
        }

        $email = config('quix.first_admin.email');

        if (blank($email)) {
            throw new RuntimeException('Set QUIX_ADMIN_EMAIL in .env before seeding the first admin.');
        }

        $password = config('quix.first_admin.password');
        $generated = blank($password);
        $password = $generated ? Str::password(24, symbols: false) : (string) $password;

        $admin = new User;
        $admin->forceFill([
            'name' => config('quix.first_admin.name') ?: 'Admin Quix',
            'email' => $email,
            'password' => $password,
            'role' => UserRole::Admin,
            'is_active' => true,
            'email_verified_at' => now(),
            'locale' => 'id',
            'preferred_currency' => Currency::IDR,
            'whatsapp_opt_in' => false,
            'must_change_password' => true,
        ])->save();

        ActivityLogger::log(ActivityAction::UserCreated, $admin, ['role' => UserRole::Admin->value, 'source' => 'production_seeder'], $admin);

        if ($generated) {
            $this->command?->warn("Kata sandi awal admin ({$email}): {$password}");
            $this->command?->warn('Simpan sekarang; kata sandi tidak ditampilkan lagi. Admin wajib menggantinya dan mengaktifkan 2FA saat login pertama.');
        }
    }
}
