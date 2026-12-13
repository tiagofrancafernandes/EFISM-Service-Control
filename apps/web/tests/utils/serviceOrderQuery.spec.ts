import { describe, expect, it } from 'vitest';
import {
    buildServiceOrderQuery,
    emptyServiceOrderFilters,
    hasActiveServiceOrderFilters,
    serviceOrderStateFromRoute,
    serviceOrderStateToRoute,
} from '../../utils/serviceOrderQuery';

describe('service order query helpers', () => {
    it('omits empty filters and always sends pagination', () => {
        expect(buildServiceOrderQuery(emptyServiceOrderFilters(), 1)).toEqual({ page: 1, per_page: 15 });
    });

    it('sends trimmed search, status and numeric technician', () => {
        const query = buildServiceOrderQuery({ search: '  router ', status: 'scheduled', technicianId: '7' }, 2, 10);

        expect(query).toEqual({ page: 2, per_page: 10, search: 'router', status: 'scheduled', technician_id: 7 });
    });

    it('ignores a technician id that is not numeric', () => {
        expect(buildServiceOrderQuery({ ...emptyServiceOrderFilters(), technicianId: 'abc' }, 1)).not.toHaveProperty(
            'technician_id'
        );
    });

    it('restores state from the URL and falls back to page 1 on garbage', () => {
        const restored = serviceOrderStateFromRoute({ status: 'pending', technician: '4', search: 'x', page: '3' });

        expect(restored).toEqual({ filters: { search: 'x', status: 'pending', technicianId: '4' }, page: 3 });
        expect(serviceOrderStateFromRoute({ page: 'abc' }).page).toBe(1);
        expect(serviceOrderStateFromRoute({ page: '-2' }).page).toBe(1);
        expect(serviceOrderStateFromRoute({ status: ['pending', 'x'] }).filters.status).toBe('pending');
    });

    it('writes only active filters and pages above 1 to the URL', () => {
        expect(serviceOrderStateToRoute(emptyServiceOrderFilters(), 1)).toEqual({});
        expect(serviceOrderStateToRoute({ search: ' a ', status: 'pending', technicianId: '2' }, 3)).toEqual({
            search: 'a',
            status: 'pending',
            technician: '2',
            page: '3',
        });
    });

    it('detects active filters', () => {
        expect(hasActiveServiceOrderFilters(emptyServiceOrderFilters())).toBe(false);
        expect(hasActiveServiceOrderFilters({ ...emptyServiceOrderFilters(), search: '  ' })).toBe(false);
        expect(hasActiveServiceOrderFilters({ ...emptyServiceOrderFilters(), status: 'pending' })).toBe(true);
    });
});
