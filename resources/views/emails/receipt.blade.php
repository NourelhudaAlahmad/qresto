@php
    $currency = $order->currency ?? $order->restaurant?->currency ?? config('qresto.currency');
    $timezone = $order->restaurant?->timezone ?: config('app.timezone');
    $formatMoney = static fn (int $minor): string =>
        number_format($minor / 100, 2, '.', ',') . ' ' . $currency;

    $payments = $order->payments->filter(
        fn ($payment) => in_array($payment->status, [\App\Enums\PaymentStatus::PAID->value, \App\Enums\PaymentStatus::REFUNDED->value], true)
    );

    $paidMinor = (int) $payments->sum(
        fn ($payment) => $payment->amount->amount()
    );

    $totalMinor = $order->total->amount();
    $refundedMinor = $order->refundedMinor();
    $balanceMinor = max(0, $totalMinor - $paidMinor);
@endphp
<x-mail::message>
# {{ $order->restaurant?->name ?? __('receipts.restaurant') }}

**{{ __('receipts.order') }}:** {{ $order->code }}

**{{ __('receipts.table') }}:** {{ $order->table?->number ?? '-' }}

**{{ __('receipts.date') }}:** {{ $order->created_at?->timezone($timezone)->translatedFormat('d M Y, H:i') }}

## {{ __('receipts.items') }}

<x-mail::table>
| {{ __('receipts.item') }} | {{ __('receipts.qty') }} | {{ __('receipts.amount') }} |
| :--- | ---: | ---: |
@foreach ($order->lines as $line)
| {{ $line->name_snapshot }} | {{ $line->qty }} | {{ $formatMoney($line->line_total->amount()) }} |
@endforeach
</x-mail::table>

**{{ __('receipts.subtotal') }}:** {{ $formatMoney($order->subtotal->amount()) }}

@if ($order->service_amount->amount() > 0)
**{{ __('receipts.service', ['pct' => (float) $order->service_pct]) }}:** {{ $formatMoney($order->service_amount->amount()) }}

@endif
@if ($order->tip_amount->amount() > 0)
**{{ __('receipts.tip') }}:** {{ $formatMoney($order->tip_amount->amount()) }}

@endif
@if ($order->discount_amount->amount() > 0)
**{{ __('receipts.discount') }}:** -{{ $formatMoney($order->discount_amount->amount()) }}

@endif
**{{ __('receipts.total') }}:** {{ $formatMoney($totalMinor) }}

## {{ __('receipts.payments') }}

@forelse ($payments as $payment)
- {{ $payment->method === 'pos' ? __('receipts.pos') : \App\Services\Reports\SalesReport::methodLabel((string) $payment->method) }}: {{ $formatMoney($payment->amount->amount()) }}
@empty
{{ __('receipts.no_payments') }}
@endforelse

**{{ __('receipts.paid') }}:** {{ $formatMoney($paidMinor) }}

@if ($refundedMinor > 0)
**{{ __('receipts.refunded') }}:** {{ $formatMoney($refundedMinor) }}

@endif
**{{ __('receipts.balance') }}:** {{ $formatMoney($balanceMinor) }}

{{ __('receipts.thanks') }}
</x-mail::message>
