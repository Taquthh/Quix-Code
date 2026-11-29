<?php

use App\Contracts\InvoicePdfRenderer;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\ProjectStatus;
use App\Jobs\GenerateInvoicePdf;
use App\Livewire\Admin\Dashboard\ReceivablesAging;
use App\Livewire\Admin\Leads\Index as LeadsIndex;
use App\Livewire\Admin\Projects\Form as ProjectForm;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Penutup Tahap 2: T2-06 (PDF server-side lewat job), T2-10 (pipeline lead + duplikat WhatsApp),
 * T2-11 (skeleton Command Center).
 */

beforeEach(function () {
    app()->setLocale('id');
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
    $this->staff = User::factory()->staff()->create();
    $this->client = User::factory()->client()->create();
});

/** Renderer palsu: mencatat HTML dan jumlah panggilan tanpa memerlukan dompdf. */
function stageTwoFakePdfRenderer(): object
{
    $fake = new class implements InvoicePdfRenderer
    {
        public int $calls = 0;

        public string $html = '';

        public function render(string $html): string
        {
            $this->calls++;
            $this->html = $html;

            return '%PDF-1.4 fake '.sha1($html);
        }
    };

    app()->instance(InvoicePdfRenderer::class, $fake);

    return $fake;
}

/* ------------------------------------------------------------------ T2-06 */

it('job membuat PDF invoice di disk privat dan hanya merender ulang bila isi berubah', function () {
    Storage::fake('local');
    $fake = stageTwoFakePdfRenderer();
    $project = Project::factory()->for($this->client, 'client')->create();
    $invoice = Invoice::factory()->for($project)->create(['invoice_number' => 'QC/'.now()->year.'/0042']);

    GenerateInvoicePdf::dispatchSync($invoice->id);
    $invoice->refresh();

    expect($invoice->pdf_path)->toBe('invoices/'.$invoice->id.'.pdf')
        ->and($invoice->pdf_checksum)->toHaveLength(40)
        ->and($invoice->pdf_generated_at)->not->toBeNull()
        ->and($fake->calls)->toBe(1);
    Storage::disk('local')->assertExists($invoice->pdf_path);

    GenerateInvoicePdf::dispatchSync($invoice->id);
    expect($fake->calls)->toBe(1);

    Setting::query()->create(['key' => 'bank.name', 'value' => ['value' => 'Bank Uji Nusantara']]);
    GenerateInvoicePdf::dispatchSync($invoice->id);

    expect($fake->calls)->toBe(2)->and($fake->html)->toContain('Bank Uji Nusantara');

    GenerateInvoicePdf::dispatchSync($invoice->id, force: true);
    expect($fake->calls)->toBe(3);
});

it('job mengabaikan invoice yang tidak ada', function () {
    Storage::fake('local');
    $fake = stageTwoFakePdfRenderer();

    GenerateInvoicePdf::dispatchSync('01HZZZZZZZZZZZZZZZZZZZZZZZ');

    expect($fake->calls)->toBe(0);
});

it('isi PDF sama dengan halaman cetak (rekening, NPWP, footer, nominal)', function () {
    Storage::fake('local');
    $fake = stageTwoFakePdfRenderer();
    foreach ([
        'company.name' => 'Quix Code Studio', 'company.npwp' => '01.234.567.8-901.000',
        'bank.name' => 'Bank Uji', 'bank.account_name' => 'PT Quix Code', 'bank.account_number' => '1234567890',
        'invoice.footer.id' => 'Terima kasih atas kepercayaan Anda.', 'invoice.footer.en' => 'Thank you for your trust.',
    ] as $key => $value) {
        Setting::query()->create(['key' => $key, 'value' => ['value' => $value]]);
    }
    $project = Project::factory()->for($this->client, 'client')->create(['title' => 'Website Acme']);
    $invoice = Invoice::factory()->for($project)->create(['invoice_number' => 'QC/'.now()->year.'/0042', 'amount' => 10_000_000]);

    GenerateInvoicePdf::dispatchSync($invoice->id);
    $print = $this->actingAs($this->admin)->get(route('admin.invoices.print', ['invoice' => $invoice->id]))->assertOk();

    foreach ([
        $invoice->invoice_number, 'Website Acme', $this->client->name, 'Rp 10.000.000',
        'Quix Code Studio', '01.234.567.8-901.000', 'Bank Uji', 'PT Quix Code', '1234567890',
        'Terima kasih atas kepercayaan Anda.', 'Thank you for your trust.',
        'Ditagihkan kepada / Bill to', 'Jumlah / Amount', 'Belum Dibayar / Unpaid',
    ] as $needle) {
        expect($fake->html)->toContain(e($needle));
        $print->assertSee($needle);
    }

    $print->assertSee(route('admin.invoices.pdf', ['invoice' => $invoice->id]), false);
});

