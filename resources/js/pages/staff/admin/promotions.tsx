import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import { Numeric } from '@/components/numeric';
import { Button } from '@/components/qresto/button';
import { ChipFilter } from '@/components/qresto/chip-filter';
import { Drawer } from '@/components/qresto/drawer';
import { EmptyState } from '@/components/qresto/empty-state';
import { Input } from '@/components/qresto/input';
import { Label } from '@/components/qresto/label';
import { ResponsiveOverlay } from '@/components/qresto/responsive-overlay';
import { showToast } from '@/components/qresto/toast';
import {
    activeLocale,
    formatMinor,
    formatPercent,
    parseAmountMinor,
} from '@/lib/formatMoney';
import { fill, useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';
import { failInPlace } from '@/lib/visit-failure';
import {
    destroy as destroyPromotion,
    end as endPromotion,
    store as storePromotion,
    update as updatePromotion,
} from '@/routes/app/promotions';

type Kind = 'percent' | 'amount';

export type Promotion = {
    id: number;
    code: string;
    kind: Kind;
    value: string;
    /** "2026-11-20T18:00" in the restaurant's own time. */
    starts_at: string | null;
    ends_at: string | null;
    max_uses: number | null;
    uses: number;
    state: 'active' | 'scheduled' | 'ended' | 'used_up';
};

type Props = {
    promotions: Promotion[];
    currency: string;
    timezone: string;
};

const STATE_CLASS: Record<Promotion['state'], string> = {
    active: 'bg-[var(--success-bg)] text-[var(--success-fg)]',
    scheduled: 'bg-[var(--info-bg)] text-[var(--info-fg)]',
    ended: 'bg-[var(--surface-sunken)] text-[var(--text-secondary)]',
    used_up: 'bg-[var(--surface-sunken)] text-[var(--text-secondary)]',
};

/** The restaurant's wall-clock time as typed, never shifted to the browser's. */
function localMoment(value: string): string {
    return new Intl.DateTimeFormat(activeLocale(), {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'UTC',
    }).format(new Date(`${value}:00Z`));
}

function Field({
    id,
    label,
    hint,
    error,
    children,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && (
                <span className="text-caption text-[var(--text-tertiary)]">
                    {hint}
                </span>
            )}
            {error && (
                <span
                    role="alert"
                    className="text-caption text-[var(--berry-500)]"
                >
                    {error}
                </span>
            )}
        </div>
    );
}

