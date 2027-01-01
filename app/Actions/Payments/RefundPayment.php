<?php

namespace App\Actions\Payments;

use App\Enums\Capability;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentManager;
use App\Payments\ValueObjects\Failure;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RefundPayment
{
    /** Kept on the order's audit trail, next to the webhook's own refunds. */
    public const EVENT = 'payment_refunded';

    public function __construct(
        private readonly PaymentManager $payments,
    ) {}

    /**
     * Money goes back once the bill is closed: paid in full, or voided.
     * While a bill is still open, taking less is how to correct it.
     */
    public static function isOpenTo(Order $order): bool
    {
        return $order->is_paid || $order->status === OrderStatus::CANCELLED;
    }

    /**
     * @param  int|null  $alreadyRefundedMinor  what the person saw as already
     *                                          refunded; a second tap, or a colleague's refund in between, no
     *                                          longer matches and is refused instead of paid out twice
     * @return array{
     *     payment: Payment,
     *     failure: Failure|null
     * }
     */
    public function handle(
        Payment $payment,
        Money $amount,
        User $actor,
        ?string $reason = null,
        ?int $alreadyRefundedMinor = null,
    ): array {
        if (! $actor->can(Capability::TAKE_PAYMENT->value)) {
            throw new AuthorizationException(
                __('messages.refund.not_allowed'),
            );
        }

        return DB::transaction(function () use (
            $payment,
            $amount,
            $actor,
            $reason,
            $alreadyRefundedMinor,
        ): array {
            // One refund of a payment at a time, on what it holds now.
            $payment = Payment::query()
                ->with('order')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if (
                $alreadyRefundedMinor !== null
                && $alreadyRefundedMinor !== ($payment->refunded_amount?->amount() ?? 0)
            ) {
                throw ValidationException::withMessages([
                    'payment' => __('messages.refund.changed'),
                ]);
            }

            if ($payment->status !== PaymentStatus::PAID->value) {
                throw ValidationException::withMessages([
                    'payment' => __('messages.refund.only_paid'),
                ]);
            }

            if (! self::isOpenTo($payment->order)) {
                throw ValidationException::withMessages([
                    'payment' => __('messages.refund.bill_open'),
                ]);
            }

            if ($amount->currency() !== $payment->amount->currency()) {
                throw ValidationException::withMessages([
                    'amount' => __('messages.refund.currency'),
                ]);
            }

            if ($amount->amount() <= 0) {
                throw ValidationException::withMessages([
                    'amount' => __('messages.refund.positive'),
                ]);
            }

            $alreadyRefunded = $payment->refunded_amount
                ?? Money::fromMinor(
                    0,
                    $payment->amount->currency(),
                );

            $remaining = $payment->amount->subtract(
                $alreadyRefunded,
            );

            if ($amount->amount() > $remaining->amount()) {
                throw ValidationException::withMessages([
                    'amount' => __('messages.refund.exceeds'),
                ]);
            }

            if ($payment->gateway !== null) {
                $gateway = $this->payments->driver(
                    $payment->gateway,
                );

                $result = $gateway->refund(
                    payment: $payment,
                    amount: $amount,
                );

                if ($result->failed()) {
                    return [
                        'payment' => $payment->fresh(),
                        'failure' => $result->failure,
                    ];
                }
            }

            $refundedAmount = $alreadyRefunded->add($amount);
            $fullyRefunded = $refundedAmount->amount()
                === $payment->amount->amount();

            $payment->update([
                'refunded_amount' => $refundedAmount,
                'refunded_at' => now(),
                'status' => $fullyRefunded
                    ? PaymentStatus::REFUNDED->value
                    : PaymentStatus::PAID->value,
            ]);

            $payment->order->events()->create([
                'from_status' => $payment->order->status->value,
                'to_status' => $payment->order->status->value,
                'actor_id' => $actor->id,
                'actor_kind' => 'staff',
                'occurred_at' => now(),
                'meta' => [
                    'kind' => self::EVENT,
                    'payment_id' => $payment->id,
                    'amount' => $amount->amount(),
                    'reason' => $reason,
                ],
            ]);

            return [
                'payment' => $payment->fresh(),
                'failure' => null,
            ];
        });
    }
}
