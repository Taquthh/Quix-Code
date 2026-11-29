<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Audit otomatis perubahan nilai sensitif (T1-10).
 *
 * Model yang memakai trait ini mendeklarasikan atribut yang diawasi lewat
 * auditedAttributes() (atribut => ActivityAction). Setiap perubahan atribut itu
 * menghasilkan satu entri append-only di activity_logs dengan nilai lama/baru,
 * pelaku (user login, atau null untuk sistem), IP, dan user agent, apa pun jalur
 * kodenya: komponen Livewire, scheduler, webhook, maupun tinker.
 *
 * Atribut yang sudah dicatat dengan aksi bermakna di tempat lain (mis. status
 * invoice, harga proyek) sengaja tidak dideklarasikan agar tidak tercatat ganda.
 */
trait Auditable
{
    /** @return array<string, ActivityAction> atribut yang diawasi => aksi log */
    abstract protected function auditedAttributes(): array;

    public static function bootAuditable(): void
    {
        static::updated(static function (self $model): void {
            foreach ($model->auditedAttributes() as $attribute => $action) {
                if ($model->wasChanged($attribute)) {
                    ActivityLogger::changed(
                        $action,
                        $model,
                        $model->getOriginal($attribute),
                        $model->getAttribute($attribute),
                    );
                }
            }
        });
    }

    /** @return MorphMany<ActivityLog, $this> */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }
}
