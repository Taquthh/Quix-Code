<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Support\ActivityLogger;

/*
 * T1-10: log audit append-only + trait Auditable untuk perubahan finansial.
 */

// ---------------------------------------------------------------- append-only

test('baris log tidak bisa diubah lewat model', function () {
    $log = ActivityLogger::log(ActivityAction::ProjectCreated, Project::factory()->create());

    expect(fn () => $log->update(['action' => 'status_changed']))->toThrow(LogicException::class)
        ->and(fn () => $log->forceFill(['properties' => ['x' => 1]])->save())->toThrow(LogicException::class)
        ->and($log->fresh()->action)->toBe('project_created');
});

test('baris log tidak bisa dihapus lewat model', function () {
    $log = ActivityLogger::log(ActivityAction::ProjectCreated, Project::factory()->create());

    expect(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(ActivityLog::count())->toBe(1);
});

test('query massal tidak bisa mengubah atau menghapus log', function () {
    ActivityLogger::log(ActivityAction::ProjectCreated, Project::factory()->create());

    expect(fn () => ActivityLog::query()->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => ActivityLog::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => ActivityLog::query()->forceDelete())->toThrow(LogicException::class)
        ->and(fn () => ActivityLog::query()->truncate())->toThrow(LogicException::class)
        ->and(ActivityLog::count())->toBe(1);
});

test('log tetap bisa ditambah dan dibaca', function () {
    $project = Project::factory()->create();

    ActivityLogger::log(ActivityAction::ProjectCreated, $project);
    ActivityLogger::changed(ActivityAction::PriceChanged, $project, 1, 2);

    expect(ActivityLog::query()->where('subject_id', $project->getKey())->count())->toBe(2);
});

// ---------------------------------------------------------------- Auditable

test('perubahan nominal invoice tercatat dengan pelaku, nilai lama dan baru', function () {
    $admin = User::factory()->admin()->create();
    $invoice = Invoice::factory()->create(['amount' => 1_000_000]);

    $this->actingAs($admin);
    $invoice->update(['amount' => 1_500_000]);

    $log = ActivityLog::query()->where('action', ActivityAction::InvoiceAmountChanged->value)->sole();

    expect($log->user_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe(Invoice::class)
        ->and($log->subject_id)->toBe($invoice->id)
        ->and($log->properties)->toEqual(['old' => 1_000_000, 'new' => 1_500_000])
        ->and($invoice->activityLogs()->count())->toBe(1);
});

test('perubahan nominal pembayaran dan total quotation tercatat', function () {
    $admin = User::factory()->admin()->create();
    $payment = Payment::factory()->create(['amount' => 5_000_000]);
    $quotation = Quotation::factory()->create(['total' => 26_400_000]);

    $this->actingAs($admin);
    $payment->update(['amount' => 6_000_000]);
    $quotation->update(['total' => 30_000_000]);

    expect(ActivityLog::query()->where('action', ActivityAction::PaymentAmountChanged->value)->sole()->properties)
        ->toEqual(['old' => 5_000_000, 'new' => 6_000_000])
        ->and(ActivityLog::query()->where('action', ActivityAction::QuotationTotalChanged->value)->sole()->properties)
        ->toEqual(['old' => 26_400_000, 'new' => 30_000_000]);
});

test('perubahan tanpa pelaku login dicatat sebagai aksi sistem', function () {
    $invoice = Invoice::factory()->create(['amount' => 1_000_000]);

    auth()->forgetUser();
    $invoice->update(['amount' => 2_000_000]);

    expect(ActivityLog::query()->where('action', ActivityAction::InvoiceAmountChanged->value)->sole()->user_id)->toBeNull();
});

test('atribut lain atau nilai yang sama tidak menghasilkan entri audit', function () {
    $invoice = Invoice::factory()->create(['amount' => 1_000_000]);

    $invoice->update(['due_date' => now()->addDays(30)]);
    $invoice->update(['amount' => 1_000_000]);

    expect(ActivityLog::query()->where('action', ActivityAction::InvoiceAmountChanged->value)->count())->toBe(0);
});

test('setiap aksi audit baru punya label ID dan EN', function () {
    foreach (['id', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach ([ActivityAction::InvoiceAmountChanged, ActivityAction::PaymentAmountChanged, ActivityAction::QuotationTotalChanged] as $action) {
            expect($action->label())->not->toBe("activity.actions.{$action->value}");
        }
    }
});
