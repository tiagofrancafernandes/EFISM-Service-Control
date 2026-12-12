import { describe, expect, it } from 'vitest';
import { describeSla, formatSlaDuration } from '../formatSla';

describe('formatSlaDuration', () => {
    it('formats minutes only, hours only and mixed values', () => {
        expect(formatSlaDuration(0)).toBe('0m');
        expect(formatSlaDuration(59)).toBe('59m');
        expect(formatSlaDuration(60)).toBe('1h');
        expect(formatSlaDuration(61)).toBe('1h 1m');
        expect(formatSlaDuration(150)).toBe('2h 30m');
    });

    it('always formats the absolute value', () => {
        expect(formatSlaDuration(-90)).toBe('1h 30m');
    });
});

describe('describeSla', () => {
    it('shows no time for the none state, even with a stray value', () => {
        expect(describeSla('none', 30)).toMatchObject({ time: null, variant: 'neutral', isOverdue: false });
    });

    it('shows the remaining time for ok and warning', () => {
        expect(describeSla('ok', 120)).toMatchObject({ labelKey: 'sla.state.ok', time: '2h', variant: 'success' });
        expect(describeSla('warning', 15)).toMatchObject({ time: '15m', variant: 'warning', isOverdue: false });
    });

    it('treats exactly zero remaining minutes as still running (boundary)', () => {
        expect(describeSla('warning', 0)).toMatchObject({ time: '0m', isOverdue: false });
    });

    it('reports how long a breached target is overdue', () => {
        expect(describeSla('breached', -45)).toMatchObject({ time: '45m', isOverdue: true, variant: 'danger' });
    });

    it('does not claim an overdue time for a breached state without remaining minutes', () => {
        expect(describeSla('breached', null)).toMatchObject({ time: null, isOverdue: false });
    });

    it('breached with a non-negative value (e.g. first response missed, resolution still open) is not overdue', () => {
        expect(describeSla('breached', 30)).toMatchObject({ time: '30m', isOverdue: false });
    });

    it('keeps the paused state informative and hides negative values', () => {
        expect(describeSla('paused', 240)).toMatchObject({ time: '4h', variant: 'info' });
        expect(describeSla('paused', -5)).toMatchObject({ time: null });
        expect(describeSla('paused', null)).toMatchObject({ time: null });
    });
});
