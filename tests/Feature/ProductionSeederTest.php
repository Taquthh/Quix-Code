<?php

use App\Enums\UserRole;
use App\Livewire\Settings\Security;
use App\Models\NotificationTemplate;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\TaxSettings;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
 * T1-13: seeder produksi idempoten (admin pertama, settings default, template notifikasi).
 */

beforeEach(function () {
    config([
        'quix.first_admin.name' => 'Admin Produksi',
        'quix.first_admin.email' => 'owner@quixcode.test',
        'quix.first_admin.password' => 'password',
    ]);
});

test('membuat admin pertama, settings default, dan template notifikasi tanpa data demo', function () {
    $this->seed(ProductionSeeder::class);

    $admin = User::query()->sole();

    expect($admin->email)->toBe('owner@quixcode.test')
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and(Project::count())->toBe(0)
        ->and(Setting::query()->whereIn('key', [
            'company.name', 'tax.rate_bp', 'bank.name', 'bank.account_name', 'bank.account_number',
            'invoice.footer.id', 'invoice.footer.en', 'quotation.terms.id', 'quotation.terms.en',
        ])->count())->toBe(9)
        ->and(NotificationTemplate::count())->toBeGreaterThan(0);
});

test('PPN bawaan 11 persen tersimpan dalam basis point', function () {
    $this->seed(ProductionSeeder::class);

    expect(TaxSettings::rateBp())->toBe(1100);
});

test('dijalankan ulang tidak menggandakan data dan tidak menimpa perubahan admin', function () {
    $this->seed(ProductionSeeder::class);

    Setting::query()->where('key', 'tax.rate_bp')->update(['value' => ['basis_points' => 0]]);
    Setting::query()->where('key', 'company.name')->update(['value' => ['value' => 'PT Quix Kreasi']]);
    $admin = User::query()->sole();
    $hash = $admin->password;
    $settings = Setting::count();
    $templates = NotificationTemplate::count();

    $this->seed(ProductionSeeder::class);

    expect(User::count())->toBe(1)
        ->and(User::query()->sole()->password)->toBe($hash)
        ->and(Setting::count())->toBe($settings)
        ->and(NotificationTemplate::count())->toBe($templates)
        ->and(TaxSettings::rateBp())->toBe(0)
        ->and(Setting::query()->where('key', 'company.name')->first()->value)->toBe(['value' => 'PT Quix Kreasi']);
});

test('tidak membuat admin kedua bila sudah ada admin', function () {
    User::factory()->admin()->create(['email' => 'existing@quixcode.test']);

    $this->seed(ProductionSeeder::class);

    expect(User::where('role', UserRole::Admin)->count())->toBe(1)
        ->and(User::where('email', 'owner@quixcode.test')->exists())->toBeFalse();
});

test('gagal dengan pesan jelas bila email admin pertama belum diatur', function () {
    config(['quix.first_admin.email' => null]);

    expect(fn () => $this->seed(ProductionSeeder::class))->toThrow(RuntimeException::class, 'QUIX_ADMIN_EMAIL');
    expect(User::count())->toBe(0);
});

test('tanpa kata sandi di konfigurasi, seeder membuat kata sandi acak yang valid', function () {
    config(['quix.first_admin.password' => null]);

    $this->seed(ProductionSeeder::class);

    $admin = User::query()->sole();

    expect($admin->password)->not->toBeEmpty()
        ->and(Hash::check('password', $admin->password))->toBeFalse();
});

test('admin pertama dapat login tetapi wajib ganti kata sandi sebelum membuka area admin', function () {
    $this->seed(ProductionSeeder::class);

    $this->post(route('login.store'), ['email' => 'owner@quixcode.test', 'password' => 'password'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated();

    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('status', __('auth.password_change_required'));
});

test('setelah kata sandi diganti, admin hanya perlu mengaktifkan 2FA', function () {
    $this->seed(ProductionSeeder::class);
    $admin = User::query()->sole();

    Livewire::actingAs($admin)->test(Security::class)
        ->set('current_password', 'password')
        ->set('password', 'Kata-Sandi-Baru-9!x')
        ->set('password_confirmation', 'Kata-Sandi-Baru-9!x')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect($admin->fresh()->must_change_password)->toBeFalse();

    // Penjaga 2FA yang sudah ada (T1-08) tetap berlaku.
    $this->actingAs($admin->fresh())->get(route('admin.dashboard'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('status', __('auth.admin_two_factor_required'));
});