function PromotionDrawer({
    promotion,
    currency,
    timezone,
    onClose,
}: {
    promotion: Promotion | null;
    currency: string;
    timezone: string;
    onClose: () => void;
}) {
    const {
        staff: { promotions: t },
    } = useI18n();
    const [form, setForm] = useState({
        code: promotion?.code ?? '',
        kind: promotion?.kind ?? ('percent' as Kind),
        value: promotion ? String(Number(promotion.value)) : '',
        starts_at: promotion?.starts_at ?? '',
        ends_at: promotion?.ends_at ?? '',
        max_uses: promotion?.max_uses?.toString() ?? '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const set = (field: keyof typeof form, value: string) =>
        setForm((current) => ({ ...current, [field]: value }));
    const codeLocked = (promotion?.uses ?? 0) > 0;
    const code = form.code.trim().toUpperCase();

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (busy) {
            return;
        }

        setBusy(true);

        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                showToast({
                    type: 'success',
                    title: fill(promotion ? t.saved : t.created, { code }),
                });
                onClose();
            },
            onError: setErrors,
            ...failInPlace(() => showToast({ type: 'error', title: t.failed })),
            onFinish: () => setBusy(false),
        };
        const data = {
            ...form,
            starts_at: form.starts_at || null,
            ends_at: form.ends_at || null,
            max_uses: form.max_uses || null,
        };

        if (promotion) {
            router.patch(updatePromotion.url(promotion.id), data, options);
        } else {
            router.post(storePromotion.url(), data, options);
        }
    }

    return (
        <Drawer
            open
            onOpenChange={(open) => {
                if (!open && !busy) {
                    onClose();
                }
            }}
            title={
                promotion
                    ? fill(t.edit_title, { code: isolate(promotion.code) })
                    : t.new_title
            }
            footer={
                <>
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
                        form="promotion-form"
                        variant="primary"
                        className="flex-1"
                        loading={busy}
                    >
                        {t.save}
                    </Button>
                </>
            }
        >
            <form
                id="promotion-form"
                noValidate
                onSubmit={save}
                className="flex flex-col gap-4"
            >
                <Field
                    id="promo-code"
                    label={t.code}
                    hint={codeLocked ? t.code_locked : t.code_hint}
                    error={errors.code}
                >
                    <Input
                        id="promo-code"
                        dir="ltr"
                        autoComplete="off"
                        className="font-mono uppercase"
                        maxLength={30}
                        value={form.code}
                        readOnly={codeLocked}
                        onChange={(event) => set('code', event.target.value)}
                    />
                </Field>

                <div className="flex flex-col gap-1.5">
                    <span
                        id="promo-kind"
                        className="text-label font-medium text-[var(--text-primary)]"
                    >
                        {t.kind}
                    </span>
                    <div
                        role="group"
                        aria-labelledby="promo-kind"
                        className="flex gap-2"
                    >
                        <ChipFilter
                            type="segment"
                            active={form.kind === 'percent'}
                            onClick={() => set('kind', 'percent')}
                        >
                            {t.percent}
                        </ChipFilter>
                        <ChipFilter
                            type="segment"
                            active={form.kind === 'amount'}
                            onClick={() => set('kind', 'amount')}
                        >
                            {t.fixed}
                        </ChipFilter>
                    </div>
                </div>

                <Field
                    id="promo-value"
                    label={
                        form.kind === 'percent'
                            ? t.value_percent
                            : fill(t.value_amount, { currency })
                    }
                    error={errors.value}
                >
                    <Input
                        id="promo-value"
                        dir="ltr"
                        inputMode="decimal"
                        className="font-mono"
                        placeholder="10"
                        value={form.value}
                        onChange={(event) => set('value', event.target.value)}
                    />
                </Field>

                <div className="flex flex-col gap-3">
                    <Field
                        id="promo-starts"
                        label={t.starts}
                        error={errors.starts_at}
                    >
                        <Input
                            id="promo-starts"
                            type="datetime-local"
                            value={form.starts_at}
                            onChange={(event) =>
                                set('starts_at', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="promo-ends"
                        label={t.ends}
                        hint={fill(t.dates_hint, {
                            timezone: isolate(timezone),
                        })}
                        error={errors.ends_at}
                    >
                        <Input
                            id="promo-ends"
                            type="datetime-local"
                            value={form.ends_at}
                            onChange={(event) =>
                                set('ends_at', event.target.value)
                            }
                        />
                    </Field>
                </div>

                <Field
                    id="promo-max"
                    label={t.max_uses}
                    hint={t.max_uses_hint}
                    error={errors.max_uses}
                >
                    <Input
                        id="promo-max"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        className="font-mono"
                        value={form.max_uses}
                        onChange={(event) =>
                            set('max_uses', event.target.value)
                        }
                    />
                </Field>
            </form>
        </Drawer>
    );
}

/** Promo codes: what each gives, when it runs and how often it was used. */
export default function Promotions({ promotions, currency, timezone }: Props) {
    const {
        staff: { promotions: t },
    } = useI18n();
    const [editing, setEditing] = useState<Promotion | 'new' | null>(null);
    const [confirm, setConfirm] = useState<{
        kind: 'end' | 'delete';
        promotion: Promotion;
    } | null>(null);
    const [busy, setBusy] = useState(false);

    function value(promotion: Promotion): string {
        return promotion.kind === 'percent'
            ? `${formatPercent(promotion.value)}%`
            : formatMinor(parseAmountMinor(promotion.value) ?? 0, currency);
    }

    function uses({ uses: count, max_uses: max }: Promotion): string {
        if (max !== null) {
            return fill(t.uses_of, { uses: count, max });
        }

        return count === 1
            ? t.used_once
            : fill(t.uses_unlimited, { uses: count });
    }

    function runConfirmed() {
        if (!confirm || busy) {
            return;
        }

        const { kind, promotion } = confirm;

        setBusy(true);

        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () =>
                showToast({
                    type: 'success',
                    title: fill(kind === 'end' ? t.ended : t.deleted, {
                        code: promotion.code,
                    }),
                }),
            onError: (errors: Record<string, string>) =>
                showToast({
                    type: 'error',
                    title: t.failed,
                    description: Object.values(errors)[0],
                }),
            ...failInPlace(() => showToast({ type: 'error', title: t.failed })),
            onFinish: () => {
                setBusy(false);
                setConfirm(null);
            },
        };

        if (kind === 'end') {
            router.post(endPromotion.url(promotion.id), {}, options);
        } else {
            router.delete(destroyPromotion.url(promotion.id), options);
        }
    }

    const addButton = (
        <Button
            type="button"
            variant="primary"
            onClick={() => setEditing('new')}
        >
            <Plus className="size-4" aria-hidden />
            {t.add}
        </Button>
    );

    return (
        <>
            <Head title={t.head} />

            <div className="flex flex-col gap-4">
                <div className="flex justify-end">{addButton}</div>

                {promotions.length === 0 ? (
                    <EmptyState headline={t.empty} body={t.empty_body} />
                ) : (
                    <ul className="overflow-hidden rounded-[var(--radius-lg)] border border-[var(--border-subtle)] bg-[var(--surface-card)] shadow-[var(--shadow-rest)]">
                        {promotions.map((promotion) => (
                            <li
                                key={promotion.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-[var(--border-subtle)] p-4 last:border-b-0"
                            >
                                <div className="min-w-0 flex-1 basis-64">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Numeric className="text-body font-semibold">
                                            {promotion.code}
                                        </Numeric>
                                        <span
                                            className={`text-caption inline-flex items-center rounded-full px-2.5 py-0.5 font-semibold ${STATE_CLASS[promotion.state]}`}
                                        >
                                            {t[`state_${promotion.state}`]}
                                        </span>
                                    </div>
                                    <p className="text-body mt-1">
                                        {fill(t.off, {
                                            value: value(promotion),
                                        })}
                                    </p>
                                    <p className="text-caption mt-1 text-[var(--text-secondary)]">
                                        {[
                                            uses(promotion),
                                            promotion.starts_at === null
                                                ? null
                                                : fill(t.from_date, {
                                                      date: localMoment(
                                                          promotion.starts_at,
                                                      ),
                                                  }),
                                            promotion.ends_at
                                                ? fill(t.until_date, {
                                                      date: localMoment(
                                                          promotion.ends_at,
                                                      ),
                                                  })
                                                : t.always,
                                        ]
                                            .filter((part) => part !== null)
                                            .map((part) => isolate(part))
                                            .join(' · ')}
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        aria-label={fill(t.edit_aria, {
                                            code: promotion.code,
                                        })}
                                        onClick={() => setEditing(promotion)}
                                    >
                                        {t.edit}
                                    </Button>

                                    {promotion.state !== 'ended' &&
                                        promotion.uses > 0 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                aria-label={fill(t.end_aria, {
                                                    code: promotion.code,
                                                })}
                                                onClick={() =>
                                                    setConfirm({
                                                        kind: 'end',
                                                        promotion,
                                                    })
                                                }
                                            >
                                                {t.end}
                                            </Button>
                                        )}

                                    {promotion.uses === 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            aria-label={fill(t.delete_aria, {
                                                code: promotion.code,
                                            })}
                                            onClick={() =>
                                                setConfirm({
                                                    kind: 'delete',
                                                    promotion,
                                                })
                                            }
                                        >
                                            {t.delete}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {editing && (
                <PromotionDrawer
                    key={editing === 'new' ? 'new' : editing.id}
                    promotion={editing === 'new' ? null : editing}
                    currency={currency}
                    timezone={timezone}
                    onClose={() => setEditing(null)}
                />
            )}

            {confirm && (
                <ResponsiveOverlay
                    open
                    onOpenChange={(open) => {
                        if (!open && !busy) {
                            setConfirm(null);
                        }
                    }}
                    title={fill(
                        confirm.kind === 'end' ? t.end_title : t.delete_title,
                        { code: isolate(confirm.promotion.code) },
                    )}
                    description={
                        confirm.kind === 'end' ? t.end_body : t.delete_body
                    }
                >
                    <div className="flex gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            className="flex-1"
                            disabled={busy}
                            onClick={() => setConfirm(null)}
                        >
                            {t.cancel}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            className="flex-1"
                            loading={busy}
                            onClick={runConfirmed}
                        >
                            {confirm.kind === 'end' ? t.end : t.delete}
                        </Button>
                    </div>
                </ResponsiveOverlay>
            )}
        </>
    );
}
