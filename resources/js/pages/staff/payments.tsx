import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import { Numeric } from '@/components/numeric';
import { Button } from '@/components/qresto/button';
import { ChipFilter } from '@/components/qresto/chip-filter';
import { EmptyState } from '@/components/qresto/empty-state';
import { Input } from '@/components/qresto/input';
import { Label } from '@/components/qresto/label';
import { ResponsiveOverlay } from '@/components/qresto/responsive-overlay';
import { SearchField } from '@/components/qresto/search-field';
import { showToast } from '@/components/qresto/toast';
import {
    activeLocale,
    amountInput,
    formatMinor,
    parseAmountMinor,
} from '@/lib/formatMoney';
import { fill, useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';
import { failInPlace } from '@/lib/visit-failure';
import { payments as paymentsRoute } from '@/routes/app';
import { refund as refundRoute } from '@/routes/app/payments';

type Refund = {
    amount_minor: number;
    reason: string | null;
    by: string | null;
    at: string;
};

export type SettledPayment = {
    id: number;
    order_code: string;
    table: string | number | null;
    guest_name: string | null;
    voided: boolean;
    method: string;
    /** Taken by card or wallet in the app, so a refund goes back by itself. */
    online: boolean;
    currency: string;
    amount_minor: number;
    refunded_minor: number;
    refundable_minor: number;
    taken_by: string | null;
    paid_at: string | null;
    refunds: Refund[];
};

type Filter = 'all' | 'voided' | 'refunded';

type Props = {
    payments: SettledPayment[];
    filters: { search: string; filter: Filter };
    voidedCount: number;
    previousUrl: string | null;
    nextUrl: string | null;
};

const FILTERS: Filter[] = ['all', 'voided', 'refunded'];

function moment(value: string): string {
    return new Intl.DateTimeFormat(activeLocale(), {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}

function Tag({
    tone,
    children,
}: {
    tone: 'danger' | 'info';
    children: string;
}) {
    return (
        <span
            className={`text-caption inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold ${
                tone === 'danger'
                    ? 'bg-[var(--danger-bg)] text-[var(--danger-fg)]'
                    : 'bg-[var(--info-bg)] text-[var(--info-fg)]'
            }`}
        >
            {children}
        </span>
    );
}

function RefundForm({
    payment,
    onClose,
}: {
    payment: SettledPayment;
    onClose: () => void;
}) {
    const {
        staff: { payments: t },
    } = useI18n();
    const [amount, setAmount] = useState(() =>
        amountInput(payment.refundable_minor),
    );
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const money = (minor: number) => formatMinor(minor, payment.currency);
    const entered = parseAmountMinor(amount);
    const valid = entered !== null && entered <= payment.refundable_minor;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (busy || !valid || reason.trim().length < 3) {
            return;
        }

        setBusy(true);
        setError(null);

        router.post(
            refundRoute.url(payment.id),
            {
                amount_minor: entered,
                refunded_minor: payment.refunded_minor,
                reason: reason.trim(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    showToast({
                        type: 'success',
                        title: fill(t.done, { amount: money(entered) }),
                    });
                    onClose();
                },
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? t.failed),
                ...failInPlace(() => setError(t.failed)),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <div className="flex flex-col gap-1.5">
                <div className="flex items-center justify-between gap-2">
                    <Label htmlFor="refund-amount">{t.amount}</Label>
                    <button
                        type="button"
                        className="text-label min-h-11 font-semibold text-[var(--text-link)] hover:underline"
                        onClick={() =>
                            setAmount(amountInput(payment.refundable_minor))
                        }
                    >
                        {t.whole}
                    </button>
                </div>

                <div className="flex items-center gap-2">
                    <Input
                        id="refund-amount"
                        inputMode="decimal"
                        dir="ltr"
                        className="font-mono"
                        value={amount}
                        disabled={busy}
                        aria-invalid={!valid || undefined}
                        onChange={(event) => setAmount(event.target.value)}
                    />
                    <span className="text-label font-mono text-[var(--text-tertiary)]">
                        {payment.currency}
                    </span>
                </div>

                {!valid && (
                    <p className="text-caption text-[var(--berry-500)]">
                        {t.amount_invalid}{' '}
                        <Numeric>{money(payment.refundable_minor)}</Numeric>
                    </p>
                )}
            </div>

            <div className="flex flex-col gap-1.5">
                <Label htmlFor="refund-reason">{t.reason}</Label>
                <Input
                    id="refund-reason"
                    required
                    minLength={3}
                    maxLength={200}
                    value={reason}
                    placeholder={t.reason_placeholder}
                    disabled={busy}
                    onChange={(event) => setReason(event.target.value)}
                />
            </div>

            <p className="text-caption rounded-[var(--radius-md)] bg-[var(--surface-sunken)] px-3 py-2 text-[var(--text-secondary)]">
                {payment.online ? t.online_note : t.offline_note}
            </p>

            {error && (
                <p role="alert" className="text-body text-[var(--berry-500)]">
                    {error}
                </p>
            )}

            <div className="flex gap-3">
                <Button
                    type="button"
                    variant="outline"
                    className="flex-1"
                    disabled={busy}
                    onClick={onClose}
                >
                    {t.cancel}
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    className="flex-1"
                    loading={busy}
                    disabled={!valid || reason.trim().length < 3}
                >
                    {t.refund} <Numeric>{money(entered ?? 0)}</Numeric>
                </Button>
            </div>
        </form>
    );
}

/**
 * Payments already taken, newest first, and giving them back. A voided
 * order that was paid keeps the guest's money until someone refunds it
 * here, so those are counted at the top.
 */
export default function Payments({
    payments,
    filters,
    voidedCount,
    previousUrl,
    nextUrl,
}: Props) {
    const {
        staff: { payments: t, reports },
    } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [refunding, setRefunding] = useState<SettledPayment | null>(null);

    function load(next: { search?: string; filter?: Filter }) {
        const query = { ...filters, search: search.trim(), ...next };

        router.get(
            paymentsRoute.url(),
            {
                ...(query.search ? { search: query.search } : {}),
                ...(query.filter !== 'all' ? { filter: query.filter } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t.head} />

            <div className="flex flex-col gap-4">
                <div className="flex flex-col gap-3 min-[720px]:flex-row min-[720px]:items-center">
                    <form
                        role="search"
                        className="min-w-0 flex-1"
                        onSubmit={(event) => {
                            event.preventDefault();
                            load({});
                        }}
                    >
                        <SearchField
                            value={search}
                            maxLength={60}
                            placeholder={t.search}
                            aria-label={t.search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </form>

                    <div
                        role="group"
                        aria-label={t.filters}
                        className="flex flex-wrap gap-2"
                    >
                        {FILTERS.map((filter) => (
                            <ChipFilter
                                key={filter}
                                type="segment"
                                active={filters.filter === filter}
                                onClick={() => load({ filter })}
                            >
                                {t[`filter_${filter}`]}
                                {filter === 'voided' &&
                                    voidedCount > 0 &&
                                    ` (${voidedCount})`}
                            </ChipFilter>
                        ))}
                    </div>
                </div>

                {voidedCount > 0 && filters.filter !== 'voided' && (
                    <p className="text-body rounded-[var(--radius-md)] bg-[var(--warning-bg)] px-4 py-3 text-[var(--warning-fg)]">
                        {voidedCount === 1
                            ? t.voided_notice_one
                            : fill(t.voided_notice_other, {
                                  count: voidedCount,
                              })}
                    </p>
                )}

                {payments.length === 0 ? (
                    <EmptyState
                        headline={t.empty}
                        body={
                            filters.search || filters.filter !== 'all'
                                ? t.empty_search
                                : t.empty_body
                        }
                    />
                ) : (
                    <ul className="overflow-hidden rounded-[var(--radius-lg)] border border-[var(--border-subtle)] bg-[var(--surface-card)] shadow-[var(--shadow-rest)]">
                        {payments.map((payment) => (
                            <li
                                key={payment.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-[var(--border-subtle)] p-4 last:border-b-0"
                            >
                                <div className="min-w-0 flex-1 basis-56">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Numeric className="text-body font-semibold">
                                            {payment.order_code}
                                        </Numeric>
                                        {payment.voided && (
                                            <Tag tone="danger">{t.voided}</Tag>
                                        )}
                                        {payment.refunded_minor > 0 && (
                                            <Tag tone="info">
                                                {payment.refunded_minor >=
                                                payment.amount_minor
                                                    ? t.refunded
                                                    : t.partly_refunded}
                                            </Tag>
                                        )}
                                    </div>

                                    <p className="text-caption mt-1 text-[var(--text-secondary)]">
                                        {[
                                            payment.table !== null
                                                ? fill(t.table, {
                                                      table: payment.table,
                                                  })
                                                : t.takeaway,
                                            payment.guest_name,
                                            reports.methods[
                                                payment.method as keyof typeof reports.methods
                                            ] ?? payment.method,
                                            payment.taken_by === null
                                                ? null
                                                : fill(t.taken_by, {
                                                      name: isolate(
                                                          payment.taken_by,
                                                      ),
                                                  }),
                                            payment.paid_at === null
                                                ? null
                                                : moment(payment.paid_at),
                                        ]
                                            .filter((part): part is string =>
                                                Boolean(part),
                                            )
                                            .map((part) => isolate(part))
                                            .join(' · ')}
                                    </p>

                                    {payment.refunds.length > 0 && (
                                        <ul
                                            aria-label={t.history}
                                            className="text-caption mt-2 flex flex-col gap-1 text-[var(--text-tertiary)]"
                                        >
                                            {payment.refunds.map(
                                                (refund, index) => (
                                                    <li key={index}>
                                                        {[
                                                            fill(
                                                                t.refunded_amount,
                                                                {
                                                                    amount: formatMinor(
                                                                        refund.amount_minor,
                                                                        payment.currency,
                                                                    ),
                                                                },
                                                            ),
                                                            refund.reason,
                                                            refund.by,
                                                            moment(refund.at),
                                                        ]
                                                            .filter(
                                                                (
                                                                    part,
                                                                ): part is string =>
                                                                    Boolean(
                                                                        part,
                                                                    ),
                                                            )
                                                            .map((part) =>
                                                                isolate(part),
                                                            )
                                                            .join(' · ')}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}
                                </div>

                                <Numeric className="text-title-3 font-medium">
                                    {formatMinor(
                                        payment.amount_minor,
                                        payment.currency,
                                    )}
                                </Numeric>

                                {payment.refundable_minor > 0 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        aria-label={fill(t.refund_aria, {
                                            code: payment.order_code,
                                        })}
                                        onClick={() => setRefunding(payment)}
                                    >
                                        {t.refund}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {(previousUrl || nextUrl) && (
                    <nav
                        aria-label={t.pages}
                        className="flex justify-between gap-3"
                    >
                        {previousUrl ? (
                            <Button asChild variant="outline">
                                <Link href={previousUrl}>{t.previous}</Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        {nextUrl && (
                            <Button asChild variant="outline">
                                <Link href={nextUrl}>{t.next}</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>

            {refunding && (
                <ResponsiveOverlay
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setRefunding(null);
                        }
                    }}
                    title={fill(t.refund_title, {
                        code: isolate(refunding.order_code),
                    })}
                >
                    <RefundForm
                        key={refunding.id}
                        payment={refunding}
                        onClose={() => setRefunding(null)}
                    />
                </ResponsiveOverlay>
            )}
        </>
    );
}
