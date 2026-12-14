<?php

namespace App\Http\Controllers;

use App\Enums\CashRegisterStatus;
use App\Enums\ExpenseReportGroup;
use App\Enums\QuotationStatus;
use App\Models\AuditLog;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Models\VoidRequest;
use App\Notifications\VoidRequestNotification;
use App\Support\DailyReportPaginator;
use Spatie\Permission\Models\Role;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class POSController extends Controller
{
    /**
     * By default a discount is per piece (discount * quantity); checking "flat total"
     * treats the entered amount as the whole line's discount instead.
     */
    private function effectiveDiscount(float $discountAmount, bool $isFlat, float $quantity): float
    {
        return $isFlat ? $discountAmount : $discountAmount * $quantity;
    }

    public function index(Request $request): \Illuminate\Contracts\View\View
    {
        $products = Product::with(['category', 'inventory', 'unitPrices'])
            ->get()
            ->map(function ($product) {
                $units = collect([
                    ['unit' => $product->unit->value, 'label' => $product->unit->label(), 'price' => $product->price, 'factor' => 1],
                ])->concat($product->unitPrices->map(fn ($unitPrice) => [
                    'unit' => $unitPrice->unit->value,
                    'label' => $unitPrice->unit->label(),
                    'price' => $unitPrice->price,
                    'factor' => $unitPrice->conversion_factor,
                ]));

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'category_id' => $product->category_id,
                    'price' => $product->price,
                    'unit' => $product->unit->value,
                    'units' => $units->values(),
                    'category' => $product->category,
                    'inventory' => $product->inventory,
                ];
            })
            ->sortByDesc(function ($product) {
                return $product['inventory']->quantity ?? 0;
            })
            ->values();

        $customers = Customer::orderBy('name')->get();
        $categories = Category::all();

        // Check for open cash register session
        $registerSession = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        // Load quotation items if converting a quotation
        $quotationCart = [];
        $quotationId = null;
        $quotationCustomerId = null;
        $quotationDownPayment = 0;

        if ($request->has('quotation_id')) {
            $quotation = Quotation::with(['quotation_items.product', 'customer'])
                ->find($request->query('quotation_id'));

            if ($quotation && $quotation->status === QuotationStatus::Approved->value) {
                $quotationId = $quotation->id;
                $quotationCustomerId = $quotation->customer_id;
                $quotationDownPayment = (float) $quotation->down_payment;

                foreach ($quotation->quotation_items as $item) {
                    $cartItem = [
                        'id' => $item->is_manual ? null : $item->product_id,
                        'is_manual' => (bool) $item->is_manual,
                        'name' => $item->is_manual ? $item->product_description : ($item->product?->name ?? $item->product_description),
                        'price' => (float) max(0, $item->unit_price * $item->quantity - $this->effectiveDiscount((float) $item->discount_amount, (bool) $item->discount_is_flat, (float) $item->quantity)),
                        'unit_price' => (float) $item->unit_price,
                        'discount' => (float) $item->discount_amount,
                        'discountIsFlat' => (bool) $item->discount_is_flat,
                        'unit' => $item->unit,
                        'quantity' => (float) $item->quantity,
                        'maxStock' => $item->is_manual ? 999999 : ($item->product?->inventory?->quantity ?? 0),
                    ];
                    $quotationCart[] = $cartItem;
                }
            }
        }

        $isManager = auth()->user()->hasAnyRole(['admin', 'super_admin']);
        $canSettleInvoices = auth()->user()->hasPermissionTo('RecordPaymentSale');
        $canAddExpense = auth()->user()->hasPermissionTo('Create:Expense');
        $expenseCategories = ExpenseCategory::where('is_active', true)->orderBy('name')->get();

        $registerTotalAdjustments = $registerSession ? $registerSession->totalAdjustments() : 0;
        $registerTotalCashExpenses = $registerSession ? $registerSession->totalCashExpenses() : 0;

        return view('pos.index', compact(
            'products', 'customers', 'categories', 'registerSession', 'registerTotalAdjustments', 'registerTotalCashExpenses',
            'quotationCart', 'quotationId', 'quotationCustomerId', 'quotationDownPayment',
            'isManager', 'canSettleInvoices', 'canAddExpense', 'expenseCategories'
        ));
    }

    public function storeExpense(Request $request): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->hasPermissionTo('Create:Expense')) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to record expenses.'], 403);
        }

        $validated = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string|in:cash,bank_transfer,check,credit_card,gcash,maya',
            'payee' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        // Recorded straight from the POS as 'pending' — it still counts toward
        // today's session reconciliation on the Daily/Period Transaction Report
        // (only 'rejected' expenses are excluded there), but a manager can still
        // review/approve or reject it later from the admin dashboard.
        $expense = Expense::create([
            'expense_category_id' => $validated['expense_category_id'],
            'user_id' => auth()->id(),
            'reference_number' => Expense::generateReferenceNumber(),
            'expense_date' => now()->toDateString(),
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'payee' => $validated['payee'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => 'pending',
        ]);

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'created_expense',
            'auditable_type'  => Expense::class,
            'auditable_id'    => $expense->id,
            'auditable_label' => "Expense {$expense->reference_number}",
            'new_values'      => [
                'category_id' => $expense->expense_category_id,
                'amount'      => $expense->amount,
                'payee'       => $expense->payee,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        $session = CashRegisterSession::open()->forUser(auth()->id())->first();

        return response()->json([
            'success' => true,
            'message' => 'Expense recorded successfully',
            'expense' => $expense,
            'total_cash_expenses' => $session ? $session->totalCashExpenses() : 0,
        ]);
    }

    public function openRegister(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'opening_amount' => 'required|numeric|min:0',
        ]);

        // Check if user already has an open session
        $existing = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => 'You already have an open register session.',
            ], 422);
        }

        $session = CashRegisterSession::create([
            'user_id' => auth()->id(),
            'opening_amount' => $validated['opening_amount'],
            'opened_at' => now(),
            'status' => CashRegisterStatus::Open,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name,
            'action' => 'opened_register',
            'auditable_type' => CashRegisterSession::class,
            'auditable_id' => $session->id,
            'auditable_label' => "Register Session #{$session->id}",
            'new_values' => [
                'opening_amount' => $validated['opening_amount'],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Register opened successfully',
            'session' => $session,
        ]);
    }

    public function addCashToRegister(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'nullable|string|max:255',
        ]);

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'No open register session found.',
            ], 422);
        }

        $adjustment = $session->addCash($validated['amount'], $validated['reason'] ?? null, auth()->id());

        AuditLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name,
            'action' => 'added_cash_to_register',
            'auditable_type' => CashRegisterSession::class,
            'auditable_id' => $session->id,
            'auditable_label' => "Register Session #{$session->id}",
            'new_values' => [
                'amount' => $adjustment->amount,
                'reason' => $adjustment->reason,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cash added to register',
            'adjustment' => $adjustment,
            'total_adjustments' => $session->totalAdjustments(),
        ]);
    }

    public function closeRegister(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'closing_amount' => 'required|numeric|min:0',
            'cash_breakdown' => 'nullable|array',
            'cash_breakdown.*' => 'nullable|integer|min:0|max:100000',
            'notes' => 'nullable|string|max:1000',
            'confirm_empty_drawer' => 'sometimes|boolean',
            'manager_email' => 'nullable|string|max:255',
            'manager_password' => 'nullable|string|max:255',
        ]);

        // When the cashier counted by denomination, the closing amount is the
        // total of that count, worked out here rather than trusted from the client.
        $cashBreakdown = CashRegisterSession::normalizeCashBreakdown($validated['cash_breakdown'] ?? null);

        if ($cashBreakdown !== null) {
            $validated['closing_amount'] = CashRegisterSession::cashBreakdownTotal($cashBreakdown);
        }

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'No open register session found.',
            ], 422);
        }

        // Closing at ₱0 when cash is expected almost always means the drawer wasn't
        // counted, and it records the whole expected amount as a shortage.
        $overrideApprovedBy = null;

        if ((float) $validated['closing_amount'] == 0 && $session->calculateExpected() > 0) {
            if (! ($validated['confirm_empty_drawer'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Closing amount is ₱0.00 but ₱' . number_format($session->calculateExpected(), 2) . ' cash is expected. Count the drawer, or confirm it is really empty.',
                ], 422);
            }

            $approver = $this->resolveCloseOverrideApprover($validated);

            if ($approver instanceof \Illuminate\Http\JsonResponse) {
                return $approver;
            }

            $overrideApprovedBy = $approver->id;
        }

        $session->close($validated['closing_amount'], $validated['notes'] ?? null, $overrideApprovedBy, $cashBreakdown);

        AuditLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name,
            'action' => 'closed_register',
            'auditable_type' => CashRegisterSession::class,
            'auditable_id' => $session->id,
            'auditable_label' => "Register Session #{$session->id}",
            'new_values' => [
                'closing_amount' => $validated['closing_amount'],
                'cash_breakdown' => $cashBreakdown,
                'expected_amount' => $session->expected_amount,
                'discrepancy' => $session->discrepancy,
                'total_sales' => $session->total_sales,
                'total_cash_sales' => $session->total_cash_sales,
                'total_transactions' => $session->total_transactions,
                'override_approved_by' => $overrideApprovedBy,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Register closed successfully',
            'session' => $session->fresh(),
            'report_url' => route('pos.register.sales-report', $session->id),
        ]);
    }

    /**
     * A ₱0 close while cash is expected has to be signed off by a manager on the
     * spot. A manager closing their own register approves it themselves; anyone
     * else needs a manager to enter their login. Returns the approving manager,
     * or the error response to send back.
     */
    private function resolveCloseOverrideApprover(array $validated): User|\Illuminate\Http\JsonResponse
    {
        if (auth()->user()->hasAnyRole(['admin', 'super_admin'])) {
            return auth()->user();
        }

        if (empty($validated['manager_email']) || empty($validated['manager_password'])) {
            return response()->json([
                'success' => false,
                'requires_manager_approval' => true,
                'message' => 'A manager must approve closing the register at ₱0.00.',
            ], 422);
        }

        $throttleKey = 'close-override:' . auth()->id();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json([
                'success' => false,
                'requires_manager_approval' => true,
                'message' => 'Too many failed approval attempts. Try again in ' . RateLimiter::availableIn($throttleKey) . ' seconds.',
            ], 429);
        }

        $manager = User::where('email', $validated['manager_email'])->first();

        if (! $manager
            || ! Hash::check($validated['manager_password'], $manager->password)
            || ! $manager->hasAnyRole(['admin', 'super_admin'])
        ) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'success' => false,
                'requires_manager_approval' => true,
                'message' => 'Invalid manager credentials.',
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        return $manager;
    }

    public function registerSalesReport(CashRegisterSession $session): \Illuminate\Http\Response
    {
        $session->load('user');

        // Payments collected against pre-existing (often much older) invoices via the POS
        // "Settle Invoice" flow aren't new Sale records tied to this session — they're logged
        // separately so the itemized list reconciles with $session->total_sales above.
        $settlements = SalePayment::with('sale.customer')
            ->where('cash_register_session_id', $session->id)
            ->whereHas('sale', fn($q) => $q->where('is_voided', false))
            ->orderBy('created_at')
            ->get();

        // A sale rung up with terms and settled later in this same session already shows
        // under Other Payments — listing it here too would show the same money twice.
        $sales = Sale::with(['customer', 'sale_items'])
            ->withCount(['sale_items' => fn ($q) => $q->active()])
            ->where('cash_register_session_id', $session->id)
            ->where('is_voided', false)
            ->where(fn($q) => $q->where('payment_method', '!=', 'charge')->orWhere('payment_status', 'paid'))
            ->whereNotIn('id', $settlements->pluck('sale_id')->unique())
            ->orderBy('date')
            ->get();

        $nonCashCollected = (float) $session->total_sales - (float) $session->total_cash_sales;

        $pdf = Pdf::loadView('pos.register-sales-report', compact('session', 'sales', 'settlements', 'nonCashCollected'))
            ->setPaper('a4', 'portrait');

        $filename = 'register-report-' . ($session->closed_at?->format('Y-m-d') ?? now()->format('Y-m-d')) . '-session-' . $session->id . '.pdf';

        return $pdf->download($filename);
    }

    public function dailyTransactionReport(CashRegisterSession $session): \Illuminate\Http\Response
    {
        $session->load('user');

        $sales = Sale::with(['customer', 'sale_items.product'])
            ->withCount(['sale_items' => fn ($q) => $q->active()])
            ->where('cash_register_session_id', $session->id)
            ->where('is_voided', false)
            ->orderByRaw('customer_id IS NULL ASC')
            ->orderBy('created_at')
            ->get();

        // Payments collected today against pre-existing overdue invoices via the POS
        // "Settle Invoice" flow — these are not new Sale records in this session, but the
        // cash still needs to show up in today's reconciliation.
        $settlements = SalePayment::with('sale.customer')
            ->where('cash_register_session_id', $session->id)
            ->whereHas('sale', fn($q) => $q->where('is_voided', false))
            ->orderBy('created_at')
            ->get();

        $sessionDate = $session->opened_at->toDateString();

        $expenses = Expense::with('category')
            ->whereDate('expense_date', $sessionDate)
            ->where('status', '!=', 'rejected')
            ->orderBy('expense_date')
            ->get();

        $totalSales       = (float) $sales->sum('total');
        $totalUnpaidSales = (float) $sales->where('payment_status', 'unpaid')->sum('total');
        $totalSettlements = (float) $settlements->sum('amount');
        $cashSettlements  = (float) $settlements->where('payment_method', 'cash')->sum('amount');
        $nonCashSettlements = $totalSettlements - $cashSettlements;
        $totalPaidSales   = $totalSales - $totalUnpaidSales + $totalSettlements;
        $nonCashPaidSales = (float) $sales->where('payment_status', '!=', 'unpaid')
                                ->whereNotIn('payment_method', ['cash'])->sum('total')
                            + $nonCashSettlements;
        $cashPaidSales    = $totalPaidSales - $nonCashPaidSales;
        $totalExpenses    = (float) $expenses->sum('amount');
        $pettyCash        = (float) $session->opening_amount + $session->totalAdjustments();

        $incomeTotal     = $pettyCash + $totalSales + $totalSettlements;
        $totalDeductions = $totalUnpaidSales + $nonCashPaidSales;
        $theoreticalCash = $incomeTotal - $totalDeductions - $totalExpenses;
        $actualCashOnHand = (float) ($session->closing_amount ?? 0);
        $discrepancy     = $actualCashOnHand - $theoreticalCash;

        $expenseGroups = $this->groupExpensesByReportGroup($expenses);

        // Split the growing lists into page-sized chunks up front — see
        // DailyReportPaginator for why this has to happen before the view
        // ever sees them.
        $namedSales  = $sales->filter(fn ($s) => $s->customer_id !== null)->values();
        $walkinSales = $sales->filter(fn ($s) => $s->customer_id === null)->values();

        $reportPages = DailyReportPaginator::zip(
            DailyReportPaginator::chunkSales($namedSales),
            DailyReportPaginator::chunkSales($walkinSales),
            DailyReportPaginator::chunkExpenseGroups($expenseGroups),
        );

        $pdf = Pdf::loadView('pos.daily-transaction-report', compact(
            'session', 'sales', 'expenses', 'expenseGroups', 'settlements',
            'namedSales', 'walkinSales', 'reportPages',
            'totalSales', 'totalPaidSales', 'totalUnpaidSales', 'totalSettlements',
            'nonCashPaidSales', 'cashPaidSales', 'totalExpenses',
            'pettyCash', 'incomeTotal', 'totalDeductions',
            'theoreticalCash', 'actualCashOnHand', 'discrepancy'
        ))->setPaper('a4', 'landscape');

        $filename = 'daily-report-' . $sessionDate . '.pdf';

        return $pdf->download($filename);
    }

    public function periodTransactionReport(Request $request): \Illuminate\Http\Response
    {
        $dateFrom = $request->query('date_from', today()->toDateString());
        $dateTo   = $request->query('date_to',   today()->toDateString());

        $sessions = CashRegisterSession::with('user')
            ->where('status', 'Closed')
            ->whereDate('opened_at', '>=', $dateFrom)
            ->whereDate('opened_at', '<=', $dateTo)
            ->orderBy('opened_at')
            ->get();

        $sessionIds = $sessions->pluck('id');

        $allSales = Sale::with(['customer', 'sale_items.product'])
            ->whereIn('cash_register_session_id', $sessionIds)
            ->where('is_voided', false)
            ->orderBy('created_at')
            ->get();

        $allExpenses = Expense::with('category')
            ->whereDate('expense_date', '>=', $dateFrom)
            ->whereDate('expense_date', '<=', $dateTo)
            ->where('status', '!=', 'rejected')
            ->orderBy('expense_date')
            ->get();

        // Payments collected against pre-existing overdue invoices via the POS "Settle
        // Invoice" flow — not new Sale records tied to these sessions, but the cash still
        // needs to count toward each session's (and the period's) reconciliation.
        $allSettlements = SalePayment::with('sale.customer')
            ->whereIn('cash_register_session_id', $sessionIds)
            ->whereHas('sale', fn($q) => $q->where('is_voided', false))
            ->orderBy('created_at')
            ->get();

        // Build one report block per session
        $dayReports = [];
        foreach ($sessions as $session) {
            $sales       = $allSales->where('cash_register_session_id', $session->id)->values();
            $settlements = $allSettlements->where('cash_register_session_id', $session->id)->values();
            $sessDate    = $session->opened_at->toDateString();
            $expenses = $allExpenses->filter(
                fn ($e) => optional($e->expense_date)->toDateString() === $sessDate
            )->values();

            $ts   = (float) $sales->sum('total');
            $tus  = (float) $sales->where('payment_status', 'unpaid')->sum('total');
            $tset = (float) $settlements->sum('amount');
            $ncset = (float) $settlements->where('payment_method', '!=', 'cash')->sum('amount');
            $tps  = $ts - $tus + $tset;
            $nc   = (float) $sales->where('payment_status', '!=', 'unpaid')
                            ->whereNotIn('payment_method', ['cash'])->sum('total')
                        + $ncset;
            $te   = (float) $expenses->sum('amount');
            $pc   = (float) $session->opening_amount;
            $it   = $pc + $ts + $tset;
            $td   = $tus + $nc;
            $tca  = $it - $td - $te;
            $aca  = (float) ($session->closing_amount ?? 0);

            $expenseGroupsForDay = $this->groupExpensesByReportGroup($expenses);
            $dNamedSales  = $sales->filter(fn ($s) => $s->customer_id !== null)->values();
            $dWalkinSales = $sales->filter(fn ($s) => $s->customer_id === null)->values();

            $dayReports[] = [
                'session'          => $session,
                'sales'            => $sales,
                'namedSales'       => $dNamedSales,
                'walkinSales'      => $dWalkinSales,
                'settlements'      => $settlements,
                'expenses'         => $expenses,
                'expenseGroups'    => $expenseGroupsForDay,
                // Same row-splitting bug as the Daily Transaction Report (see
                // DailyReportPaginator) — a session with a lot of sales can
                // overflow this day's single-row 4-column layout, so it's
                // pre-chunked into page-sized pieces here too.
                'reportPages'      => DailyReportPaginator::zip(
                    DailyReportPaginator::chunkSales($dNamedSales),
                    DailyReportPaginator::chunkSales($dWalkinSales),
                    DailyReportPaginator::chunkExpenseGroups($expenseGroupsForDay),
                ),
                'totalSales'       => $ts,
                'totalUnpaidSales' => $tus,
                'totalSettlements' => $tset,
                'totalPaidSales'   => $tps,
                'nonCashPaidSales' => $nc,
                'cashPaidSales'    => $tps - $nc,
                'totalExpenses'    => $te,
                'pettyCash'        => $pc,
                'incomeTotal'      => $it,
                'totalDeductions'  => $td,
                'theoreticalCash'  => $tca,
                'actualCashOnHand' => $aca,
                'discrepancy'      => $aca - $tca,
            ];
        }

        // Period totals for summary page
        $totalSales       = (float) $allSales->sum('total');
        $totalUnpaidSales = (float) $allSales->where('payment_status', 'unpaid')->sum('total');
        $totalSettlements = (float) $allSettlements->sum('amount');
        $nonCashSettlements = (float) $allSettlements->where('payment_method', '!=', 'cash')->sum('amount');
        $totalPaidSales   = $totalSales - $totalUnpaidSales + $totalSettlements;
        $nonCashPaidSales = (float) $allSales->where('payment_status', '!=', 'unpaid')
                                ->whereNotIn('payment_method', ['cash'])->sum('total')
                            + $nonCashSettlements;
        $cashPaidSales    = $totalPaidSales - $nonCashPaidSales;
        $totalExpenses    = (float) $allExpenses->sum('amount');
        $pettyCash        = (float) $sessions->sum('opening_amount');
        $incomeTotal      = $pettyCash + $totalSales + $totalSettlements;
        $totalDeductions  = $totalUnpaidSales + $nonCashPaidSales;
        $theoreticalCash  = $incomeTotal - $totalDeductions - $totalExpenses;
        $actualCashOnHand = (float) $sessions->sum('closing_amount');
        $discrepancy      = $actualCashOnHand - $theoreticalCash;

        $periodLabel = \Carbon\Carbon::parse($dateFrom)->format('F d') === \Carbon\Carbon::parse($dateTo)->format('F d')
            ? \Carbon\Carbon::parse($dateFrom)->format('F d, Y')
            : \Carbon\Carbon::parse($dateFrom)->format('F d') . ' – ' . \Carbon\Carbon::parse($dateTo)->format('F d, Y');

        $expenseGroups = $this->groupExpensesByReportGroup($allExpenses);

        // The final summary page has the same overflow risk: a long period
        // means many session rows and many expenses sharing one row.
        $summaryPages = DailyReportPaginator::zipTwo(
            DailyReportPaginator::chunkFlat(collect($dayReports)),
            DailyReportPaginator::chunkExpenseGroups($expenseGroups),
        );

        $pdf = Pdf::loadView('pos.period-transaction-report', compact(
            'sessions', 'dayReports', 'periodLabel', 'dateFrom', 'dateTo',
            'summaryPages',
            'totalSales', 'totalPaidSales', 'totalUnpaidSales', 'totalSettlements',
            'nonCashPaidSales', 'cashPaidSales', 'totalExpenses', 'expenseGroups',
            'pettyCash', 'incomeTotal', 'totalDeductions',
            'theoreticalCash', 'actualCashOnHand', 'discrepancy'
        ))->setPaper('a4', 'landscape');

        $filename = 'period-report-' . $dateFrom . '-to-' . $dateTo . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Group a collection of Expense records by their category's report group
     * (Supplier Payment, Maintenance, Logistics, Utilities, Payroll, Others)
     * for display on the Daily/Period Transaction Reports. Groups with no
     * expenses are still returned (empty) so the report layout stays stable.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Expense>  $expenses
     * @return array<string, array{label: string, items: \Illuminate\Support\Collection, total: float}>
     */
    private function groupExpensesByReportGroup($expenses): array
    {
        $groups = [];

        foreach (ExpenseReportGroup::reportOrder() as $group) {
            $items = $expenses->filter(
                fn ($e) => ($e->category?->report_group ?? ExpenseReportGroup::Other) === $group
            )->values();

            $groups[$group->value] = [
                'label' => $group->label(),
                'items' => $items,
                'total' => (float) $items->sum('amount'),
            ];
        }

        return $groups;
    }

    public function registerStatus(): \Illuminate\Http\JsonResponse
    {
        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (!$session) {
            return response()->json([
                'success' => true,
                'open' => false,
            ]);
        }

        return response()->json([
            'success' => true,
            'open' => true,
            'session' => $session,
        ]);
    }

    public function completeSale(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'cash_register_session_id' => 'nullable|exists:cash_register_sessions,id',
            'quotation_id' => 'nullable|exists:quotations,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|exists:products,id',
            'items.*.is_manual' => 'nullable|boolean',
            'items.*.name' => 'required|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.discountIsFlat' => 'nullable|boolean',
            'items.*.unit' => 'required|string',
            'total' => 'required|numeric|min:0',
            'delivery_fee' => 'nullable|numeric|min:0',
            'surcharge' => 'nullable|numeric|min:0',
            'payment_method' => 'required|string',
            'reference_number' => 'nullable|string|max:100',
            'payment_term_days' => 'nullable|integer|in:5,10,15,30,60',
            'down_payment' => 'nullable|numeric|min:0',
            'down_payment_method' => 'nullable|string|in:cash,bank,gcash,paymaya,card,check',
            'cash_received' => 'nullable|numeric',
            'change' => 'nullable|numeric',
            'sale_token' => 'nullable|string|max:100',
        ]);

        // Reject duplicate submissions of the same checkout (double-click, retried request).
        // The first request claims the token; later ones get the already-created sale back.
        $tokenKey = !empty($validated['sale_token']) ? 'pos-sale:' . auth()->id() . ':' . $validated['sale_token'] : null;
        if ($tokenKey && !Cache::add($tokenKey, 'pending', now()->addMinutes(30))) {
            $existing = Cache::get($tokenKey);
            if (is_numeric($existing)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Sale already completed',
                    'sale_id' => (int) $existing,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'This sale is already being processed. Please wait.',
            ], 409);
        }

        try {
            DB::beginTransaction();

            // Sales with payment terms are owed until collected, but a credit sale can still
            // take a partial down payment up front — the rest remains the invoice balance.
            $hasCreditTerms = !empty($validated['payment_term_days']);
            $downPayment    = $hasCreditTerms ? min((float) ($validated['down_payment'] ?? 0), (float) $validated['total']) : 0;
            $downPaymentMethod = $validated['down_payment_method'] ?? 'cash';

            $paymentStatus = match (true) {
                ! $hasCreditTerms => 'paid',
                $downPayment >= (float) $validated['total'] => 'paid',
                $downPayment > 0 => 'partial',
                default => 'unpaid',
            };
            $amountPaid = $hasCreditTerms ? $downPayment : $validated['total'];

            // Create the sale
            $sale = Sale::create([
                'customer_id' => $validated['customer_id'],
                'cash_register_session_id' => $validated['cash_register_session_id'] ?? null,
                'date' => now(),
                'total' => $validated['total'],
                'delivery_fee' => $validated['delivery_fee'] ?? 0,
                'surcharge' => $validated['surcharge'] ?? 0,
                'payment_method' => $validated['payment_method'],
                'reference_number' => $validated['reference_number'] ?? null,
                'payment_term_days' => $validated['payment_term_days'] ?? null,
                'payment_status' => $paymentStatus,
                'amount_paid' => $amountPaid,
                'paid_date' => (! $hasCreditTerms || $downPayment > 0) ? now()->toDateString() : null,
            ]);

            // Create sale items
            foreach ($validated['items'] as $item) {
                $isManual = $item['is_manual'] ?? false;
                $discountAmount = $item['discount'] ?? 0;
                $discountIsFlat = $item['discountIsFlat'] ?? false;
                $itemPrice = max(0, $item['unit_price'] * $item['quantity'] - $this->effectiveDiscount($discountAmount, $discountIsFlat, $item['quantity']));

                if (!$isManual) {
                    $product = Product::findOrFail($item['id']);
                    $baseQuantity = $item['quantity'] * $product->conversionFactorFor($item['unit']);

                    if ($product->inventory && $product->inventory->quantity < $baseQuantity) {
                        throw new \Exception("Not enough stock for product: {$product->name}");
                    }
                }

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $isManual ? null : $item['id'],
                    'product_description' => $isManual ? $item['name'] : null,
                    'is_manual' => $isManual,
                    'unit' => $item['unit'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => $discountAmount,
                    'discount_is_flat' => $discountIsFlat,
                    'quantity' => $item['quantity'],
                    'price' => $itemPrice,
                ]);
            }

            // Only count cash actually collected today toward register session totals:
            // the full total for an immediate sale, or just the down payment (if any) for
            // a credit sale — the remaining balance isn't collected yet.
            $collectedNow = $hasCreditTerms ? $downPayment : (float) $validated['total'];
            $collectedMethod = $hasCreditTerms ? $downPaymentMethod : $validated['payment_method'];

            if ($collectedNow > 0 && !empty($validated['cash_register_session_id'])) {
                $session = CashRegisterSession::find($validated['cash_register_session_id']);
                if ($session && $session->status === CashRegisterStatus::Open) {
                    $isCash = $collectedMethod === 'cash';
                    $session->addSale($collectedNow, $isCash);

                    // Only log a ledger row when the sale is still partially unpaid — if the
                    // down payment covers the total, the Sale itself is already "paid" and
                    // gets counted via the normal sales list; logging a SalePayment too would
                    // double-count the same cash in the reports.
                    if ($hasCreditTerms && $paymentStatus === 'partial') {
                        SalePayment::create([
                            'sale_id' => $sale->id,
                            'amount' => $downPayment,
                            'payment_method' => $downPaymentMethod,
                            'reference_number' => $validated['reference_number'] ?? null,
                            'cash_register_session_id' => $session->id,
                            'recorded_by_id' => auth()->id(),
                            'balance_after' => (float) $validated['total'] - $downPayment,
                        ]);
                    }
                }
            }

            // Mark quotation as converted if applicable
            if (!empty($validated['quotation_id'])) {
                $quotation = Quotation::find($validated['quotation_id']);
                if ($quotation && $quotation->status === QuotationStatus::Approved->value) {
                    $quotation->update(['status' => QuotationStatus::ConvertedToSale->value]);
                }
            }

            DB::commit();

            if ($tokenKey) {
                Cache::put($tokenKey, $sale->id, now()->addMinutes(30));
            }

            AuditLog::create([
                'user_id'         => auth()->id(),
                'user_name'       => auth()->user()?->name,
                'action'          => 'completed_sale',
                'auditable_type'  => Sale::class,
                'auditable_id'    => $sale->id,
                'auditable_label' => "Sale #{$sale->id}",
                'new_values'      => [
                    'total'          => $validated['total'],
                    'payment_method' => $validated['payment_method'],
                    'items_count'    => count($validated['items']),
                    'customer_id'    => $validated['customer_id'] ?? null,
                    'down_payment'   => $hasCreditTerms ? $downPayment : null,
                ],
                'ip_address'      => $request->ip(),
                'user_agent'      => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sale completed successfully',
                'sale_id' => $sale->id,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            // Nothing was saved, so let the cashier retry this checkout.
            if ($tokenKey && Cache::get($tokenKey) === 'pending') {
                Cache::forget($tokenKey);
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function storeCustomer(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'contact_person' => 'nullable|string|max:255',
        ]);

        try {
            $customer = Customer::create([
                'name' => $validated['name'],
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'contact_person' => $validated['contact_person'] ?? null,
                'payment_term_days' => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Customer added successfully',
                'customer' => $customer,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function createQuotation(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|exists:products,id',
            'items.*.is_manual' => 'nullable|boolean',
            'items.*.name' => 'required|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.discountIsFlat' => 'nullable|boolean',
            'items.*.unit' => 'required|string',
            'total' => 'required|numeric|min:0',
            'down_payment' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'valid_days' => 'nullable|integer|min:1|max:365',
        ]);

        try {
            DB::beginTransaction();

            $validDays = $validated['valid_days'] ?? 30;
            $downPayment = min((float) ($validated['down_payment'] ?? 0), (float) $validated['total']);

            $quotation = Quotation::create([
                'customer_id' => $validated['customer_id'],
                'date' => now(),
                'valid_until' => now()->addDays($validDays),
                'total' => $validated['total'],
                'down_payment' => $downPayment,
                'notes' => $validated['notes'] ?? null,
                'status' => 'pending',
            ]);

            foreach ($validated['items'] as $item) {
                $isManual = $item['is_manual'] ?? false;
                $discountAmount = $item['discount'] ?? 0;
                $discountIsFlat = $item['discountIsFlat'] ?? false;
                $itemPrice = max(0, $item['unit_price'] * $item['quantity'] - $this->effectiveDiscount($discountAmount, $discountIsFlat, $item['quantity']));

                QuotationItem::create([
                    'quotation_id' => $quotation->id,
                    'product_id' => $isManual ? null : $item['id'],
                    'product_description' => $isManual ? $item['name'] : null,
                    'is_manual' => $isManual,
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => $discountAmount,
                    'discount_is_flat' => $discountIsFlat,
                    'price' => $itemPrice,
                ]);
            }

            // Recalculate total now that all items exist.
            // QuotationObserver.saved fires during Quotation::create (before items are
            // created), which would reset the total to 0. We correct it here.
            $quotation->updateQuietly([
                'total' => $quotation->quotation_items()->sum('price'),
            ]);

            DB::commit();

            AuditLog::create([
                'user_id'         => auth()->id(),
                'user_name'       => auth()->user()?->name,
                'action'          => 'created_quotation',
                'auditable_type'  => Quotation::class,
                'auditable_id'    => $quotation->id,
                'auditable_label' => "Quotation {$quotation->quotation_number}",
                'new_values'      => [
                    'total'       => $validated['total'],
                    'items_count' => count($validated['items']),
                    'customer_id' => $validated['customer_id'] ?? null,
                ],
                'ip_address'      => $request->ip(),
                'user_agent'      => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Quotation created successfully',
                'quotation_id' => $quotation->id,
                'quotation_number' => $quotation->quotation_number,
                'print_url' => route('pos.print-quotation', $quotation->id),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function printQuotation(Quotation $quotation): \Illuminate\Contracts\View\View
    {
        $quotation->load(['customer', 'quotation_items.product']);

        $isApproved = $quotation->status === QuotationStatus::Approved->value;

        return view('pos.quotation-print', compact('quotation', 'isApproved'));
    }

    public function printReceipt(Sale $sale, Request $request): \Illuminate\Contracts\View\View
    {
        $sale->load(['customer', 'sale_items.product']);
        $type = $request->query('type', 'delivery');

        // Any print after the first one is a reprint — worth seeing who keeps
        // reprinting receipts, and when.
        $timesPrinted = AuditLog::where('action', 'printed_receipt')
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->count();

        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => 'printed_receipt',
            'auditable_type'  => Sale::class,
            'auditable_id'    => $sale->id,
            'auditable_label' => "Sale #{$sale->id}",
            'new_values'      => [
                'receipt_type' => $type,
                'reprint'      => $timesPrinted > 0,
                'print_number' => $timesPrinted + 1,
                'total'        => $sale->total,
                'is_voided'    => $sale->is_voided,
            ],
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);

        return view('pos.receipt-print', compact('sale', 'type'));
    }

    /**
     * Powers the POS "Reprint Receipt" / exchange lookup list. With no filters this
     * stays a cheap recent-50 snapshot; passing a search term or a date range means
     * the cashier is deliberately looking further back than today, so the limit
     * opens up to let that search actually reach older sales.
     */
    public function getRecentSales(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $search = trim((string) $request->query('search', ''));
            $dateFrom = $request->query('date_from');
            $dateTo = $request->query('date_to');
            $hasFilters = $search !== '' || $dateFrom || $dateTo;

            $query = Sale::with(['customer', 'sale_items.product', 'payments'])
                ->withCount(['sale_items' => fn ($q) => $q->active()])
                ->orderBy('created_at', 'desc');

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            }

            if ($dateFrom) {
                $query->whereDate('date', '>=', $dateFrom);
            }

            if ($dateTo) {
                $query->whereDate('date', '<=', $dateTo);
            }

            $sales = $query->limit($hasFilters ? 200 : 50)->get();

            // Settle Invoice usually pays off older invoices that fall outside the
            // recent-50 list. Add the ones settled in this cashier's open session so
            // those payments can be found (and voided) without searching.
            if (! $hasFilters) {
                $sessionId = CashRegisterSession::open()->forUser(auth()->id())->value('id');

                if ($sessionId) {
                    $settled = Sale::with(['customer', 'sale_items.product', 'payments'])
                        ->withCount(['sale_items' => fn ($q) => $q->active()])
                        ->whereHas('payments', fn ($q) => $q->where('cash_register_session_id', $sessionId))
                        ->whereNotIn('id', $sales->pluck('id'))
                        ->get();

                    $sales = $settled->concat($sales)->values();
                }
            }

            return response()->json([
                'success' => true,
                'sales' => $sales,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Record a cashier's void / item-void / exchange request — the manager's
     * decision is logged separately when they approve or reject it.
     */
    private function logVoidRequest(Request $request, VoidRequest $voidRequest, string $action, array $details): void
    {
        AuditLog::create([
            'user_id'         => auth()->id(),
            'user_name'       => auth()->user()?->name,
            'action'          => $action,
            'auditable_type'  => VoidRequest::class,
            'auditable_id'    => $voidRequest->id,
            'auditable_label' => "Void Request #{$voidRequest->id} for Sale #{$voidRequest->sale_id}",
            'new_values'      => ['void_reason' => $voidRequest->void_reason] + $details,
            'ip_address'      => $request->ip(),
            'user_agent'      => $request->userAgent(),
        ]);
    }

    public function requestVoid(Request $request, Sale $sale): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'void_reason' => 'required|string|max:255',
        ]);

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'No open register session.'], 422);
        }

        // A sale from the current session voids as usual. A past sale — one whose
        // own session has since closed — can also be voided, with its refund
        // coming out of this session (see VoidRequest::isPastSaleVoid()). A sale
        // still sitting in another cashier's open session is theirs to void.
        $isPastSale = (int) $sale->cash_register_session_id !== (int) $session->id;

        if ($isPastSale && $sale->cash_register_session_id
            && CashRegisterSession::open()->whereKey($sale->cash_register_session_id)->exists()) {
            return response()->json(['success' => false, 'message' => "This sale belongs to another cashier's open register session."], 422);
        }

        if ($sale->is_voided) {
            return response()->json(['success' => false, 'message' => 'This sale has already been voided.'], 422);
        }

        // A pending item or payment request on the same sale would race this one.
        if (VoidRequest::where('sale_id', $sale->id)->pending()->where(fn ($q) => $q->whereNotNull('sale_item_id')->orWhereNotNull('sale_payment_id'))->exists()) {
            return response()->json(['success' => false, 'message' => 'This sale already has a pending item or payment request. Wait for it to be reviewed first.'], 422);
        }

        $existing = VoidRequest::where('sale_id', $sale->id)
            ->whereNull('sale_item_id')
            ->whereNull('sale_payment_id')
            ->where('status', 'pending')
            ->first();
        if ($existing) {
            return response()->json(['success' => true, 'void_request_id' => $existing->id, 'message' => 'Void request already pending.']);
        }

        $voidRequest = VoidRequest::create([
            'sale_id'                  => $sale->id,
            'requested_by_id'          => auth()->id(),
            'cash_register_session_id' => $session->id,
            'void_reason'              => $validated['void_reason'],
            'status'                   => 'pending',
        ]);

        $this->logVoidRequest($request, $voidRequest, 'requested_void', [
            'total' => $sale->total,
        ]);

        // Notify all admins and super_admins via database notification
        $existingRoles = Role::whereIn('name', ['admin', 'super_admin'])->pluck('name')->toArray();
        if (!empty($existingRoles)) {
            User::role($existingRoles)->get()
                ->each(fn ($manager) => $manager->notify(new VoidRequestNotification($voidRequest)));
        }

        return response()->json([
            'success'         => true,
            'void_request_id' => $voidRequest->id,
            'message'         => 'Void request submitted. Waiting for manager approval.',
        ]);
    }

    public function requestItemVoid(Request $request, SaleItem $saleItem): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'void_reason' => 'required|string|max:255',
        ]);

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'No open register session.'], 422);
        }

        $sale = $saleItem->sale;

        if (! $sale || $sale->cash_register_session_id !== $session->id) {
            return response()->json(['success' => false, 'message' => 'This item does not belong to a sale in the current register session.'], 422);
        }

        if ($sale->is_voided) {
            return response()->json(['success' => false, 'message' => 'This sale has already been voided.'], 422);
        }

        if ($saleItem->is_voided) {
            return response()->json(['success' => false, 'message' => 'This item has already been voided.'], 422);
        }

        $activeItemCount = SaleItem::where('sale_id', $sale->id)->active()->count();
        if ($activeItemCount <= 1) {
            return response()->json(['success' => false, 'message' => 'This is the only remaining item — void the whole sale instead.'], 422);
        }

        $existing = VoidRequest::where('sale_item_id', $saleItem->id)->where('status', 'pending')->first();
        if ($existing) {
            return response()->json(['success' => true, 'void_request_id' => $existing->id, 'message' => 'Void request already pending.']);
        }

        $voidRequest = VoidRequest::create([
            'sale_id'                  => $sale->id,
            'sale_item_id'             => $saleItem->id,
            'requested_by_id'          => auth()->id(),
            'cash_register_session_id' => $session->id,
            'void_reason'              => $validated['void_reason'],
            'status'                   => 'pending',
        ]);

        $this->logVoidRequest($request, $voidRequest, 'requested_item_void', [
            'item'  => $saleItem->product?->name ?? $saleItem->product_description,
            'quantity' => $saleItem->quantity,
            'price' => $saleItem->price,
        ]);

        $existingRoles = Role::whereIn('name', ['admin', 'super_admin'])->pluck('name')->toArray();
        if (!empty($existingRoles)) {
            User::role($existingRoles)->get()
                ->each(fn ($manager) => $manager->notify(new VoidRequestNotification($voidRequest)));
        }

        return response()->json([
            'success'         => true,
            'void_request_id' => $voidRequest->id,
            'message'         => 'Item void request submitted. Waiting for manager approval.',
        ]);
    }

    /**
     * Ask to undo one Settle Invoice payment (wrong invoice, wrong amount, wrong
     * method). The sale itself stays; only that payment comes off it. Limited to
     * payments taken in the cashier's current open session, like sale voids.
     */
    public function requestPaymentVoid(Request $request, SalePayment $payment): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'void_reason' => 'required|string|max:255',
        ]);

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'No open register session.'], 422);
        }

        if ((int) $payment->cash_register_session_id !== (int) $session->id) {
            return response()->json(['success' => false, 'message' => 'This payment was not collected in the current register session.'], 422);
        }

        $sale = $payment->sale;

        if (! $sale || $sale->is_voided) {
            return response()->json(['success' => false, 'message' => 'This sale has already been voided.'], 422);
        }

        $existing = VoidRequest::where('sale_payment_id', $payment->id)->where('status', 'pending')->first();
        if ($existing) {
            return response()->json(['success' => true, 'void_request_id' => $existing->id, 'message' => 'Void request already pending.']);
        }

        $voidRequest = VoidRequest::create([
            'sale_id'                  => $sale->id,
            'sale_payment_id'          => $payment->id,
            'type'                     => 'payment_void',
            'requested_by_id'          => auth()->id(),
            'cash_register_session_id' => $session->id,
            'void_reason'              => $validated['void_reason'],
            'status'                   => 'pending',
        ]);

        $this->logVoidRequest($request, $voidRequest, 'requested_payment_void', [
            'sale_payment_id'    => $payment->id,
            'amount'             => $payment->amount,
            'withholding_amount' => $payment->withholding_amount,
            'payment_method'     => $payment->payment_method,
        ]);

        $existingRoles = Role::whereIn('name', ['admin', 'super_admin'])->pluck('name')->toArray();
        if (!empty($existingRoles)) {
            User::role($existingRoles)->get()
                ->each(fn ($manager) => $manager->notify(new VoidRequestNotification($voidRequest)));
        }

        return response()->json([
            'success'         => true,
            'void_request_id' => $voidRequest->id,
            'message'         => 'Payment void request submitted. Waiting for manager approval.',
        ]);
    }

    /**
     * Ask a manager to swap one line item of a completed sale for one or more
     * replacement products — the sale can be from any date, not just the
     * cashier's current shift. Nothing changes until the request is approved —
     * see VoidRequestController::approveItemExchange() for what approval does.
     * Any price difference is collected/refunded through the requesting
     * cashier's own open session (the drawer that's actually open right now),
     * never by rewriting the totals of the sale's original — possibly already
     * closed and reconciled — session.
     */
    public function requestItemExchange(Request $request, SaleItem $saleItem): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'void_reason'                    => 'required|string|max:255',
            'replacements'                   => 'required|array|min:1',
            'replacements.*.product_id'      => 'required|exists:products,id',
            'replacements.*.quantity'        => 'required|numeric|min:0.01',
            'replacements.*.unit'            => 'required|string|max:50',
            'replacements.*.unit_price'      => 'required|numeric|min:0',
        ]);

        $session = CashRegisterSession::open()
            ->forUser(auth()->id())
            ->first();

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'You need an open register session to process an exchange.'], 422);
        }

        $sale = $saleItem->sale;

        if (! $sale) {
            return response()->json(['success' => false, 'message' => 'Sale not found.'], 422);
        }

        if ($sale->is_voided) {
            return response()->json(['success' => false, 'message' => 'This sale has already been voided.'], 422);
        }

        if ($saleItem->is_voided) {
            return response()->json(['success' => false, 'message' => 'This item has already been voided.'], 422);
        }

        // A single item can only have one request in flight, of either kind.
        $existing = VoidRequest::where('sale_item_id', $saleItem->id)->where('status', 'pending')->first();
        if ($existing) {
            return response()->json([
                'success'         => true,
                'void_request_id' => $existing->id,
                'message'         => 'A request for this item is already pending.',
            ]);
        }

        // Soft stock check so the cashier finds out now rather than after the
        // manager walks over. Approval re-checks under a lock. Lines are grouped
        // by product so two lines for the same product (e.g. different units)
        // are checked against their combined demand, not each in isolation.
        $baseQuantityByProduct = [];
        foreach ($validated['replacements'] as $line) {
            $product = Product::find($line['product_id']);
            $baseQuantityByProduct[$product->id] = ($baseQuantityByProduct[$product->id] ?? 0)
                + $line['quantity'] * $product->conversionFactorFor($line['unit']);
        }

        foreach ($baseQuantityByProduct as $productId => $baseQuantity) {
            $product = Product::find($productId);
            if ($product->inventory && $product->inventory->quantity < $baseQuantity) {
                return response()->json([
                    'success' => false,
                    'message' => "Not enough stock for replacement product: {$product->name}",
                ], 422);
            }
        }

        $voidRequest = DB::transaction(function () use ($validated, $sale, $saleItem, $session) {
            $voidRequest = VoidRequest::create([
                'sale_id'                  => $sale->id,
                'sale_item_id'             => $saleItem->id,
                'type'                     => 'exchange',
                'requested_by_id'          => auth()->id(),
                'cash_register_session_id' => $session->id,
                'void_reason'              => $validated['void_reason'],
                'status'                   => 'pending',
            ]);

            foreach ($validated['replacements'] as $line) {
                $voidRequest->exchangeItems()->create([
                    'product_id' => $line['product_id'],
                    'quantity'   => $line['quantity'],
                    'unit'       => $line['unit'],
                    'unit_price' => $line['unit_price'],
                ]);
            }

            return $voidRequest;
        });

        $this->logVoidRequest($request, $voidRequest, 'requested_item_exchange', [
            'item'         => $saleItem->product?->name ?? $saleItem->product_description,
            'quantity'     => $saleItem->quantity,
            'price'        => $saleItem->price,
            'replacements' => $validated['replacements'],
        ]);

        $existingRoles = Role::whereIn('name', ['admin', 'super_admin'])->pluck('name')->toArray();
        if (!empty($existingRoles)) {
            User::role($existingRoles)->get()
                ->each(fn ($manager) => $manager->notify(new VoidRequestNotification($voidRequest)));
        }

        return response()->json([
            'success'         => true,
            'void_request_id' => $voidRequest->id,
            'message'         => 'Item exchange request submitted. Waiting for manager approval.',
        ]);
    }
}
