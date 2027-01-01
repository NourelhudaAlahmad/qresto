import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import Payments from '@/pages/staff/payments';
import type { SettledPayment } from '@/pages/staff/payments';
import { expectNoCriticalA11y } from '@/tests/a11y';

const post = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: 'a',
    router: { get: vi.fn(), post: (...args: unknown[]) => post(...args) },
}));

const payment: SettledPayment = {
    id: 7,
    order_code: '#A-1041',
    table: '07',
    guest_name: 'Yara',
    voided: false,
    method: 'card',
    online: true,
    currency: 'USD',
    amount_minor: 5000,
    refunded_minor: 1000,
    refundable_minor: 4000,
    taken_by: null,
    paid_at: '2026-11-20T18:00:00+00:00',
    refunds: [],
};

function open(overrides: Partial<SettledPayment> = {}) {
    render(
        <Payments
            payments={[{ ...payment, ...overrides }]}
            filters={{ search: '', filter: 'all' }}
            voidedCount={0}
            previousUrl={null}
            nextUrl={null}
        />,
    );
}

beforeEach(() => {
    post.mockReset();
});
afterEach(cleanup);

describe('Payments', () => {
    it('refunds what is left, with the reason and what was already refunded', async () => {
        open();
        fireEvent.click(screen.getByRole('button', { name: /#A-1041/ }));

        const confirm = screen.getByRole('button', { name: /\$40\.00/ });

        expect(confirm).toBeDisabled();

        fireEvent.change(screen.getByLabelText('Reason'), {
            target: { value: 'dish sent back' },
        });
        await expectNoCriticalA11y(document.body);
        fireEvent.click(confirm);

        expect(post).toHaveBeenCalledWith(
            '/app/payments/7/refund',
            {
                amount_minor: 4000,
                refunded_minor: 1000,
                reason: 'dish sent back',
            },
            expect.anything(),
        );
    });

    it('will not send more than is left', () => {
        open();
        fireEvent.click(screen.getByRole('button', { name: /#A-1041/ }));
        fireEvent.change(screen.getByLabelText('Reason'), {
            target: { value: 'dish sent back' },
        });
        fireEvent.change(screen.getByLabelText('Amount to refund'), {
            target: { value: '40.01' },
        });

        expect(screen.getByRole('button', { name: /\$40\.01/ })).toBeDisabled();
    });

    it('offers no refund when nothing is left', () => {
        open({ refunded_minor: 5000, refundable_minor: 0 });

        expect(screen.queryByRole('button', { name: /#A-1041/ })).toBeNull();
    });
});
