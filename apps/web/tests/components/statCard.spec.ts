import { describe, expect, it } from 'vitest';
import StatCard from '../../components/dashboard/StatCard.vue';
import { mountWithApp } from '../helpers';

describe('StatCard', () => {
    it('renders the value, a dash for unknown and a skeleton while loading', () => {
        const base = { label: 'Open', icon: 'tabler:ticket', to: '/agent/tickets?status=open' };

        expect(
            mountWithApp(StatCard, { props: { ...base, value: 9 } })
                .get('[data-test="stat-value"]')
                .text()
        ).toBe('9');
        expect(
            mountWithApp(StatCard, { props: { ...base, value: 0 } })
                .get('[data-test="stat-value"]')
                .text()
        ).toBe('0');
        expect(
            mountWithApp(StatCard, { props: { ...base, value: null } })
                .get('[data-test="stat-value"]')
                .text()
        ).toBe('—');

        const loading = mountWithApp(StatCard, { props: { ...base, value: null, isLoading: true } });

        expect(loading.find('[data-test="stat-skeleton"]').exists()).toBe(true);
        expect(loading.find('[data-test="stat-value"]').exists()).toBe(false);
        expect(loading.html()).toContain('/agent/tickets?status=open');
    });
});
