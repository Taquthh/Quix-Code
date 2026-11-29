<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use Auditable, HasFactory;

    /** status, verified_by, verified_at diisi lewat aksi admin, bukan mass assignment. */
    protected $fillable = ['invoice_id', 'amount', 'method', 'proof_path', 'note'];

    /** @return array<string, ActivityAction> */
    protected function auditedAttributes(): array
    {
        return ['amount' => ActivityAction::PaymentAmountChanged];
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->invoice->currency);
    }
}
