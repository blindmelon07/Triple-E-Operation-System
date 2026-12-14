<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoidRequest extends Model
{
    protected $fillable = [
        'sale_id',
        'sale_item_id',
        'sale_payment_id',
        'type',
        'requested_by_id',
        'cash_register_session_id',
        'void_reason',
        'status',
        'reviewed_by_id',
        'reviewed_at',
        'rejection_reason',
        'refund_mode',
        'credited_amount',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at'     => 'datetime',
            'credited_amount' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    /**
     * The replacement line(s) for an 'exchange' type request — one returned
     * item can be swapped for several replacement products.
     */
    public function exchangeItems(): HasMany
    {
        return $this->hasMany(ExchangeItem::class);
    }

    /**
     * Whether this request is to void a single line item rather than the whole
     * sale. An exchange also targets a single item, but swaps it rather than
     * removing it, so it deliberately falls outside this.
     */
    public function isItemVoid(): bool
    {
        return $this->sale_item_id !== null && ! $this->isItemExchange();
    }

    /**
     * Whether this request swaps one line item for a different product.
     */
    public function isItemExchange(): bool
    {
        return $this->type === 'exchange';
    }

    /**
     * The Settle Invoice payment a 'payment_void' request wants undone. Loaded
     * even once voided, so an approved request still shows what it voided.
     */
    public function salePayment(): BelongsTo
    {
        return $this->belongsTo(SalePayment::class)->withoutGlobalScope('notVoided');
    }

    /**
     * Whether this request undoes one Settle Invoice payment, leaving the sale
     * itself standing.
     */
    public function isPaymentVoid(): bool
    {
        return $this->type === 'payment_void';
    }

    /**
     * Whether this request voids a whole sale rung up in an earlier (other)
     * register session than the one asking. Such a sale's own session is
     * already closed and reconciled, so its money is handed back out of the
     * requesting session instead of being taken off the old one.
     */
    public function isPastSaleVoid(): bool
    {
        return $this->sale_item_id === null
            && ! $this->isPaymentVoid()
            && ! $this->isItemExchange()
            && $this->cash_register_session_id !== null
            && (int) $this->sale?->cash_register_session_id !== (int) $this->cash_register_session_id;
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function cashRegisterSession(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
