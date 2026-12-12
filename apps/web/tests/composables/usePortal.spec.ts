import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick } from 'vue';
import { HttpError, useSubscription } from '@saas/ui';
import { useNewTicket, type NewTicketApi } from '../../composables/usePortalNewTicket';
import { usePortalTicket } from '../../composables/usePortalTicket';
import { usePortalFaq } from '../../composables/usePortalFaq';
import { useProtocolLookup, validateLookup } from '../../composables/useProtocolLookup';
import { resetSharedState } from '../helpers';
import { CLIENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeOrder, makeTicket, paginated } from '../fixtures';

function makeNewTicketApi(overrides: Partial<NewTicketApi> = {}): NewTicketApi {
    return {
        createTicket: vi.fn().mockResolvedValue(makeTicket({ id: 77 })),
        uploadAttachment: vi.fn().mockResolvedValue({}),
        categories: vi.fn().mockResolvedValue(paginated([{ id: 2, name: 'Network' }])),
        faqArticles: vi.fn().mockResolvedValue(paginated([])),
        ...overrides,
    } as NewTicketApi;
}

function setup(api: NewTicketApi) {
    const scope = effectScope();
    const state = scope.run(() => useNewTicket(api))!;

    return { state, scope };
}

function fill(state: ReturnType<typeof useNewTicket>) {
    state.form.value.title = 'Wifi down';
    state.form.value.description = 'No connection since morning';
}

const pdf = () => new File(['x'], 'doc.pdf', { type: 'application/pdf' });

