import { beforeEach, describe, expect, it } from 'vitest';
import { createPortalApi } from '../../composables/usePortalApi';
import { useHttpClient } from '@saas/ui';
import { jsonResponse, resetSharedState } from '../helpers';
import { CLIENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeTicket, paginated } from '../fixtures';

describe('createPortalApi (contract with the tenant API)', () => {
    beforeEach(() => {
        resetSharedState();
    });

    async function setup() {
        const mock = await signInWithPermissions(['client'], CLIENT_PERMISSIONS, 4);

        return { mock, api: createPortalApi(useHttpClient()) };
    }

    it('creates a ticket with POST /tickets and unwraps the resource', async () => {
        const { mock, api } = await setup();

        mock.on('POST', '/api/tenant/tickets', jsonResponse(201, { data: makeTicket({ id: 12 }) }));

        const ticket = await api.createTicket({ title: 'T', description: 'D', priority: 'low' });

        expect(ticket.id).toBe(12);
        expect(mock.callsTo('POST', '/api/tenant/tickets')[0].body).toEqual({
            title: 'T',
            description: 'D',
            priority: 'low',
        });
    });

    it('lists the active categories, the orders of one ticket and the public FAQ', async () => {
        const { mock, api } = await setup();

        mock.on('GET', '/api/tenant/categories', jsonResponse(200, paginated([])));
        mock.on('GET', '/api/tenant/service-orders', jsonResponse(200, paginated([])));
        mock.on('GET', '/api/tenant/public/faq/articles', jsonResponse(200, paginated([])));
        mock.on('GET', '/api/tenant/public/faq/categories', jsonResponse(200, { data: [] }));
        mock.on('GET', '/api/tenant/public/faq/articles/reset-wifi', jsonResponse(200, { data: { id: 1 } }));

        await api.categories();
        await api.serviceOrders(5);
        await api.faqArticles({ search: 'wifi' });
        await api.faqCategories();

        expect((await api.faqArticle('reset-wifi')).id).toBe(1);
        expect(mock.callsTo('GET', '/api/tenant/categories')[0].url.searchParams.get('is_active')).toBe('1');
        expect(mock.callsTo('GET', '/api/tenant/service-orders')[0].url.searchParams.get('ticket_id')).toBe('5');
        expect(mock.callsTo('GET', '/api/tenant/public/faq/articles')[0].url.searchParams.get('search')).toBe('wifi');
    });

    it('looks a protocol up without sending the bearer token', async () => {
        const { mock, api } = await setup();

        mock.on('POST', '/api/tenant/public/tickets/lookup', jsonResponse(200, { data: { protocol: '2026-000005' } }));

        const result = await api.lookup({ protocol: '2026-000005', email: 'a@b.co' });

        expect(result.protocol).toBe('2026-000005');
        expect(mock.callsTo('POST', '/api/tenant/public/tickets/lookup')[0].body).toEqual({
            protocol: '2026-000005',
            email: 'a@b.co',
        });
    });
});
