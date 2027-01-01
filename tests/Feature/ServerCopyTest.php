<?php

use App\Enums\OrderStatus;
use App\Enums\TableState;
use App\Mail\ReceiptMail;
use App\Models\Integration;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Notifications\IntegrationFailing;
use App\Notifications\KitchenOrderVoided;
use App\Notifications\StaffInvitation;
use App\Payments\Gateways\FakeGateway;
use App\Support\Money;
use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

/*
 * #48 covers the copy React renders. This covers what the server words by
 * itself: page subtitles, the bell, printed sheets, receipts, mail and card
 * declines. None of it may be English on an Arabic screen.
 */

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $this->restaurant = Restaurant::factory()->create([
        'name' => 'البستان',
        'timezone' => 'Asia/Riyadh',
        'default_locale' => 'ar',
        'supported_locales' => ['en', 'ar'],
    ]);
});

function arabicStaff(Restaurant $restaurant, string $role, ?string $locale = 'ar'): User
{
    $user = User::factory()->create([
        'name' => 'سارة',
        'restaurant_id' => $restaurant->id,
        'locale' => $locale,
    ]);

    return $user->assignRole($role);
}

/** An order with service, a tip and a discount, half paid in cash. */
function arabicReceiptOrder(Restaurant $restaurant): Order
{
    $table = RestaurantTable::factory()->forRestaurant($restaurant)->create(['state' => TableState::SEATED]);

    $order = Order::factory()->create([
        'restaurant_id' => $restaurant->id,
        'table_id' => $table->id,
        'code' => '#A-1044',
        'status' => OrderStatus::SERVED,
        'currency' => 'USD',
        'subtotal' => 2000,
        'service_pct' => 12.5,
        'service_amount' => 250,
        'tip_amount' => 300,
        'discount_amount' => 150,
        'total' => 2400,
        'created_at' => '2026-11-20 22:30:00',
    ]);

    Payment::factory()->forOrder($order)->create(['method' => 'cash', 'status' => 'paid', 'amount' => 1000]);

    return $order->fresh();
}

it('keeps every server copy file key-for-key with matching placeholders', function (string $group) {
    $en = Arr::dot(require lang_path("en/{$group}.php"));
    $ar = Arr::dot(require lang_path("ar/{$group}.php"));

    expect(array_keys($ar))->toBe(array_keys($en));

    $placeholders = function (string $text): array {
        preg_match_all('/:[a-z_]+/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    };

    foreach ($en as $key => $text) {
        expect($placeholders($ar[$key]))->toBe($placeholders($text), "Placeholders differ for {$group}.{$key}");
    }
})->with(['mail', 'print', 'receipts', 'ui']);

it('words a declined card in the guest\'s language', function () {
    app()->setLocale('ar');

    $intent = app(FakeGateway::class)->createIntent(
        arabicReceiptOrder($this->restaurant),
        Money::fromMinor(2250, 'USD'),
        ['card_number' => '4000000000000002'],
    );

    expect($intent->failure?->message)->toBe('رُفضت بطاقتك.');
});

it('subtitles the staff screens in Arabic', function (string $role, string $path, string $expected) {
    $this->travelTo('2026-11-20 12:00:00');

    $this->actingAs(arabicStaff($this->restaurant, $role))
        ->get($path)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where(
            'staffLayout.pageSubtitle',
            fn (string $subtitle): bool => str_contains($subtitle, $expected),
        ));
})->with([
    'reports' => ['manager', '/app/reports', 'نوفمبر · كل النُدُل'],
    'menu' => ['admin', '/app/menu', 'الأقسام: 0'],
    'system' => ['admin', '/app/system', 'حساب المالك'],
    'pass' => ['kitchen', '/app/pass', 'شاشة التقديم · 0'],
]);

it('words a stored notification in the language of whoever reads it', function () {
    $printer = Integration::query()->create([
        'restaurant_id' => $this->restaurant->id,
        'kind' => 'printer',
        'name' => 'Receipt printer',
    ]);

    $sara = arabicStaff($this->restaurant, 'manager');
    $sara->notify(new IntegrationFailing($printer, 'unknown'));

    $omar = arabicStaff($this->restaurant, 'manager');
    $omar->notify(new KitchenOrderVoided(1, '#A-1044', 'guest left'));

    $this->actingAs($sara)
        ->getJson('/app/notifications')
        ->assertJsonPath('notifications.0.title', 'حالة النظام')
        ->assertJsonPath('notifications.0.message', 'توقّف Receipt printer عن إرسال حالته.');

    $this->actingAs($omar)
        ->getJson('/app/notifications')
        ->assertJsonPath('notifications.0.title', 'أُلغي الطلب')
        ->assertJsonPath('notifications.0.message', 'أُلغي الطلب #A-1044.');

    $omar->update(['locale' => 'en']);

    $this->actingAs($omar->fresh())
        ->getJson('/app/notifications')
        ->assertJsonPath('notifications.0.message', 'Order #A-1044 was voided.');
});

it('sends account mail in the person\'s language, else the restaurant\'s', function (?string $locale, string $invitation, string $reset) {
    $member = arabicStaff($this->restaurant, 'waiter', $locale);

    $member->notify(new StaffInvitation('token', 2880, 'Yusuf'));
    $member->notify(new ResetPassword('token'));

    $subjects = app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($message): ?string => $message->getOriginalMessage()->getSubject())
        ->all();

    expect($subjects)->toBe([$invitation, $reset]);
})->with([
    'no choice yet' => [null, 'عيّن كلمة مرورك في QResto', 'أعد تعيين كلمة مرورك'],
    'English chosen' => ['en', 'Set your QResto password', 'Reset your password'],
]);