describe('useNewTicket', () => {
    beforeEach(async () => {
        resetSharedState();
        await signInWithPermissions(['client'], CLIENT_PERMISSIONS, 4);
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('creates the ticket with trimmed fields and uploads every attachment to it', async () => {
        const api = makeNewTicketApi();
        const { state } = setup(api);

        state.form.value.title = '  Wifi down ';
        state.form.value.description = ' No connection ';
        state.form.value.categoryId = '2';
        state.form.value.priority = 'high';
        state.addFiles([pdf(), pdf()]);

        const result = await state.submit();

        expect(api.createTicket).toHaveBeenCalledWith({
            title: 'Wifi down',
            description: 'No connection',
            priority: 'high',
            category_id: 2,
        });
        expect(api.uploadAttachment).toHaveBeenCalledTimes(2);
        expect(api.uploadAttachment).toHaveBeenCalledWith(77, expect.any(File));
        expect(result?.ticket.id).toBe(77);
        expect(result?.failedFiles).toEqual([]);
    });

    it('omits the category when none is selected', async () => {
        const api = makeNewTicketApi();
        const { state } = setup(api);

        fill(state);
        await state.submit();

        expect(vi.mocked(api.createTicket).mock.calls[0][0]).not.toHaveProperty('category_id');
    });

    it('validates required fields and sizes without calling the API', async () => {
        const api = makeNewTicketApi();
        const { state } = setup(api);

        expect(await state.submit()).toBeNull();
        expect(state.errors.value.title).toBe('portal.validation.titleRequired');
        expect(state.errors.value.description).toBe('portal.validation.descriptionRequired');

        state.form.value.title = 'x'.repeat(256);
        state.form.value.description = 'y'.repeat(20001);
        await state.submit();

        expect(state.errors.value.title).toBe('portal.validation.titleTooLong');
        expect(state.errors.value.description).toBe('portal.validation.descriptionTooLong');
        expect(api.createTicket).not.toHaveBeenCalled();
    });

    it('rejects files with a disallowed type and keeps at most five files', () => {
        const { state } = setup(makeNewTicketApi());

        state.addFiles([new File(['x'], 'run.exe', { type: 'application/x-msdownload' })]);

        expect(state.errors.value.files).toBe('portal.validation.fileType');

        state.removeFile(0);
        state.addFiles(Array.from({ length: 8 }, pdf));

        expect(state.files.value).toHaveLength(5);
    });

    it('does nothing when the session cannot create tickets or the workspace is read-only', async () => {
        const api = makeNewTicketApi();
        const { state } = setup(api);

        fill(state);
        useSubscription().setReadOnly(true);

        expect(await state.submit()).toBeNull();
        expect(api.createTicket).not.toHaveBeenCalled();
    });

    it('keeps the ticket and reports the files that failed to upload', async () => {
        const upload = vi.fn().mockRejectedValueOnce(new Error('boom')).mockResolvedValue({});
        const { state } = setup(makeNewTicketApi({ uploadAttachment: upload }));

        fill(state);
        state.addFiles([new File(['x'], 'a.pdf', { type: 'application/pdf' }), pdf()]);

        const result = await state.submit();

        expect(result?.ticket.id).toBe(77);
        expect(result?.failedFiles).toEqual(['a.pdf']);
    });

    it('maps a 422 to field errors and a 403 (client without customer) to a forbidden error', async () => {
        const createTicket = vi
            .fn()
            .mockRejectedValueOnce(new HttpError(422, 'Invalid', null, { errors: { title: ['Bad title'] } }))
            .mockRejectedValueOnce(new HttpError(403, 'Your account is not linked to a customer.', null, {}));
        const { state } = setup(makeNewTicketApi({ createTicket }));

        fill(state);

        expect(await state.submit()).toBeNull();
        expect(state.errors.value.title).toBe('Bad title');
        expect(state.submitError.value?.kind).toBe('validation');

        expect(await state.submit()).toBeNull();
        expect(state.submitError.value?.kind).toBe('forbidden');
    });

    it('maps a network failure', async () => {
        const { state } = setup(
            makeNewTicketApi({ createTicket: vi.fn().mockRejectedValue(new TypeError('offline')) })
        );

        fill(state);
        await state.submit();

        expect(state.submitError.value?.kind).toBe('network');
    });

    it('loads categories and degrades to an empty list when they fail', async () => {
        const ok = setup(makeNewTicketApi()).state;
        const failing = setup(makeNewTicketApi({ categories: vi.fn().mockRejectedValue(new Error('x')) })).state;

        await ok.loadCategories();
        await failing.loadCategories();

        expect(ok.categories.value).toHaveLength(1);
        expect(failing.categories.value).toEqual([]);
    });

    it('suggests FAQ articles after a debounce and only for titles with 3+ characters', async () => {
        vi.useFakeTimers();

        const faqArticles = vi.fn().mockResolvedValue(paginated([{ id: 1, title: 'Reset wifi', slug: 'reset-wifi' }]));
        const { state } = setup(makeNewTicketApi({ faqArticles }));

        state.form.value.title = 'wi';
        await nextTick();
        vi.advanceTimersByTime(1000);

        expect(faqArticles).not.toHaveBeenCalled();

        state.form.value.title = 'wifi';
        await nextTick();
        vi.advanceTimersByTime(399);

        expect(faqArticles).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(2);

        expect(faqArticles).toHaveBeenCalledWith({ search: 'wifi', per_page: 4 });
        expect(state.suggestions.value).toHaveLength(1);

        state.form.value.title = 'w';
        await nextTick();

        expect(state.suggestions.value).toEqual([]);
    });

    it('ignores FAQ failures', async () => {
        vi.useFakeTimers();

        const { state } = setup(makeNewTicketApi({ faqArticles: vi.fn().mockRejectedValue(new Error('x')) }));

        state.form.value.title = 'wifi';
        await nextTick();
        await vi.advanceTimersByTimeAsync(500);

        expect(state.suggestions.value).toEqual([]);
    });

    it('asks for confirmation when suggestions exist and only then creates the ticket', async () => {
        vi.useFakeTimers();

        const api = makeNewTicketApi({
            faqArticles: vi.fn().mockResolvedValue(paginated([{ id: 1, title: 'Reset wifi', slug: 'reset-wifi' }])),
        });
        const { state } = setup(api);

        state.form.value.description = 'No connection';
        state.form.value.title = 'Wifi down';
        await nextTick();
        await vi.advanceTimersByTimeAsync(500);

        expect(await state.submit()).toBeNull();
        expect(state.isReviewingSuggestions.value).toBe(true);
        expect(api.createTicket).not.toHaveBeenCalled();

        const result = await state.confirmSubmit();

        expect(result?.ticket.id).toBe(77);
        expect(state.isReviewingSuggestions.value).toBe(false);
    });
});

describe('usePortalTicket', () => {
    it('loads the ticket and derives the progress from its service orders', async () => {
        const api = {
            get: vi.fn().mockResolvedValue(makeTicket({ status: 'in_progress' })),
            serviceOrders: vi.fn().mockResolvedValue({ data: [makeOrder({ status: 'in_progress' })] }),
        };
        const detail = usePortalTicket(api, 5);

        await detail.load();

        expect(api.serviceOrders).toHaveBeenCalledWith(5);
        expect(detail.progress.value?.currentStep).toBe('technician');
        expect(detail.isClosed.value).toBe(false);
    });

    it('still shows the ticket when the service orders cannot be loaded', async () => {
        const api = {
            get: vi.fn().mockResolvedValue(makeTicket({ status: 'closed' })),
            serviceOrders: vi.fn().mockRejectedValue(new HttpError(403, 'No', null, {})),
        };
        const detail = usePortalTicket(api, 5);

        await detail.load();

        expect(detail.ticket.value?.id).toBe(5);
        expect(detail.orders.value).toEqual([]);
        expect(detail.isClosed.value).toBe(true);
        expect(detail.progress.value?.currentStep).toBe('completed');
    });

    it.each([
        [403, 'forbidden'],
        [404, 'notFound'],
        [401, 'unauthorized'],
    ])('maps %s on someone else ticket to %s and loads nothing else', async (status, kind) => {
        const api = {
            get: vi.fn().mockRejectedValue(new HttpError(status, 'No', null, {})),
            serviceOrders: vi.fn(),
        };
        const detail = usePortalTicket(api, 99);

        await detail.load();

        expect(detail.ticket.value).toBeNull();
        expect(detail.loadError.value?.kind).toBe(kind);
        expect(detail.progress.value).toBeNull();
        expect(api.serviceOrders).not.toHaveBeenCalled();
    });

    it('maps a network error', async () => {
        const detail = usePortalTicket(
            { get: vi.fn().mockRejectedValue(new TypeError('offline')), serviceOrders: vi.fn() },
            5
        );

        await detail.load();

        expect(detail.loadError.value?.kind).toBe('network');
    });
});

describe('useProtocolLookup', () => {
    const publicTicket = { protocol: '2026-000005', status: 'open', timeline: [] } as never;

    it('validates the protocol and the proof before calling the API', async () => {
        const api = { lookup: vi.fn() };
        const lookup = useProtocolLookup(api);

        expect(await lookup.search()).toBe(false);
        expect(lookup.errors.value.protocol).toBe('portal.validation.protocolRequired');
        expect(lookup.errors.value.email).toBe('validation.required');

        lookup.protocol.value = '2026-000005';
        lookup.email.value = 'not-an-email';
        await lookup.search();

        expect(lookup.errors.value.email).toBe('validation.email');

        lookup.proof.value = 'token';
        await lookup.search();

        expect(lookup.errors.value.token).toBe('portal.validation.tokenRequired');
        expect(api.lookup).not.toHaveBeenCalled();
    });

    it('sends the protocol with the e-mail, prefilled from the session', async () => {
        const api = { lookup: vi.fn().mockResolvedValue(publicTicket) };
        const lookup = useProtocolLookup(api, 'jane@mail.com');

        lookup.protocol.value = ' 2026-000005 ';

        expect(await lookup.search()).toBe(true);
        expect(api.lookup).toHaveBeenCalledWith({ protocol: '2026-000005', email: 'jane@mail.com' });
        expect(lookup.result.value).toEqual(publicTicket);
    });

    it('sends the token instead of the e-mail when chosen', async () => {
        const api = { lookup: vi.fn().mockResolvedValue(publicTicket) };
        const lookup = useProtocolLookup(api, 'jane@mail.com');

        lookup.protocol.value = '2026-000005';
        lookup.proof.value = 'token';
        lookup.token.value = 'abc123';
        await lookup.search();

        expect(api.lookup).toHaveBeenCalledWith({ protocol: '2026-000005', token: 'abc123' });
    });

    it('reports a not found / validation / network failure and clears an older result', async () => {
        const api = {
            lookup: vi
                .fn()
                .mockResolvedValueOnce(publicTicket)
                .mockRejectedValueOnce(new HttpError(404, 'Ticket not found.', 'TICKET_NOT_FOUND', {}))
                .mockRejectedValueOnce(new HttpError(422, 'Invalid', null, { errors: { email: ['Bad'] } }))
                .mockRejectedValueOnce(new TypeError('offline')),
        };
        const lookup = useProtocolLookup(api, 'jane@mail.com');

        lookup.protocol.value = '2026-000005';

        await lookup.search();
        await lookup.search();

        expect(lookup.result.value).toBeNull();
        expect(lookup.error.value?.kind).toBe('notFound');

        await lookup.search();

        expect(lookup.error.value?.kind).toBe('validation');

        await lookup.search();

        expect(lookup.error.value?.kind).toBe('network');
    });

    it('validateLookup accepts a valid e-mail proof', () => {
        expect(validateLookup('2026-1', 'email', 'a@b.co')).toEqual({});
    });
});

describe('usePortalFaq', () => {
    function makeFaqApi() {
        return {
            faqArticles: vi
                .fn()
                .mockResolvedValue(paginated([{ id: 1, title: 'A', slug: 'a' }], { last_page: 2, total: 12 })),
            faqCategories: vi.fn().mockResolvedValue({ data: [{ id: 3, name: 'Network', articles_count: 2 }] }),
        };
    }

    it('loads the first page and sends search and category filters from page 1', async () => {
        const api = makeFaqApi();
        const faq = usePortalFaq(api as never);

        await faq.load();
        await faq.goToPage(2);
        await faq.apply({ search: ' wifi ', categoryId: '3' });

        expect(api.faqArticles).toHaveBeenLastCalledWith({ page: 1, per_page: 10, search: 'wifi', category_id: 3 });
        expect(faq.page.value).toBe(1);
    });

    it('ignores invalid page jumps', async () => {
        const api = makeFaqApi();
        const faq = usePortalFaq(api as never);

        await faq.load();
        await faq.goToPage(5);
        await faq.goToPage(1);

        expect(api.faqArticles).toHaveBeenCalledTimes(1);
    });

    it('maps failures and keeps categories optional', async () => {
        const api = {
            faqArticles: vi.fn().mockRejectedValue(new HttpError(403, 'No', null, {})),
            faqCategories: vi.fn().mockRejectedValue(new Error('x')),
        };
        const faq = usePortalFaq(api as never);

        await faq.load();
        await faq.loadCategories();

        expect(faq.error.value?.kind).toBe('forbidden');
        expect(faq.articles.value).toEqual([]);
        expect(faq.categories.value).toEqual([]);
        expect(faq.hasLoaded.value).toBe(true);
    });
});
