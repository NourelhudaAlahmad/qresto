<?php

use App\Actions\Payments\PromotionValidator;
use App\Models\Promotion;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $this->travelTo('2026-11-20 12:00:00');

    $this->restaurant = Restaurant::factory()->create(['currency' => 'USD', 'timezone' => 'Asia/Riyadh']);
    $this->admin = User::factory()->create(['restaurant_id' => $this->restaurant->id])->assignRole('admin');
});

function promotionBody(array $overrides = []): array
{
    return [
        'code' => 'welcome-10',
        'kind' => 'percent',
        'value' => '10',
        'starts_at' => null,
        'ends_at' => null,
        'max_uses' => null,
        ...$overrides,
    ];
}

it('creates a code a guest can use straight away', function () {
    $this->actingAs($this->admin)
        ->post('/app/promotions', promotionBody())
        ->assertSessionHasNoErrors();

    $discount = app(PromotionValidator::class)->validate(
        $this->restaurant->id,
        'Welcome-10',
        Money::fromMinor(5000, 'USD'),
    );

    expect($discount->amount())->toBe(500);
});

it('reads and shows times in the restaurant\'s timezone', function () {
    $this->actingAs($this->admin)
        ->post('/app/promotions', promotionBody(['starts_at' => '2026-11-20T18:00', 'ends_at' => '2026-11-21T02:00']))
        ->assertSessionHasNoErrors();

    $promotion = Promotion::query()->sole();

    expect($promotion->starts_at->toDateTimeString())->toBe('2026-11-20 15:00:00')
        ->and($promotion->ends_at->toDateTimeString())->toBe('2026-11-20 23:00:00');

    $this->actingAs($this->admin)
        ->get('/app/promotions')
        ->assertInertia(fn ($page) => $page
            ->component('staff/admin/promotions')
            ->where('promotions.0.starts_at', '2026-11-20T18:00')
            ->where('promotions.0.state', 'scheduled'));
});

it('labels each code by whether a guest can use it', function (array $attributes, string $state) {
    $promotion = Promotion::factory()->forRestaurant($this->restaurant)->unlimited()->active()->create($attributes);

    expect($promotion->state())->toBe($state);
})->with([
    'running' => [[], 'active'],
    'not started' => [['starts_at' => '2026-11-21 00:00:00'], 'scheduled'],
    'past its end' => [['ends_at' => '2026-11-20 11:59:00'], 'ended'],
    'no uses left' => [['max_uses' => 5, 'uses' => 5], 'used_up'],
]);

it('refuses what it cannot run', function (array $overrides, string $field, string $message) {
    Promotion::factory()->forRestaurant($this->restaurant)->create(['code' => 'TAKEN']);

    $this->actingAs($this->admin)
        ->post('/app/promotions', promotionBody($overrides))
        ->assertSessionHasErrors([$field => __("messages.promo.{$message}")]);

    expect(Promotion::query()->count())->toBe(1);
})->with([
    'a taken code, in any case' => [['code' => 'taken'], 'code', 'code_taken'],
    'a code with spaces' => [['code' => 'TEN OFF'], 'code', 'code_format'],
    'more than everything off' => [['value' => '101'], 'value', 'percent_max'],
    'nothing off' => [['value' => '0'], 'value', 'value_format'],
    'an end before its start' => [['starts_at' => '2026-11-21T10:00', 'ends_at' => '2026-11-21T09:00'], 'ends_at', 'ends_after_starts'],
]);

it('lets two restaurants use the same code', function () {
    Promotion::factory()->forRestaurant(Restaurant::factory()->create())->create(['code' => 'WELCOME-10']);

    $this->actingAs($this->admin)
        ->post('/app/promotions', promotionBody())
        ->assertSessionHasNoErrors();
});

it('keeps the name and the count of a code guests have used', function () {
    $promotion = Promotion::factory()->forRestaurant($this->restaurant)->create(['code' => 'USED', 'uses' => 3]);

    $this->actingAs($this->admin)
        ->patch("/app/promotions/{$promotion->id}", promotionBody(['code' => 'OTHER', 'max_uses' => 2]))
        ->assertSessionHasErrors([
            'code' => __('messages.promo.code_locked'),
            'max_uses' => __('messages.promo.max_uses_min'),
        ]);

    $this->actingAs($this->admin)
        ->patch("/app/promotions/{$promotion->id}", promotionBody(['code' => 'USED', 'value' => '15', 'max_uses' => 3]))
        ->assertSessionHasNoErrors();

    expect($promotion->fresh()->value)->toBe('15.00')
        ->and($promotion->fresh()->uses)->toBe(3);
});

it('ends a used code instead of deleting it', function () {
    $promotion = Promotion::factory()->forRestaurant($this->restaurant)->active()->create(['uses' => 1]);

    $this->actingAs($this->admin)
        ->delete("/app/promotions/{$promotion->id}")
        ->assertSessionHasErrors(['promotion' => __('messages.promo.used_not_deleted')]);

    $this->actingAs($this->admin)
        ->post("/app/promotions/{$promotion->id}/end")
        ->assertSessionHasNoErrors();

    $this->travel(1)->seconds();

    expect($promotion->fresh()->state())->toBe('ended');
});

it('deletes a code nobody has used', function () {
    $promotion = Promotion::factory()->forRestaurant($this->restaurant)->create(['uses' => 0]);

    $this->actingAs($this->admin)->delete("/app/promotions/{$promotion->id}")->assertSessionHasNoErrors();

    expect($promotion->fresh())->toBeNull();
});

it('hides another restaurant\'s codes', function (string $method, string $path) {
    $promotion = Promotion::factory()->forRestaurant(Restaurant::factory()->create())->create(['uses' => 0]);

    $this->actingAs($this->admin)
        ->call($method, "/app/promotions/{$promotion->id}{$path}", promotionBody())
        ->assertNotFound();

    expect($promotion->fresh())->not->toBeNull();
})->with([['PATCH', ''], ['POST', '/end'], ['DELETE', '']]);

it('needs the menu and prices capability', function () {
    $manager = User::factory()->create(['restaurant_id' => $this->restaurant->id])->assignRole('manager');

    $this->actingAs($manager)->get('/app/promotions')->assertForbidden();
    $this->actingAs($manager)->post('/app/promotions', promotionBody())->assertForbidden();
});
