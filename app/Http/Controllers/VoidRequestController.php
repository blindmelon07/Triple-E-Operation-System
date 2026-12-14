<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashRegisterSession;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\VoidRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoidRequestController extends Controller
{
    public function pending(): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $requests = VoidRequest::with(['sale.customer', 'saleItem.product', 'salePayment', 'exchangeItems.product', 'requestedBy'])
            ->pending()
            ->orderBy('created_at')
            ->get()
            ->map(function ($vr) {
                // Both item voids and exchanges target a single line item, so the
                // outgoing item's details are shown for either.
                $isItemLevel  = $vr->sale_item_id !== null;
                $isExchange   = $vr->isItemExchange();
                $isPastSale   = $vr->isPastSaleVoid();
                $newItemPrice = $isExchange
                    ? round($vr->exchangeItems->sum(fn ($line) => (float) $line->unit_price * (float) $line->quantity), 2)
                    : null;

                return [
                    'id'            => $vr->id,
                    'sale_id'       => $vr->sale_id,
                    'sale_total'    => $vr->sale->total,
                    'customer_name' => $vr->sale->customer?->name ?? 'Walk-in Customer',
                    'void_reason'   => $vr->void_reason,
                    'requested_by'  => $vr->requestedBy?->name ?? 'Unknown',
                    'created_at'    => $vr->created_at->toDateTimeString(),
                    'is_item_void'  => $vr->isItemVoid(),
                    'is_exchange'   => $isExchange,
                    'is_payment_void'     => $vr->isPaymentVoid(),
                    'payment_amount'      => $vr->isPaymentVoid() ? (float) $vr->salePayment?->amount : null,
                    'payment_withholding' => $vr->isPaymentVoid() ? (float) $vr->salePayment?->withholding_amount : null,
                    'payment_method'      => $vr->isPaymentVoid() ? $vr->salePayment?->payment_method : null,
                    'payment_reference'   => $vr->isPaymentVoid() ? $vr->salePayment?->reference_number : null,
                    'payment_date'        => $vr->isPaymentVoid() ? $vr->salePayment?->created_at?->toDateTimeString() : null,
                    'item_name'     => $isItemLevel
                        ? ($vr->saleItem?->is_manual ? $vr->saleItem?->product_description : $vr->saleItem?->product?->name)
                        : null,
                    'item_quantity' => $isItemLevel ? $vr->saleItem?->quantity : null,
                    'item_price'    => $isItemLevel ? $vr->saleItem?->price : null,

                    'replacements'      => $isExchange ? $vr->exchangeItems->map(fn ($line) => [
                        'product_name' => $line->product?->name,
                        'quantity'     => (float) $line->quantity,
                        'unit'         => $line->unit,
                        'unit_price'   => (float) $line->unit_price,
                        'line_total'   => round((float) $line->quantity * (float) $line->unit_price, 2),
                    ])->values() : null,
                    'replacement_price' => $newItemPrice,
                    'price_difference'  => $isExchange
                        ? round($newItemPrice - (float) $vr->saleItem?->price, 2)
                        : null,

                    // What approving this would hand back to the customer, and how much
                    // they still owe on their other invoices — together these tell the
                    // approver whether the refund can be deducted from that balance.
                    'is_past_sale'          => $isPastSale,
                    'sale_date'             => $vr->sale->date ? \Illuminate\Support\Carbon::parse($vr->sale->date)->toDateString() : null,
                    'refund_amount'         => match (true) {
                        $isItemLevel => $this->expectedRefund($vr, $newItemPrice ?? 0.0),
                        $isPastSale  => $vr->sale->collectedAmount(),
                        default      => 0.0,
                    },
                    'customer_open_balance' => ($isItemLevel || $isPastSale) && $vr->sale->customer_id
                        ? $this->otherOpenBalance($vr->sale)
                        : 0.0,
                ];
            });

        return response()->json(['success' => true, 'requests' => $requests]);
    }

    public function pendingCount(): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json(['count' => 0]);
        }

        return response()->json(['count' => VoidRequest::pending()->count()]);
    }

    public function status(VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        // Cashier can only check their own requests
        if ($voidRequest->requested_by_id !== auth()->id()
            && ! auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        return response()->json([
            'success'          => true,
            'status'           => $voidRequest->status,
            'rejection_reason' => $voidRequest->rejection_reason,
            'credited_amount'  => (float) $voidRequest->credited_amount,
        ]);
    }

    /**
     * How much of what the sale already collected would be handed back if this
     * item void/exchange were approved now — mirrors the math in
     * approveItemVoid()/approveItemExchange().
     */
    private function expectedRefund(VoidRequest $vr, float $newItemPrice): float
    {
        $newTotal = max(0, round((float) $vr->sale->total - (float) $vr->saleItem?->price + $newItemPrice, 2));

        return max(0, round((float) $vr->sale->amount_paid - $newTotal, 2));
    }

    /**
     * What the sale's customer still owes across all their other open invoices.
     */
    private function otherOpenBalance(Sale $sale): float
    {
        return round((float) Sale::where('customer_id', $sale->customer_id)
            ->where('id', '!=', $sale->id)
            ->where('is_voided', false)
            ->where('payment_status', '!=', 'paid')
            ->selectRaw('COALESCE(SUM(total - amount_paid), 0) as open_balance')
            ->value('open_balance'), 2);
    }

    public function approve(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'refund_mode' => 'nullable|string|in:cash,credit',
        ]);

        try {
            DB::beginTransaction();

            // Lock the row so concurrent approval requests queue up instead of racing
            $voidRequest = VoidRequest::where('id', $voidRequest->id)
                ->lockForUpdate()
                ->first();

            if ($voidRequest->status !== 'pending') {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Request is no longer pending.'], 422);
            }

            if ($voidRequest->isItemExchange()) {
                return $this->approveItemExchange($request, $voidRequest);
            }

            if ($voidRequest->isItemVoid()) {
                return $this->approveItemVoid($request, $voidRequest);
            }

            if ($voidRequest->isPaymentVoid()) {
                return $this->approvePaymentVoid($request, $voidRequest);
            }

            if ($voidRequest->isPastSaleVoid()) {
                return $this->approvePastSaleVoid($request, $voidRequest);
            }

            $sale = $voidRequest->sale;

            if ($sale->is_voided) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Sale is already voided.'], 422);
            }

            $paymentsReversed = $sale->voidAndReverse($voidRequest->void_reason, 'Sale voided via POS (manager approved)');

            $voidRequest->update([
                'status'       => 'approved',
                'reviewed_by_id' => auth()->id(),
                'reviewed_at'  => now(),
            ]);

            DB::commit();

            AuditLog::create([
                'user_id'         => auth()->id(),
                'user_name'       => auth()->user()?->name,
                'action'          => 'approved_void_request',
                'auditable_type'  => VoidRequest::class,
                'auditable_id'    => $voidRequest->id,
                'auditable_label' => "Void Request #{$voidRequest->id} for Sale #{$sale->id}",
                'new_values'      => [
                    'void_reason'      => $voidRequest->void_reason,
                    'total'            => $sale->total,
                    'payments_reversed' => $paymentsReversed,
                ],
                'ip_address'      => $request->ip(),
                'user_agent'      => $request->userAgent(),
            ]);

            return response()->json(['success' => true, 'message' => 'Void approved successfully.']);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Approve voiding a whole sale from an earlier, already-closed register
     * session. Its stock goes back as with any void, but the sessions that took
     * its money are left alone: they were reconciled and reported at close, and
     * rewriting them would desync them from their own closure reports. Instead
     * the money it collected is handed back now — refunded out of the requesting
     * cashier's open session, or (refund_mode=credit) deducted from the
     * customer's other unpaid invoices — same as an item void.
     *
     * Runs inside the same DB transaction / lock that approve() already opened.
     */
    private function approvePastSaleVoid(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        $sale = Sale::where('id', $voidRequest->sale_id)->lockForUpdate()->first();

        if (! $sale || $sale->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Sale is already voided.'], 422);
        }

        $oldAmountPaid = round((float) $sale->amount_paid, 2);
        $refundAmount  = $sale->collectedAmount();

        // The refund is posted to the session that asked for the void. If that
        // shift has closed while the request sat waiting, posting to it now would
        // rewrite a reconciled session — exactly what this path exists to avoid.
        if ($refundAmount > 0.01) {
            $actingSession = CashRegisterSession::find($voidRequest->cash_register_session_id);

            if (! $actingSession || $actingSession->status !== \App\Enums\CashRegisterStatus::Open) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "The requesting cashier's register session has closed. Reject this request and have them request the void again from their current session.",
                ], 422);
            }
        }

        $sale->restoreStock("Past sale voided via POS (manager approved) — Sale #{$sale->id}");

        [$refundMode, $creditedAmount] = $this->handBack($request, $sale, $refundAmount, $oldAmountPaid, $voidRequest);

        $sale->markVoided($voidRequest->void_reason);

        $voidRequest->update([
            'status'          => 'approved',
            'reviewed_by_id'  => auth()->id(),
            'reviewed_at'     => now(),
            'refund_mode'     => $refundMode,
            'credited_amount' => $creditedAmount,
        ]);

        DB::commit();

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'approved_past_sale_void',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Void Request #{$voidRequest->id} for past Sale #{$sale->id}",
            'old_values'      => [
                'amount_paid'              => $oldAmountPaid,
                'cash_register_session_id' => $sale->cash_register_session_id,
            ],
            'new_values'      => [
                'void_reason'              => $voidRequest->void_reason,
                'total'                    => $sale->total,
                'refund_amount'            => $refundAmount,
                'credited_amount'          => $creditedAmount,
                'refunded_from_session_id' => $voidRequest->cash_register_session_id,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        $message = 'Void approved.';
        if ($creditedAmount > 0.01) {
            $message .= $this->creditNote($refundAmount, $creditedAmount);
        } elseif ($refundAmount > 0.01) {
            $message .= ' Refund ₱' . number_format($refundAmount, 2) . ' to the customer.';
        }

        return response()->json(['success' => true, 'message' => $message]);
    }

    /**
     * Approve a request to undo one Settle Invoice payment: the money and any
     * withheld tax come back off the sale's amount paid (so the balance is owed
     * again), the register session that took the payment gives it back, and the
     * payment row is marked voided rather than deleted.
     *
     * The session reversed is the one the payment was posted to, which is always
     * the requesting cashier's session (requestPaymentVoid() allows nothing else).
     *
     * Runs inside the same DB transaction / lock that approve() already opened.
     */
    private function approvePaymentVoid(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        $payment = SalePayment::withVoided()
            ->where('id', $voidRequest->sale_payment_id)
            ->lockForUpdate()
            ->first();

        if (! $payment || $payment->isVoided()) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'This payment has already been voided.'], 422);
        }

        $sale = Sale::where('id', $payment->sale_id)->lockForUpdate()->first();

        if ($sale->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Sale is already voided.'], 422);
        }

        $amount      = round((float) $payment->amount, 2);
        $withholding = round((float) $payment->withholding_amount, 2);
        $applied     = round($amount + $withholding, 2);
        $oldPaid     = round((float) $sale->amount_paid, 2);

        // An item void/exchange may already have handed part of this money back.
        // Taking the full payment off again would refund it twice.
        if ($applied > $oldPaid + 0.001) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Part of this payment was already refunded by an item void or exchange, so it cannot be voided as a whole.',
            ], 422);
        }

        $newPaid   = round($oldPaid - $applied, 2);
        $newStatus = $newPaid >= (float) $sale->total - 0.001 ? 'paid' : ($newPaid > 0.001 ? 'partial' : 'unpaid');

        $sale->update([
            'amount_paid'    => $newPaid,
            'payment_status' => $newStatus,
        ]);

        // Settle Invoice only posts real money (never withheld tax) to the
        // register, and counts it as a transaction, so undo exactly that.
        if ($amount > 0 && $payment->cash_register_session_id) {
            CashRegisterSession::find($payment->cash_register_session_id)
                ?->reverseSale($amount, $payment->payment_method === 'cash');
        }

        $payment->update([
            'voided_at'    => now(),
            'voided_by_id' => auth()->id(),
            'void_reason'  => $voidRequest->void_reason,
        ]);

        $voidRequest->update([
            'status'         => 'approved',
            'reviewed_by_id' => auth()->id(),
            'reviewed_at'    => now(),
        ]);

        DB::commit();

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'approved_payment_void',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Void Request #{$voidRequest->id} for Sale #{$sale->id}",
            'old_values'      => [
                'amount_paid'    => $oldPaid,
            ],
            'new_values'      => [
                'void_reason'              => $voidRequest->void_reason,
                'sale_payment_id'          => $payment->id,
                'amount'                   => $amount,
                'withholding_amount'       => $withholding,
                'payment_method'           => $payment->payment_method,
                'cash_register_session_id' => $payment->cash_register_session_id,
                'amount_paid'              => $newPaid,
                'payment_status'           => $newStatus,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'message' => 'Payment void approved.']);
    }

    /**
     * Approve a request to void a single line item out of an otherwise-still-valid
     * sale: restores that item's stock, shrinks the sale's total by the item's
     * price, and — if that portion had already been collected — refunds it by
     * reversing the amount from whichever register session(s) originally took it
     * in (oldest money first), without touching the sale's transaction count.
     *
     * Runs inside the same DB transaction / lock that approve() already opened.
     */
    private function approveItemVoid(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        $saleItem = SaleItem::where('id', $voidRequest->sale_item_id)
            ->lockForUpdate()
            ->first();

        if (! $saleItem) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Item no longer exists.'], 422);
        }

        if ($saleItem->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Item has already been voided.'], 422);
        }

        $sale = $saleItem->sale;

        if (! $sale || $sale->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Sale is already voided.'], 422);
        }

        // Restore inventory for this item only
        if (! $saleItem->is_manual && $saleItem->product_id) {
            $product = $saleItem->product;
            $baseQuantity = $saleItem->quantity * ($product?->conversionFactorFor($saleItem->unit) ?? 1);

            $inventory = Inventory::where('product_id', $saleItem->product_id)->first();
            if ($inventory) {
                $inventory->increment('quantity', $baseQuantity);
            }

            InventoryMovement::create([
                'product_id'     => $saleItem->product_id,
                'type'           => 'in',
                'quantity'       => $baseQuantity,
                'reason'         => 'Item Void',
                'reference_id'   => $sale->id,
                'reference_type' => Sale::class,
                'notes'          => "Item voided via POS (manager approved) — Sale #{$sale->id}",
            ]);
        }

        $itemAmount   = (float) $saleItem->price;
        $oldTotal     = (float) $sale->total;
        $newTotal     = max(0, round($oldTotal - $itemAmount, 2));

        $oldAmountPaid = (float) $sale->amount_paid;
        $newAmountPaid = min($oldAmountPaid, $newTotal);
        $refundAmount  = round($oldAmountPaid - $newAmountPaid, 2);

        $newPaymentStatus = match (true) {
            $newAmountPaid >= $newTotal - 0.01 => 'paid',
            $newAmountPaid > 0 => 'partial',
            default => 'unpaid',
        };

        [$refundMode, $creditedAmount] = $this->handBack($request, $sale, $refundAmount, $oldAmountPaid, $voidRequest);

        $saleItem->update([
            'is_voided'   => true,
            'voided_at'   => now(),
            'void_reason' => $voidRequest->void_reason,
        ]);

        $sale->update([
            'total'          => $newTotal,
            'amount_paid'    => $newAmountPaid,
            'payment_status' => $newPaymentStatus,
        ]);

        $voidRequest->update([
            'status'          => 'approved',
            'reviewed_by_id'  => auth()->id(),
            'reviewed_at'     => now(),
            'refund_mode'     => $refundMode,
            'credited_amount' => $creditedAmount,
        ]);

        DB::commit();

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'approved_item_void_request',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Item Void Request #{$voidRequest->id} for Sale #{$sale->id} (item #{$saleItem->id})",
            'new_values'      => [
                'void_reason'    => $voidRequest->void_reason,
                'item_amount'    => $itemAmount,
                'old_total'      => $oldTotal,
                'new_total'      => $newTotal,
                'refund_amount'  => max(0, $refundAmount),
                'credited_amount' => $creditedAmount,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Item void approved successfully.' . $this->creditNote($refundAmount, $creditedAmount),
        ]);
    }

    /**
     * Approve a request to swap one line item of a completed sale for a different
     * product: the outgoing item is marked voided and its stock returned, a fresh
     * line item is written for the replacement (whose stock is taken), and the
     * sale's total is re-struck around the price difference — collecting the extra
     * from the customer or refunding them, depending on which way it went.
     *
     * Runs inside the same DB transaction / lock that approve() already opened.
     */
    private function approveItemExchange(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        $saleItem = SaleItem::where('id', $voidRequest->sale_item_id)
            ->lockForUpdate()
            ->first();

        if (! $saleItem) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Item no longer exists.'], 422);
        }

        if ($saleItem->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Item has already been voided.'], 422);
        }

        $sale = $saleItem->sale;

        if (! $sale || $sale->is_voided) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Sale is already voided.'], 422);
        }

        $exchangeItems = $voidRequest->exchangeItems()->with('product')->get();

        if ($exchangeItems->isEmpty()) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'This request has no replacement items.'], 422);
        }

        foreach ($exchangeItems as $line) {
            if (! $line->product) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'A replacement product no longer exists.'], 422);
            }
        }

        $itemAmount = (float) $saleItem->price;

        // Return the outgoing item's stock first — the replacement may well be the
        // same product in a different unit or quantity, in which case the stock
        // check below has to see the returned units.
        if (! $saleItem->is_manual && $saleItem->product_id) {
            $oldProduct  = $saleItem->product;
            $oldBaseQty  = $saleItem->quantity * ($oldProduct?->conversionFactorFor($saleItem->unit) ?? 1);
            $oldInventory = Inventory::where('product_id', $saleItem->product_id)->first();

            if ($oldInventory) {
                $oldInventory->increment('quantity', $oldBaseQty);
            }

            InventoryMovement::create([
                'product_id'     => $saleItem->product_id,
                'type'           => 'in',
                'quantity'       => $oldBaseQty,
                'reason'         => 'Item Exchange',
                'reference_id'   => $sale->id,
                'reference_type' => Sale::class,
                'notes'          => "Item exchanged out via POS (manager approved) — Sale #{$sale->id}",
            ]);
        }

        // Aggregate demand by product first — two lines can name the same product
        // (e.g. different units) and must be checked against their combined total,
        // not each in isolation, before anything is written.
        $baseQtyByProduct = [];
        foreach ($exchangeItems as $line) {
            $baseQtyByProduct[$line->product_id] = ($baseQtyByProduct[$line->product_id] ?? 0)
                + (float) $line->quantity * $line->product->conversionFactorFor($line->unit);
        }

        foreach ($baseQtyByProduct as $productId => $baseQty) {
            $product = $exchangeItems->firstWhere('product_id', $productId)->product;
            $inventory = Inventory::where('product_id', $productId)->first();

            if ($inventory && (float) $inventory->quantity < $baseQty) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "Not enough stock for replacement product: {$product->name}",
                ], 422);
            }
        }

        $saleItem->update([
            'is_voided'   => true,
            'voided_at'   => now(),
            'void_reason' => 'Exchanged: ' . $voidRequest->void_reason,
        ]);

        $newItemPrice = 0.0;
        $newSaleItems = collect();

        foreach ($exchangeItems as $line) {
            $lineTotal = round((float) $line->unit_price * (float) $line->quantity, 2);
            $newItemPrice += $lineTotal;

            // Creating the SaleItem both takes the replacement's stock (SaleItem::booted)
            // and logs its own outgoing movement (SaleItemObserver), so nothing is done
            // by hand for the incoming side beyond relabelling that movement below.
            $newSaleItems->push(SaleItem::create([
                'sale_id'          => $sale->id,
                'product_id'       => $line->product_id,
                'is_manual'        => false,
                'unit'             => $line->unit,
                'unit_price'       => $line->unit_price,
                'discount_amount'  => 0,
                'discount_is_flat' => false,
                'quantity'         => $line->quantity,
                'price'            => $lineTotal,
            ]));

            // Relabel the observer's row so the stock ledger reads as an exchange
            // rather than an ordinary sale — writing our own would double-log the
            // same movement. Done immediately after each SaleItem, one line at a
            // time, so two lines sharing a product each grab their own most-recent
            // row instead of racing each other.
            $outgoingMovement = InventoryMovement::where('reference_type', Sale::class)
                ->where('reference_id', $sale->id)
                ->where('product_id', $line->product_id)
                ->where('type', 'out')
                ->orderByDesc('id')
                ->first();

            if ($outgoingMovement) {
                $outgoingMovement->update([
                    'reason' => 'Item Exchange',
                    'notes'  => "Item exchanged in via POS (manager approved) — Sale #{$sale->id}",
                ]);
            }
        }

        $newItemPrice = round($newItemPrice, 2);

        $oldTotal      = (float) $sale->total;
        $newTotal      = max(0, round($oldTotal - $itemAmount + $newItemPrice, 2));
        $oldAmountPaid = (float) $sale->amount_paid;
        $wasFullyPaid  = $oldAmountPaid >= $oldTotal - 0.01;

        $collectedNow   = 0.0;
        $refundAmount   = 0.0;
        $refundMode     = null;
        $creditedAmount = 0.0;

        if ($newTotal > $oldAmountPaid) {
            if ($wasFullyPaid) {
                // The sale was already settled, so the customer pays the difference
                // over the counter now. That money is posted to whichever session is
                // open right now for the cashier processing the exchange — which may
                // not be the same session (or even the same day) that took the sale's
                // original payment — no SalePayment row, for the same reason
                // completeSale() skips one on a paid sale: it would double-count
                // against the sale itself in the reports.
                $collectedNow = round($newTotal - $oldAmountPaid, 2);
                $session = CashRegisterSession::find($voidRequest->cash_register_session_id);

                if ($session) {
                    $session->addAmount($collectedNow, $sale->payment_method === 'cash');
                }

                $newAmountPaid = $newTotal;
            } else {
                // Sale still has an open balance — the extra just increases what's owed.
                $newAmountPaid = $oldAmountPaid;
            }
        } else {
            // Replacement is cheaper: hand back whatever is now overpaid, reversing it
            // out of the session(s) that took it in.
            $newAmountPaid = min($oldAmountPaid, $newTotal);
            $refundAmount  = round($oldAmountPaid - $newAmountPaid, 2);

            [$refundMode, $creditedAmount] = $this->handBack($request, $sale, $refundAmount, $oldAmountPaid, $voidRequest);
        }

        $newPaymentStatus = match (true) {
            $newAmountPaid >= $newTotal - 0.01 => 'paid',
            $newAmountPaid > 0 => 'partial',
            default => 'unpaid',
        };

        $sale->update([
            'total'          => $newTotal,
            'amount_paid'    => $newAmountPaid,
            'payment_status' => $newPaymentStatus,
        ]);

        $voidRequest->update([
            'status'          => 'approved',
            'reviewed_by_id'  => auth()->id(),
            'reviewed_at'     => now(),
            'refund_mode'     => $refundMode,
            'credited_amount' => $creditedAmount,
        ]);

        DB::commit();

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'approved_item_exchange_request',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Item Exchange Request #{$voidRequest->id} for Sale #{$sale->id} (item #{$saleItem->id} → #" . $newSaleItems->pluck('id')->implode(', #') . ')',
            'new_values'      => [
                'reason'            => $voidRequest->void_reason,
                'old_item_amount'   => $itemAmount,
                'new_item_amount'   => $newItemPrice,
                'replacements'      => $exchangeItems->map(fn ($line) => [
                    'product'    => $line->product->name,
                    'quantity'   => (float) $line->quantity,
                    'unit'       => $line->unit,
                    'unit_price' => (float) $line->unit_price,
                ])->all(),
                'old_total'         => $oldTotal,
                'new_total'         => $newTotal,
                'collected_now'     => $collectedNow,
                'refund_amount'     => $refundAmount,
                'credited_amount'   => $creditedAmount,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        $difference = round($newItemPrice - $itemAmount, 2);
        $message = match (true) {
            $difference > 0.01  => 'Exchange approved. Collect ₱' . number_format(abs($difference), 2) . ' from the customer.',
            $creditedAmount > 0.01 => 'Exchange approved.' . $this->creditNote($refundAmount, $creditedAmount),
            $difference < -0.01 => 'Exchange approved. Refund ₱' . number_format(abs($difference), 2) . ' to the customer.',
            default             => 'Exchange approved. No price difference.',
        };

        return response()->json([
            'success'    => true,
            'message'    => $message,
            'difference' => $difference,
        ]);
    }

    /**
     * Hand back money a sale has now overcollected. By default it's refunded in
     * cash out of the acting register session; with refund_mode=credit (and a
     * named customer), it's instead applied as a payment against that customer's
     * other open invoices, and only whatever that can't absorb goes back as cash.
     *
     * Returns [refund_mode, credited_amount] to be stamped on the request.
     */
    private function handBack(Request $request, Sale $sale, float $refundAmount, float $oldAmountPaid, VoidRequest $voidRequest): array
    {
        if ($refundAmount <= 0.01) {
            return [null, 0.0];
        }

        $credited = 0.0;

        if ($request->input('refund_mode') === 'credit' && $sale->customer_id) {
            $credited = $this->applyCreditToOpenInvoices($request, $sale, $refundAmount);
        }

        $cashRefund = round($refundAmount - $credited, 2);
        $this->refundOldestFirst($sale, $cashRefund, $oldAmountPaid, $voidRequest->cash_register_session_id);

        return [$credited > 0.01 ? 'credit' : 'cash', $credited];
    }

    /**
     * Apply up to $amount as payments on the customer's other unpaid invoices,
     * oldest due first. No money changes hands, so the payments carry no register
     * session — keeping them out of every drawer's reconciliation and the daily
     * reports — while still showing as credits on the customer's statement.
     *
     * Returns how much was actually applied.
     */
    private function applyCreditToOpenInvoices(Request $request, Sale $sourceSale, float $amount): float
    {
        $sourceInvoice = 'INV-' . str_pad((string) $sourceSale->id, 6, '0', STR_PAD_LEFT);

        $openSales = Sale::where('customer_id', $sourceSale->customer_id)
            ->where('id', '!=', $sourceSale->id)
            ->where('is_voided', false)
            ->where('payment_status', '!=', 'paid')
            ->orderBy('due_date')
            ->orderBy('date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $amount;

        foreach ($openSales as $target) {
            if ($remaining <= 0.01) {
                break;
            }

            $take = round(min($remaining, $target->balance), 2);
            if ($take <= 0.01) {
                continue;
            }

            $newAmountPaid = round((float) $target->amount_paid + $take, 2);
            $balanceAfter  = round((float) $target->total - $newAmountPaid, 2);
            $isPaid        = $balanceAfter <= 0.01;

            $target->update([
                'amount_paid'    => $newAmountPaid,
                'payment_status' => $isPaid ? 'paid' : 'partial',
                'paid_date'      => $isPaid ? now()->toDateString() : $target->paid_date,
            ]);

            SalePayment::create([
                'sale_id'                  => $target->id,
                'amount'                   => $take,
                'payment_method'           => 'return_credit',
                'reference_number'         => $sourceInvoice,
                'cash_register_session_id' => null,
                'recorded_by_id'           => auth()->id(),
                'balance_after'            => $balanceAfter,
            ]);

            AuditLog::create([
                'user_id'         => auth()->id(),
                'user_name'       => auth()->user()?->name,
                'action'          => 'applied_return_credit',
                'auditable_type'  => Sale::class,
                'auditable_id'    => $target->id,
                'auditable_label' => "Sale #{$target->id}",
                'new_values'      => [
                    'amount_credited' => $take,
                    'from_sale_id'    => $sourceSale->id,
                    'new_balance'     => $balanceAfter,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $remaining = round($remaining - $take, 2);
        }

        return round($amount - $remaining, 2);
    }

    private function creditNote(float $refundAmount, float $creditedAmount): string
    {
        if ($creditedAmount <= 0.01) {
            return '';
        }

        $note = ' ₱' . number_format($creditedAmount, 2) . " was deducted from the customer's unpaid balance.";
        $cash = round($refundAmount - $creditedAmount, 2);

        if ($cash > 0.01) {
            $note .= ' Refund the remaining ₱' . number_format($cash, 2) . ' in cash.';
        }

        return $note;
    }

    /**
     * Pay back part of what a sale already collected, reversing the oldest money
     * first: the initial collection at sale creation (when it wasn't logged as a
     * SalePayment row), then each later settlement in order.
     *
     * Every reversal posts against $actingSessionId — the register session that is
     * open right now and doing the refund — rather than whichever session
     * originally took each payment in. A void/exchange can be requested against a
     * sale from a previous, already-closed shift, and that shift's totals were
     * already reconciled and reported on at close; rewriting them after the fact
     * would silently desync a closed session from its own closure report. The
     * money is physically leaving today's drawer, so today's session is what
     * should reflect it.
     */
    private function refundOldestFirst(Sale $sale, float $refundAmount, float $oldAmountPaid, ?int $actingSessionId): void
    {
        $actingSession = $actingSessionId ? CashRegisterSession::find($actingSessionId) : null;

        if (! $actingSession) {
            return;
        }

        $loggedPayments  = SalePayment::where('sale_id', $sale->id)->orderBy('created_at')->get();
        $unloggedInitial = round($oldAmountPaid - (float) $loggedPayments->sum('amount') - (float) $loggedPayments->sum('withholding_amount'), 2);
        $remaining       = $refundAmount;

        if ($remaining > 0.01 && $unloggedInitial > 0.01) {
            $take = min($remaining, $unloggedInitial);
            $actingSession->reverseAmount($take, $sale->payment_method === 'cash');
            $remaining = round($remaining - $take, 2);
        }

        foreach ($loggedPayments as $payment) {
            if ($remaining <= 0.01) {
                break;
            }
            $take = min($remaining, (float) $payment->amount);
            $actingSession->reverseAmount($take, $payment->payment_method === 'cash');
            $remaining = round($remaining - $take, 2);
        }
    }

    public function reject(Request $request, VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:255',
        ]);

        if ($voidRequest->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Request is no longer pending.'], 422);
        }

        $voidRequest->update([
            'status'           => 'rejected',
            'reviewed_by_id'   => auth()->id(),
            'reviewed_at'      => now(),
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'rejected_void_request',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Void Request #{$voidRequest->id} for Sale #{$voidRequest->sale_id}",
            'new_values'      => ['rejection_reason' => $validated['rejection_reason']],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'message' => 'Void request rejected.']);
    }

    public function cancel(VoidRequest $voidRequest): \Illuminate\Http\JsonResponse
    {
        if ($voidRequest->requested_by_id !== auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        if ($voidRequest->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Request is no longer pending.'], 422);
        }

        $voidRequest->update(['status' => 'rejected', 'rejection_reason' => 'Cancelled by cashier']);

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'cancelled_void_request',
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Void Request #{$voidRequest->id} for Sale #{$voidRequest->sale_id}",
            'new_values'      => [
                'type'         => $voidRequest->type ?? 'void',
                'sale_item_id' => $voidRequest->sale_item_id,
                'sale_payment_id' => $voidRequest->sale_payment_id,
                'void_reason'  => $voidRequest->void_reason,
            ],
            'ip_address'      => request()->ip(),
            'user_agent'      => request()->userAgent(),
        ]);

        return response()->json(['success' => true, 'message' => 'Void request cancelled.']);
    }
}
