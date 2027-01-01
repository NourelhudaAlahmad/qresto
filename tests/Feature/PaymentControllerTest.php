<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Payments\PaymentManager;
use Database\Seeders\AlBustanSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $this->restaurant = Restaurant::factory()->create(['currency' => 'USD']);
});

function paymentStaff(Restaurant $restaurant, string $role): User
{
    return User::factory()
        ->create(['restaurant_id' => $restaurant->id, 'name' => 'Layla Nasser'])
        ->assignRole($role);
}

/** A settled $50.00 payment. */
function settledPayment(Restaurant $restaurant, array $order = [], array $payment = []): Payment
{
    return Payment::factory()
        ->forOrder(Order::factory()->for($restaurant)->create([
            'currency' => 'USD',
            'status' => OrderStatus::PAID,
            'is_paid' => true,
            'total' => 5000,
            ...$order,
        ]))
        ->create([
            'method' => 'cash',
            'status' => 'paid',
            'amount' => 5000,
            'tip_amount' => 0,
            'refunded_amount' => 0,
            'paid_at' => now(),
            ...$payment,
        ]);
}

function refundBody(array $overrides = []): array
{
    return ['amount_minor' => 2000, 'refunded_minor' => 0, 'reason' => 'dish sent back', ...$overrides];
}

it('opens to whoever takes payment across the floor, and to nobody else', function (string $role, int $status) {
    $payment = settledPayment($this->restaurant);
    $user = paymentStaff($this->restaurant, $role);

    $this->actingAs($user)->get('/app/payments')->assertStatus($status);

    $this->actingAs($user)
        ->post("/app/payments/{$payment->id}/refund", refundBody())
        ->assertStatus($status === 200 ? 302 : $status);

    expect($payment->fresh()->refunded_amount->amount())->toBe($status === 200 ? 2000 : 0);
})->with([
    ['cashier', 200],
    ['manager', 200],
    ['admin', 200],
    ['waiter', 403],
    ['kitchen', 403],
    ['runner', 403],
]);

it('sends a signed-out visitor to sign in', function () {
    $this->get('/app/payments')->assertRedirect(route('login'));
});

it('lists settled payments only, from this restaurant only', function () {
    $mine = settledPayment($this->restaurant);
    settledPayment($this->restaurant, ['is_paid' => false], ['status' => 'pending']);
    settledPayment(Restaurant::factory()->create());

    $this->actingAs(paymentStaff($this->restaurant, 'cashier'))
        ->get('/app/payments')
        ->assertInertia(fn ($page) => $page
            ->component('staff/payments')
            ->has('payments', 1)
            ->where('payments.0.id', $mine->id)
            ->where('payments.0.refundable_minor', 5000));
});

it('answers 404 for another restaurant\'s payment', function () {
    $payment = settledPayment(Restaurant::factory()->create());

    $this->actingAs(paymentStaff($this->restaurant, 'cashier'))
        ->post("/app/payments/{$payment->id}/refund", refundBody())
        ->assertNotFound();

    expect($payment->fresh()->refunded_amount->amount())->toBe(0);
});

it('records who refunded, how much and why, and shows it', function () {
    $payment = settledPayment($this->restaurant);
    $cashier = paymentStaff($this->restaurant, 'cashier');

    $this->actingAs($cashier)
        ->post("/app/payments/{$payment->id}/refund", refundBody())
        ->assertSessionHasNoErrors();

    $event = $payment->order->events()->latest('id')->firstOrFail();

    expect($event->actor_id)->toBe($cashier->id)
        ->and($event->meta)->toMatchArray(['kind' => 'payment_refunded', 'amount' => 2000, 'reason' => 'dish sent back']);

    $this->actingAs($cashier)
        ->get('/app/payments?filter=refunded')
        ->assertInertia(fn ($page) => $page
            ->where('payments.0.refundable_minor', 3000)
            ->where('payments.0.refunds.0.amount_minor', 2000)
            ->where('payments.0.refunds.0.by', 'Layla Nasser')
            ->where('payments.0.refunds.0.reason', 'dish sent back'));
});

