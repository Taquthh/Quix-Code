<?php

declare(strict_types=1);

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Builder untuk model append-only (T1-10): tulis massal yang mengubah atau
 * menghapus baris ditolak, sehingga jejak audit tidak bisa dimanipulasi lewat
 * `ActivityLog::query()->update()` atau `->delete()`.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class AppendOnlyBuilder extends Builder
{
    public function update(array $values)
    {
        throw $this->immutable();
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw $this->immutable();
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw $this->immutable();
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw $this->immutable();
    }

    public function delete()
    {
        throw $this->immutable();
    }

    public function forceDelete()
    {
        throw $this->immutable();
    }

    public function truncate(): never
    {
        throw $this->immutable();
    }

    private function immutable(): LogicException
    {
        return new LogicException('Activity logs are append-only; rows can never be changed or deleted.');
    }
}
