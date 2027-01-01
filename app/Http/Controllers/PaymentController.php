<?php

namespace App\Http\Controllers;

use App\Actions\Payments\RefundPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\RefundRequest;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payments already taken, and giving them back. Behind can:refund-payments:
 * whoever takes payment across the whole floor (cashier, manager, admin).
 */
class PaymentController extends Controller
{
    private const PER_PAGE = 25;

    /** voided: money still held for an order that was cancelled. */
    private const FILTERS = ['all', 'voided', 'refunded'];

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:60'],
            'filter' => ['nullable', 'string', Rule::in(self::FILTERS)],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $filter = (string) ($validated['filter'] ?? 'all');

        $payments = $this->settled($request)
            ->when($search !== '', fn (Builder $query) => $query->whereHas(
                'order',
                fn (Builder $order) => $order->where(fn (Builder $match) => $match
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('guest_name', 'like', "%{$search}%")),
            ))
            ->when($filter === 'voided', fn (Builder $query) => $this->heldForVoided($query))
            ->when($filter === 'refunded', fn (Builder $query) => $query->where('refunded_amount', '>', 0))
            ->with(['order.table', 'takenBy'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        $refunds = $this->refundsByPayment($payments->getCollection());

        return Inertia::render('staff/payments', [
            'payments' => $payments->getCollection()
                ->map(fn (Payment $payment): array => $this->present($payment, $refunds[$payment->id] ?? []))
                ->values()
                ->all(),
            'filters' => ['search' => $search, 'filter' => $filter],
            'voidedCount' => $this->heldForVoided($this->settled($request))->count(),
            'previousUrl' => $payments->previousPageUrl(),
            'nextUrl' => $payments->nextPageUrl(),
        ]);
    }

    public function refund(
        RefundRequest $request,
        Payment $payment,
        RefundPayment $refundPayment,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        // Another restaurant's payment is a 404, so it is not known to exist.
        abort_unless((int) $payment->order()->value('restaurant_id') === (int) $actor->restaurant_id, 404);

        $result = $refundPayment->handle(
            payment: $payment,
            amount: Money::fromMinor((int) $request->validated('amount_minor'), $payment->amount->currency()),
            actor: $actor,
            reason: trim((string) $request->validated('reason')),
            alreadyRefundedMinor: (int) $request->validated('refunded_minor'),
        );

        if ($result['failure'] !== null) {
            throw ValidationException::withMessages(['amount' => $result['failure']->message]);
        }

        return back();
    }

    /**
     * @return Builder<Payment>
     */
    private function settled(Request $request): Builder
    {
        return Payment::query()
            ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
            ->whereHas('order', fn (Builder $order) => $order->where('restaurant_id', $request->user()?->restaurant_id));
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    private function heldForVoided(Builder $query): Builder
    {
        return $query
            ->where('status', PaymentStatus::PAID->value)
            ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::CANCELLED->value));
    }

    /**
     * Who refunded what and why, from the order's own audit trail.
     *
     * @param  Collection<int, Payment>  $payments
     * @return array<int, list<array{amount_minor: int, reason: string|null, by: string|null, at: string}>>
     */
    private function refundsByPayment(Collection $payments): array
    {
        $refunds = [];

        OrderEvent::query()
            ->whereIn('order_id', $payments->pluck('order_id')->unique())
            ->where('meta->kind', RefundPayment::EVENT)
            ->whereNotNull('meta->payment_id')
            ->with('actor:id,name')
            ->orderBy('id')
            ->get()
            ->each(function (OrderEvent $event) use (&$refunds): void {
                $refunds[(int) $event->meta['payment_id']][] = [
                    'amount_minor' => (int) $event->meta['amount'],
                    'reason' => $event->meta['reason'] ?? null,
                    'by' => $event->actor?->name,
                    'at' => $event->occurred_at->toIso8601String(),
                ];
            });

        return $refunds;
    }

    /**
     * @param  list<array{amount_minor: int, reason: string|null, by: string|null, at: string}>  $refunds
     * @return array<string, mixed>
     */
    private function present(Payment $payment, array $refunds): array
    {
        $refundedMinor = $payment->refunded_amount?->amount() ?? 0;

        return [
            'id' => $payment->id,
            'order_code' => $payment->order->code,
            'table' => $payment->order->table?->number,
            'guest_name' => $payment->order->guest_name,
            'voided' => $payment->order->status === OrderStatus::CANCELLED,
            'method' => $payment->method,
            'online' => $payment->gateway !== null,
            'currency' => $payment->order->currency,
            'amount_minor' => $payment->amount->amount(),
            'refunded_minor' => $refundedMinor,
            'refundable_minor' => RefundPayment::isOpenTo($payment->order)
                ? max(0, $payment->amount->amount() - $refundedMinor)
                : 0,
            'taken_by' => $payment->takenBy?->name,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'refunds' => $refunds,
        ];
    }
}
