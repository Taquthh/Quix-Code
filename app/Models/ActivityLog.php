<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Builders\AppendOnlyBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Jejak audit append-only (T1-10): baris hanya bisa ditambah. Ubah/hapus lewat
 * instance model maupun query massal melempar LogicException.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'subject_type', 'subject_id', 'action', 'properties', 'ip', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Activity logs are append-only; rows can never be changed.');
        });

        static::deleting(function (): never {
            throw new LogicException('Activity logs are append-only; rows can never be deleted.');
        });
    }

    /**
     * @param  Builder  $query
     * @return AppendOnlyBuilder<static>
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        /** @var AppendOnlyBuilder<static> $builder */
        $builder = new AppendOnlyBuilder($query);

        return $builder;
    }

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
