<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\PublicContentCache;
use App\Support\WebpConverter;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $id
 * @property string|null $project_id
 * @property string $slug
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property list<string>|null $tech_stack
 * @property string|null $cover_path
 * @property bool $is_published
 * @property CarbonInterface|null $published_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
class CaseStudy extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = ['project_id', 'slug', 'title', 'summary', 'tech_stack', 'cover_path'];

    /** Konten publik berubah: buang cache daftar case study (T6-06). */
    protected static function booted(): void
    {
        $flush = static function (): void {
            PublicContentCache::flush();
        };

        static::saved($flush);
        static::deleted($flush);
        static::restored($flush);
        static::forceDeleted($flush);
    }

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
            'tech_stack' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** Ambil teks sesuai locale aktif; fallback ke Indonesia lalu bahasa apa pun yang ada. */
    public function localized(string $field, ?string $locale = null): string
    {
        $values = (array) $this->{$field};
        $locale ??= app()->getLocale();

        return $values[$locale] ?? $values['id'] ?? (reset($values) ?: '');
    }

    /** URL gambar sampul asli (disk publik), atau null bila belum ada. */
    public function coverUrl(): ?string
    {
        if (! is_string($this->cover_path) || $this->cover_path === '') {
            return null;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        return $disk->url($this->cover_path);
    }

    /**
     * URL versi WebP bila berkas pendamping (`nama.webp`) sudah dibuat lewat `images:webp` (T6-06).
     * Null bila tidak ada, atau bila sampul asli memang sudah WebP.
     */
    public function coverWebpUrl(): ?string
    {
        if (! is_string($this->cover_path) || $this->cover_path === '' || str_ends_with(strtolower($this->cover_path), '.webp')) {
            return null;
        }

        $webp = WebpConverter::siblingPath($this->cover_path);
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        return $disk->exists($webp) ? $disk->url($webp) : null;
    }
}
