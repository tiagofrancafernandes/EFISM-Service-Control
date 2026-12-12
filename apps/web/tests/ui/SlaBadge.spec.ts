import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { SlaBadge } from '@saas/ui';
import type { SlaStateName } from '@saas/ui';
import { createTestI18n } from '../helpers';

function render(state: SlaStateName, remainingMinutes: number | null) {
    return mount(SlaBadge, {
        props: { state, remainingMinutes },
        global: { plugins: [createTestI18n()] },
    });
}
describe('SlaBadge', () => {
    it('renders the remaining time for an on-track ticket', () => {
        const wrapper = render('ok', 150);

        expect(wrapper.text()).toBe('On track · 2h 30m left');
        expect(wrapper.attributes('data-sla-state')).toBe('ok');
        expect(wrapper.classes()).toContain('bg-emerald-50');
    });

    it('renders the warning state with warning colors', () => {
        const wrapper = render('warning', 10);

        expect(wrapper.text()).toBe('At risk · 10m left');
        expect(wrapper.classes()).toContain('bg-amber-50');
    });

    it('renders the breached state with the overdue time', () => {
        const wrapper = render('breached', -75);

        expect(wrapper.text()).toBe('Breached · 1h 15m overdue');
        expect(wrapper.classes()).toContain('bg-red-50');
    });

    it('renders the paused state', () => {
        const wrapper = render('paused', 60);

        expect(wrapper.text()).toBe('Paused · 1h left');
        expect(wrapper.classes()).toContain('bg-sky-50');
    });

    it('renders only the label when the state has no time (none, or answered target)', () => {
        expect(render('none', null).text()).toBe('No SLA');
        expect(render('ok', null).text()).toBe('On track');
    });

    it('exposes a status role for assistive technologies', () => {
        expect(render('ok', 5).attributes('role')).toBe('status');
    });
});