it('format angka PDF mengikuti mata uang invoice dan locale pemanggil dipulihkan', function () {
    Storage::fake('local');
    $fake = stageTwoFakePdfRenderer();
    $project = Project::factory()->for($this->client, 'client')->create(['currency' => Currency::USD]);
    $invoice = Invoice::factory()->for($project)->create(['currency' => Currency::USD, 'amount' => 123_456]);

    GenerateInvoicePdf::dispatchSync($invoice->id);

    expect($fake->html)->toContain(Money::of(123_456, Currency::USD)->format('en'))
        ->and(app()->getLocale())->toBe('id');
});

it('unduh PDF invoice diotorisasi seperti halaman cetak', function () {
    Storage::fake('local');
    stageTwoFakePdfRenderer();
    $project = Project::factory()->for($this->client, 'client')->create();
    $invoice = Invoice::factory()->for($project)->create(['invoice_number' => 'QC/'.now()->year.'/0042']);
    $draft = Invoice::factory()->for($project)->create(['status' => InvoiceStatus::Draft]);
    $otherClient = User::factory()->client()->create();
    $url = route('admin.invoices.pdf', ['invoice' => $invoice->id]);

    $this->get($url)->assertRedirect(route('login'));

    $this->actingAs($this->client)->get($url)
        ->assertOk()
        ->assertDownload('QC-'.now()->year.'-0042.pdf')
        ->assertHeader('Content-Type', 'application/pdf');
    Storage::disk('local')->assertExists('invoices/'.$invoice->id.'.pdf');

    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->actingAs($this->admin)->get(route('admin.invoices.pdf', ['invoice' => $draft->id]))->assertOk();

    $this->actingAs($this->client)->get(route('admin.invoices.pdf', ['invoice' => $draft->id]))->assertNotFound();
    $this->actingAs($otherClient)->get($url)->assertNotFound();
    $this->actingAs($this->staff)->get($url)->assertNotFound();
});

it('PDF dompdf asli valid bila dompdf terpasang', function () {
    Storage::fake('local');
    $project = Project::factory()->for($this->client, 'client')->create();
    $invoice = Invoice::factory()->for($project)->create();

    GenerateInvoicePdf::dispatchSync($invoice->id);
    $invoice->refresh();

    expect(Storage::disk('local')->get($invoice->pdf_path))->toStartWith('%PDF');
})->skip(! class_exists(Dompdf::class), 'dompdf belum terpasang: jalankan composer require dompdf/dompdf');

/* ------------------------------------------------------------------ T2-10 */

it('admin form menolak nomor WhatsApp klien yang sudah terdaftar', function () {
    User::factory()->client()->create(['whatsapp' => '628111222333']);
    $this->actingAs($this->admin);

    Livewire::test(ProjectForm::class)
        ->set('newClient', true)
        ->set('client_name', 'Prospek Ganda')
        ->set('client_email', 'ganda@example.test')
        ->set('client_whatsapp', '628111222333')
        ->set('lead_source', 'manual')
        ->set('title', 'Proyek ganda')
        ->call('save')
        ->assertHasErrors('client_whatsapp');

    expect(User::query()->where('email', 'ganda@example.test')->exists())->toBeFalse();
});

