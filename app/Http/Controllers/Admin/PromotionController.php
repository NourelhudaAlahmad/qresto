<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PromotionRequest;
use App\Models\Promotion;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The promo codes guests enter at checkout. Behind can:edit_menu_prices,
 * and route binding is already scoped to the person's restaurant
 * (SetCurrentRestaurant). Times are typed and shown in the restaurant's own
 * timezone and stored in the app's.
 */
class PromotionController extends Controller
{
    private const LOCAL = 'Y-m-d\TH:i';

    public function index(Request $request): Response
    {
        $restaurant = $this->restaurant($request);

        return Inertia::render('staff/admin/promotions', [
            'promotions' => Promotion::query()
                ->where('restaurant_id', $restaurant->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (Promotion $promotion): array => $this->present($promotion, $restaurant))
                ->all(),
            'currency' => (string) $restaurant->currency,
            'timezone' => $this->timezone($restaurant),
        ]);
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        $restaurant = $this->restaurant($request);

        Promotion::query()->create([
            ...$this->data($request, $restaurant),
            'restaurant_id' => $restaurant->id,
            'uses' => 0,
        ]);

        return back();
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $promotion->update($this->data($request, $this->restaurant($request)));

        return back();
    }

    /** Stop a code now and keep it, with its count, on the list. */
    public function end(Promotion $promotion): RedirectResponse
    {
        $promotion->update(['ends_at' => now()]);

        return back();
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        // The use count is checked in the DELETE itself: a guest may be
        // taking the code's first use right now.
        $deleted = Promotion::query()->whereKey($promotion->id)->where('uses', 0)->delete();

        if ($deleted === 0) {
            throw ValidationException::withMessages(['promotion' => __('messages.promo.used_not_deleted')]);
        }

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(PromotionRequest $request, Restaurant $restaurant): array
    {
        $moment = fn (string $key): ?Carbon => $request->validated($key) === null
            ? null
            : Carbon::createFromFormat(self::LOCAL, (string) $request->validated($key), $this->timezone($restaurant))
                ?->startOfMinute()
                ->setTimezone((string) config('app.timezone'));

        return [
            'code' => $request->validated('code'),
            'kind' => $request->validated('kind'),
            'value' => $request->validated('value'),
            'starts_at' => $moment('starts_at'),
            'ends_at' => $moment('ends_at'),
            'max_uses' => $request->validated('max_uses'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Promotion $promotion, Restaurant $restaurant): array
    {
        $local = fn (?CarbonInterface $moment): ?string => $moment?->copy()
            ->setTimezone($this->timezone($restaurant))
            ->format(self::LOCAL);

        return [
            'id' => $promotion->id,
            'code' => $promotion->code,
            'kind' => $promotion->kind,
            'value' => (string) $promotion->value,
            'starts_at' => $local($promotion->starts_at),
            'ends_at' => $local($promotion->ends_at),
            'max_uses' => $promotion->max_uses,
            'uses' => $promotion->uses,
            'state' => $promotion->state(),
        ];
    }

    private function timezone(Restaurant $restaurant): string
    {
        return $restaurant->timezone ?: (string) config('app.timezone');
    }

    private function restaurant(Request $request): Restaurant
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->restaurant instanceof Restaurant, 403);

        return $user->restaurant;
    }
}
