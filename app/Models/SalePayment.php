<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalePayment extends Model
{
    /**
     * Voided payments stay in the table for the audit trail, but nothing should
     * count them: reports, balances, refunds and whole-sale voids all read
     * through this model, so they are hidden here once instead of everywhere.
     * Use withVoided() to see them.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('notVoided', fn (Builder $query) => $query->whereNull('voided_at'));
    }

    protected $fillable = [
        'sale_id',
        'amount',
        'withholding_amount',
        'payment_method',
        'reference_number',
        'cash_register_session_id',
        'recorded_by_id',
        'balance_after',
        'voided_at',
        'voided_by_id',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    public static function withVoided(): Builder
    {
        return static::withoutGlobalScope('notVoided');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function cashRegisterSession(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
