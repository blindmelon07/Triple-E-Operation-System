<?php

use App\Enums\CashRegisterStatus;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Models\VoidRequest;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

// ─── Helpers ────────────────────────────────────────────────────────────────

function pvCashier(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']));
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'RecordPaymentSale', 'guard_name' => 'web']));

    return $user;
}

function pvAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

    return $user;
}

function pvSession(User $user): CashRegisterSession
{
    return CashRegisterSession::create([
        'user_id'        => $user->id,
        'opening_amount' => 1000,
        'opened_at'      => now(),
        'status'         => CashRegisterStatus::Open,
    ]);
}

/** An older unpaid credit invoice of ₱1,000, not tied to any session. */
function pvUnpaidInvoice(): Sale
{
    return Sale::factory()->create([
        'customer_id'              => Customer::factory(),
        'total'                    => 1000,
        'amount_paid'              => 0,
        'payment_status'           => 'unpaid',
        'payment_method'           => 'charge',
        'cash_register_session_id' => null,
        'is_voided'                => false,
    ]);
}

/** Settle $amount (+ $withholding) on $sale through the real endpoint. */
function pvSettle(CashRegisterSession $session, Sale $sale, float $amount, float $withholding = 0, string $method = 'cash'): SalePayment
{
    postJson('/pos/settle-invoices', [
        'customer_id'              => $sale->customer_id,
        'cash_register_session_id' => $session->id,
        'payment_method'           => $method,
        'payments'                 => [['sale_id' => $sale->id, 'amount' => $amount, 'withholding' => $withholding]],
    ])->assertOk()->assertJson(['success' => true]);

    return SalePayment::where('sale_id', $sale->id)->latest('id')->firstOrFail();
}

// ─── Tests ──────────────────────────────────────────────────────────────────

it('voids a settle invoice payment after manager approval', function () {
    $cashier = pvCashier();
    $admin   = pvAdmin();
    $session = pvSession($cashier);
    $sale    = pvUnpaidInvoice();

    actingAs($cashier);
    $payment = pvSettle($session, $sale, 600, 0, 'cash');

    $session->refresh();
    expect((float) $session->total_sales)->toBe(600.0)
        ->and((float) $session->total_cash_sales)->toBe(600.0)
        ->and($session->total_transactions)->toBe(1);

    postJson("/pos/void-request-payment/{$payment->id}", ['void_reason' => 'Wrong invoice'])
        ->assertOk()->assertJson(['success' => true]);

    $vr = VoidRequest::where('sale_payment_id', $payment->id)->firstOrFail();
    expect($vr->type)->toBe('payment_void')->and($vr->status)->toBe('pending');

    actingAs($admin);
    getJson('/pos/void-requests/pending')
        ->assertOk()
        ->assertJsonPath('requests.0.is_payment_void', true)
        ->assertJsonPath('requests.0.payment_amount', 600);

    postJson("/pos/void-requests/{$vr->id}/approve")->assertOk()->assertJson(['success' => true]);

    $sale->refresh();
    $session->refresh();
    $payment = SalePayment::withVoided()->find($payment->id);

    expect((float) $sale->amount_paid)->toBe(0.0)
        ->and($sale->payment_status)->toBe('unpaid')
        ->and($sale->is_voided)->toBeFalse()
        ->and((float) $session->total_sales)->toBe(0.0)
        ->and((float) $session->total_cash_sales)->toBe(0.0)
        ->and($session->total_transactions)->toBe(0)
        ->and($payment->voided_at)->not->toBeNull()
        ->and($payment->voided_by_id)->toBe($admin->id)
        ->and($payment->void_reason)->toBe('Wrong invoice')
        ->and(SalePayment::where('sale_id', $sale->id)->count())->toBe(0)
        ->and($vr->fresh()->status)->toBe('approved');

    // The invoice is open again and can be settled anew.
    actingAs($cashier);
    getJson("/pos/customers/{$sale->customer_id}/outstanding-invoices")
        ->assertOk()
        ->assertJsonPath('invoices.0.id', $sale->id)
        ->assertJsonPath('invoices.0.balance', 1000);
});

it('puts withheld tax back on the balance but only takes real money off the register', function () {
    $cashier = pvCashier();
    $admin   = pvAdmin();
    $session = pvSession($cashier);
    $sale    = pvUnpaidInvoice();

    actingAs($cashier);
    pvSettle($session, $sale, 300, 0, 'cash');
    $payment = pvSettle($session, $sale, 680, 20, 'gcash'); // fully paid now

    expect($sale->fresh()->payment_status)->toBe('paid');

    postJson("/pos/void-request-payment/{$payment->id}", ['void_reason' => 'Wrong method'])->assertOk();
    $vr = VoidRequest::where('sale_payment_id', $payment->id)->firstOrFail();

    actingAs($admin);
    postJson("/pos/void-requests/{$vr->id}/approve")->assertOk();

    $sale->refresh();
    $session->refresh();

    expect((float) $sale->amount_paid)->toBe(300.0)
        ->and($sale->payment_status)->toBe('partial')
        ->and((float) $session->total_sales)->toBe(300.0)
        ->and((float) $session->total_cash_sales)->toBe(300.0)
        ->and($session->total_transactions)->toBe(1);
});

it('does not reverse a voided payment again when the whole sale is voided later', function () {
    $cashier = pvCashier();
    $admin   = pvAdmin();
    $session = pvSession($cashier);
    $sale    = pvUnpaidInvoice();

    actingAs($cashier);
    $first  = pvSettle($session, $sale, 400, 0, 'cash');
    pvSettle($session, $sale, 100, 0, 'cash');

    postJson("/pos/void-request-payment/{$first->id}", ['void_reason' => 'Mistake'])->assertOk();
    actingAs($admin);
    postJson('/pos/void-requests/'.VoidRequest::where('sale_payment_id', $first->id)->value('id').'/approve')->assertOk();

    $session->refresh();
    expect((float) $session->total_sales)->toBe(100.0);

    $sale->refresh()->voidAndReverse('Customer cancelled', 'test');

    $session->refresh();
    expect((float) $session->total_sales)->toBe(0.0)
        ->and((float) $session->total_cash_sales)->toBe(0.0);
});

it('refuses a payment taken in another register session', function () {
    $cashierA = pvCashier();
    $cashierB = pvCashier();
    $sessionA = pvSession($cashierA);
    pvSession($cashierB);
    $sale = pvUnpaidInvoice();

    actingAs($cashierA);
    $payment = pvSettle($sessionA, $sale, 200);

    actingAs($cashierB);
    postJson("/pos/void-request-payment/{$payment->id}", ['void_reason' => 'x'])
        ->assertStatus(422)->assertJson(['success' => false]);
});

it('cannot approve a payment void twice', function () {
    $cashier = pvCashier();
    $admin   = pvAdmin();
    $session = pvSession($cashier);
    $sale    = pvUnpaidInvoice();

    actingAs($cashier);
    $payment = pvSettle($session, $sale, 200);
    postJson("/pos/void-request-payment/{$payment->id}", ['void_reason' => 'x'])->assertOk();
    $vr = VoidRequest::where('sale_payment_id', $payment->id)->firstOrFail();

    actingAs($admin);
    postJson("/pos/void-requests/{$vr->id}/approve")->assertOk();
    postJson("/pos/void-requests/{$vr->id}/approve")->assertStatus(422);

    expect((float) $session->fresh()->total_sales)->toBe(0.0);

    // A voided payment can no longer be requested at all.
    actingAs($cashier);
    postJson("/pos/void-request-payment/{$payment->id}", ['void_reason' => 'again'])->assertNotFound();
});