it('pays out once when the same refund is sent twice', function () {
    $payment = settledPayment($this->restaurant);
    $cashier = paymentStaff($this->restaurant, 'cashier');

    $this->actingAs($cashier)->post("/app/payments/{$payment->id}/refund", refundBody());

    $this->actingAs($cashier)
        ->post("/app/payments/{$payment->id}/refund", refundBody())
        ->assertSessionHasErrors(['payment' => __('messages.refund.changed')]);

    expect($payment->fresh()->refunded_amount->amount())->toBe(2000)
        ->and($payment->order->events()->count())->toBe(1);
});

it('refuses a refund on a bill that is still open', function () {
    $payment = settledPayment($this->restaurant, ['status' => OrderStatus::SERVED, 'is_paid' => false, 'total' => 9000]);

    $this->actingAs(paymentStaff($this->restaurant, 'cashier'))
        ->post("/app/payments/{$payment->id}/refund", refundBody())
        ->assertSessionHasErrors(['payment' => __('messages.refund.bill_open')]);

    expect($payment->fresh()->refunded_amount->amount())->toBe(0);
});

it('needs an amount and a reason', function () {
    $payment = settledPayment($this->restaurant);

    $this->actingAs(paymentStaff($this->restaurant, 'cashier'))
        ->post("/app/payments/{$payment->id}/refund", refundBody(['amount_minor' => 0, 'reason' => ' ']))
        ->assertSessionHasErrors([
            'amount_minor' => __('messages.refund.positive'),
            'reason' => __('messages.refund.reason'),
        ]);
});

it('counts voided orders whose money was never given back, until it is', function () {
    $voided = settledPayment($this->restaurant, ['status' => OrderStatus::CANCELLED]);
    settledPayment($this->restaurant);
    $cashier = paymentStaff($this->restaurant, 'cashier');

    $this->actingAs($cashier)
        ->get('/app/payments?filter=voided')
        ->assertInertia(fn ($page) => $page
            ->where('voidedCount', 1)
            ->has('payments', 1)
            ->where('payments.0.id', $voided->id));

    $this->actingAs($cashier)
        ->post("/app/payments/{$voided->id}/refund", refundBody(['amount_minor' => 5000]))
        ->assertSessionHasNoErrors();

    expect($voided->fresh()->status)->toBe(PaymentStatus::REFUNDED->value);

    $this->actingAs($cashier)
        ->get('/app/payments')
        ->assertInertia(fn ($page) => $page->where('voidedCount', 0));
});

it('finds a payment by order code or guest name', function (string $search) {
    $match = settledPayment($this->restaurant, ['code' => '#A-2044', 'guest_name' => 'Yara']);
    settledPayment($this->restaurant, ['code' => '#A-2045', 'guest_name' => 'Omar']);

    $this->actingAs(paymentStaff($this->restaurant, 'cashier'))
        ->get('/app/payments?'.http_build_query(['search' => $search]))
        ->assertInertia(fn ($page) => $page->has('payments', 1)->where('payments.0.id', $match->id));
})->with(['2044', 'Yara']);

it('still shows a fully refunded bill as paid, then refunded, on its receipt', function () {
    $table = RestaurantTable::factory()->forRestaurant($this->restaurant)->create();
    $payment = settledPayment($this->restaurant, ['table_id' => $table->id]);
    $manager = paymentStaff($this->restaurant, 'manager');

    $this->actingAs($manager)
        ->post("/app/payments/{$payment->id}/refund", refundBody(['amount_minor' => 5000]));

    $this->actingAs($manager)
        ->get("/app/tables/{$table->id}/orders/{$payment->order_id}/receipt")
        ->assertOk()
        ->assertViewHas('paidMinor', 5000)
        ->assertViewHas('balanceMinor', 0)
        ->assertSeeInOrder(['Amount paid', '50.00 USD', 'Refunded', '50.00 USD']);
});

it('can refund every settled payment the demo is seeded with', function () {
    $this->seed(AlBustanSeeder::class);

    $gateways = Payment::query()->whereNotNull('gateway')->distinct()->pluck('gateway')->all();

    expect($gateways)->not->toBeEmpty()
        ->and(fn () => array_map(app(PaymentManager::class)->driver(...), $gateways))->not->toThrow(InvalidArgumentException::class);
});