it('lays an Arabic mail out right to left', function () {
    arabicStaff($this->restaurant, 'waiter')->notify(new StaffInvitation('token', 2880, 'Yusuf'));

    $html = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getHtmlBody();

    expect($html)->toContain('dir="rtl"')
        ->and($html)->toContain('تنتهي صلاحيته بعد 48 ساعة')
        ->and($html)->not->toContain('having trouble clicking')
        ->and($html)->not->toContain('All rights reserved');
});

it('emails a receipt whose lines add up to its total, under the order\'s own code', function () {
    $order = arabicReceiptOrder($this->restaurant);

    (new ReceiptMail($order->load(['restaurant', 'table', 'lines', 'payments'])))
        ->assertHasSubject('البستان · receipt for order #A-1044')
        ->assertSeeInOrderInHtml([
            '#A-1044', '20.00 USD', '12.5%', '2.50 USD', '3.00 USD', '-1.50 USD', '24.00 USD', '10.00 USD', '14.00 USD',
        ]);
});

it('emails the receipt in the restaurant\'s language, not the waiter\'s', function () {
    Mail::fake();

    $order = arabicReceiptOrder($this->restaurant);
    $manager = arabicStaff($this->restaurant, 'manager', 'en');

    $this->actingAs($manager)
        ->post("/app/tables/{$order->table_id}/orders/{$order->id}/receipt/email", ['email' => 'guest@example.com'])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(ReceiptMail::class, fn (ReceiptMail $mail): bool => $mail->locale === 'ar');
});

it('prints the receipt in Arabic, with the order code and the restaurant\'s own time', function () {
    $order = arabicReceiptOrder($this->restaurant);

    $this->actingAs(arabicStaff($this->restaurant, 'manager'))
        ->get("/app/tables/{$order->table_id}/orders/{$order->id}/receipt")
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('#A-1044')
        ->assertSee('21 نوفمبر 2026, 01:30')
        ->assertSee('بانتظار الدفع')
        ->assertDontSee('Order receipt')
        ->assertDontSee('Cash');
});

it('prints the table stickers in Arabic', function () {
    RestaurantTable::factory()->forRestaurant($this->restaurant)->create(['number' => '07']);

    $this->actingAs(arabicStaff($this->restaurant, 'admin'))
        ->get('/app/settings/tables/qr-sheet')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('الطاولة 07')
        ->assertDontSee('Scan to see');
});

it('opens an Arabic sales report for the browser to print, which joins its letters', function () {
    $this->actingAs(arabicStaff($this->restaurant, 'manager'))
        ->get('/app/reports/export.pdf?preset=month')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertSee('تقرير المبيعات')
        ->assertSee('window.print()', false);
});

it('heads an Arabic CSV in Arabic and marks it UTF-8 for Excel', function () {
    $csv = $this->actingAs(arabicStaff($this->restaurant, 'manager'))
        ->get('/app/reports/export.csv?preset=month')
        ->assertOk()
        ->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}التاريخ,النادل,الضيوف");
});

it('answers an unknown URL in the language chosen on this device', function () {
    config(['app.debug' => false]);

    $this->withUnencryptedCookie('locale', 'ar')
        ->withHeader('Accept-Language', 'en')
        ->get('/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn ($page) => $page->where('title', 'لم نجد هذه الصفحة'));
});

it('ignores a language cookie it does not know', function () {
    $this->withUnencryptedCookie('locale', 'xx')
        ->withHeader('Accept-Language', 'ar')
        ->get('/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('locale', 'ar'));
});

it('tells a guest with a dead table code to scan again', function () {
    config(['app.debug' => false]);

    $this->withHeader('Accept-Language', 'en')
        ->get('/t/no-such-token')
        ->assertNotFound()
        ->assertInertia(fn ($page) => $page->where('title', 'We couldn’t find this table'));
});

it('tells the kitchen in Arabic that a ticket has moved on', function () {
    $order = Order::factory()->for($this->restaurant)->create(['code' => '#A-1044', 'status' => OrderStatus::SERVED]);

    $this->actingAs(arabicStaff($this->restaurant, 'kitchen'))
        ->post("/app/kds/tickets/{$order->id}/bump", ['from' => 'preparing'])
        ->assertSessionHasErrors(['order' => 'الطلب #A-1044 لم يعد على شاشة التقديم.']);
});