it('pipeline lead menampilkan prospek per status dengan jumlahnya', function () {
    Project::factory()->for($this->client, 'client')->create(['title' => 'Prospek Baru', 'status' => ProjectStatus::Lead]);
    Project::factory()->for($this->client, 'client')->create(['title' => 'Prospek Ditawar', 'status' => ProjectStatus::Quoted]);
    Project::factory()->for($this->client, 'client')->create(['title' => 'Prospek Nego A', 'status' => ProjectStatus::Negotiating]);
    Project::factory()->for($this->client, 'client')->create(['title' => 'Prospek Nego B', 'status' => ProjectStatus::Negotiating]);
    Project::factory()->for($this->client, 'client')->create(['title' => 'Sudah Aktif', 'status' => ProjectStatus::Active]);
    $this->actingAs($this->admin);

    Livewire::test(LeadsIndex::class)
        ->set('display', 'board')
        ->assertSee('data-leads-board', false)
        ->assertSee('Prospek Baru')
        ->assertSee('Prospek Ditawar')
        ->assertSee('Prospek Nego A')
        ->assertSee('Prospek Nego B')
        ->assertDontSee('Sudah Aktif')
        ->assertViewHas('board', fn (array $board) => collect($board)
            ->mapWithKeys(fn (array $column) => [$column['status']->value => $column['total']])
            ->all() === ['lead' => 1, 'quoted' => 1, 'negotiating' => 2]);
});

it('pipeline lead membatasi kartu per kolom tetapi tetap menghitung total', function () {
    Project::factory()->count(LeadsIndex::BOARD_LIMIT + 3)->for($this->client, 'client')->create(['status' => ProjectStatus::Lead]);
    $this->actingAs($this->admin);

    Livewire::test(LeadsIndex::class)
        ->set('display', 'board')
        ->assertViewHas('board', function (array $board) {
            $lead = collect($board)->firstWhere(fn (array $column) => $column['status'] === ProjectStatus::Lead);

            return $lead['total'] === LeadsIndex::BOARD_LIMIT + 3 && $lead['leads']->count() === LeadsIndex::BOARD_LIMIT;
        });
});

it('jumlah query pipeline lead tetap saat prospek bertambah (tanpa N+1)', function () {
    $this->actingAs($this->admin);
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(LeadsIndex::class)->set('display', 'board');

        return count(DB::getQueryLog());
    };

    // Setiap kolom berisi satu prospek agar eager load tiap kolom sudah terhitung di pengukuran awal.
    foreach ([ProjectStatus::Lead, ProjectStatus::Quoted, ProjectStatus::Negotiating] as $status) {
        Project::factory()->for($this->client, 'client')->create(['status' => $status]);
    }
    $count(); // pemanasan
    $sedikit = $count();

    foreach ([ProjectStatus::Lead, ProjectStatus::Quoted, ProjectStatus::Negotiating] as $status) {
        Project::factory()->count(6)->create(['status' => $status]);
    }

    expect($count())->toBe($sedikit);
});

it('tampilan lead tidak dikenal kembali ke daftar dan staf ditolak', function () {
    $this->actingAs($this->admin);

    Livewire::test(LeadsIndex::class)
        ->call('setDisplay', 'board')
        ->assertSet('display', 'board')
        ->call('setDisplay', 'apa-saja')
        ->assertSet('display', 'list');

    $this->actingAs($this->staff);
    Livewire::test(LeadsIndex::class)->assertForbidden();
});

/* ------------------------------------------------------------------ T2-11 */

it('widget piutang dimuat lazy dengan skeleton lalu menampilkan angka', function () {
    config(['quix.dashboard.lazy_widgets' => true]);
    cache()->forget('admin.dashboard.invoice_aging');
    $project = Project::factory()->for($this->client, 'client')->create();
    Invoice::factory()->for($project)->create([
        'status' => InvoiceStatus::Sent,
        'amount' => 20_000,
        'paid_amount' => 5_000,
        'due_date' => now()->subDays(3)->toDateString(),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('data-widget="receivables-aging-skeleton"', false)
        ->assertSee('aria-busy="true"', false)
        ->assertDontSee('Rp 15.000');

    Livewire::test(ReceivablesAging::class)
        ->assertSee('0–7 hari')
        ->assertSee('Rp 15.000')
        ->assertDontSee('aria-busy="true"', false);
});

it('widget piutang hanya untuk admin', function () {
    config(['quix.dashboard.lazy_widgets' => true]);

    $this->actingAs($this->staff)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('receivables-aging', false);

    Livewire::test(ReceivablesAging::class)->assertForbidden();
});
