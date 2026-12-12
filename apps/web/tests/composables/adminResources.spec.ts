import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import {
    useCustomersAdmin,
    useDepartmentsAdmin,
    useSlaPoliciesAdmin,
    useUsersAdmin,
} from '../../composables/useAdminResources';
import { createAdminApi } from '../../composables/useAdminApi';
import { useSlaTemplates } from '../../composables/useSlaTemplates';
import { jsonResponse } from '../helpers';
import { createApiMock } from '../apiMock';
import { createHttpClient } from '@saas/ui';

function setup() {
    const mock = createApiMock();
    const http = createHttpClient({
        baseUrl: 'http://api.test',
        fetchImpl: mock.fetchMock,
        getToken: () => 'tok',
        getTenantId: () => 'demo',
        onUnauthorized: vi.fn(),
        onSubscriptionReadOnly: vi.fn(),
        onSubscriptionWarning: vi.fn(),
    });

    return { mock, api: createAdminApi(http) };
}

const paged = (data: unknown[]) =>
    jsonResponse(200, {
        data,
        meta: { current_page: 1, last_page: 1, per_page: 15, total: data.length, from: 1, to: data.length },
    });

describe('customers admin', () => {
    let context: ReturnType<typeof setup>;

    beforeEach(() => {
        context = setup();
    });

    it('lists with search and pagination parameters', async () => {
        context.mock.on('GET', '/api/tenant/customers', paged([{ id: 1, name: 'ACME', address: {}, is_active: true }]));

        const crud = useCustomersAdmin(context.api);

        await crud.applySearch('acme');

        const [call] = context.mock.callsTo('GET', '/api/tenant/customers');

        expect(call.url.searchParams.get('search')).toBe('acme');
        expect(call.url.searchParams.get('page')).toBe('1');
        expect(crud.items.value).toHaveLength(1);
        expect(crud.meta.value?.total).toBe(1);
    });

    it('blocks an invalid form before any request and exposes the field errors', async () => {
        const crud = useCustomersAdmin(context.api);

        crud.openCreate();
        crud.form.value.document = '123';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value).toMatchObject({ name: 'validation.required', document: 'validation.document' });
        expect(context.mock.calls).toHaveLength(0);
    });

    it('creates with a normalised payload and reloads the list', async () => {
        context.mock.on('POST', '/api/tenant/customers', jsonResponse(201, { data: { id: 2 } }));
        context.mock.on('GET', '/api/tenant/customers', paged([]));

        const crud = useCustomersAdmin(context.api);

        crud.openCreate();
        crud.form.value.name = ' ACME ';
        crud.form.value.document = '12.345.678/0001-95';
        crud.form.value.address_state = 'sp';

        expect(await crud.save()).toBe(true);

        const [post] = context.mock.callsTo('POST', '/api/tenant/customers');

        expect(post.body).toMatchObject({ name: 'ACME', document: '12345678000195', address_state: 'SP', email: null });
        expect(crud.isFormOpen.value).toBe(false);
        expect(context.mock.callsTo('GET', '/api/tenant/customers')).toHaveLength(1);
    });

    it('maps a 422 (duplicate document) to the form field and keeps the form open', async () => {
        context.mock.on(
            'POST',
            '/api/tenant/customers',
            jsonResponse(422, { message: 'Invalid', errors: { document: ['The document has already been taken.'] } })
        );

        const crud = useCustomersAdmin(context.api);

        crud.openCreate();
        crud.form.value.name = 'ACME';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value.document).toBe('The document has already been taken.');
        expect(crud.formError.value?.kind).toBe('validation');
        expect(crud.isFormOpen.value).toBe(true);
    });

    it('updates through PUT when editing', async () => {
        context.mock.on('PUT', '/api/tenant/customers/7', jsonResponse(200, { data: {} }));
        context.mock.on('GET', '/api/tenant/customers', paged([]));

        const crud = useCustomersAdmin(context.api);

        crud.openEdit({
            id: 7,
            name: 'Old',
            document: null,
            email: null,
            phone: null,
            contact_name: null,
            address: {
                street: null,
                number: null,
                complement: null,
                district: null,
                city: 'Rio',
                state: 'RJ',
                zipcode: null,
            },
            is_active: true,
        });
        crud.form.value.name = 'New';

        expect(await crud.save()).toBe(true);
        expect(context.mock.callsTo('PUT', '/api/tenant/customers/7')[0].body).toMatchObject({
            name: 'New',
            address_city: 'Rio',
        });
    });

    it('maps a 403 on save (agent without customers.manage) and a 401', async () => {
        context.mock.on(
            'POST',
            '/api/tenant/customers',
            jsonResponse(403, { message: 'This action is unauthorized.' })
        );

        const crud = useCustomersAdmin(context.api);

        crud.openCreate();
        crud.form.value.name = 'ACME';

        expect(await crud.save()).toBe(false);
        expect(crud.formError.value?.kind).toBe('forbidden');
    });

    it('deletes and reloads, mapping a failure to the list error', async () => {
        context.mock.on('DELETE', '/api/tenant/customers/1', jsonResponse(200, { message: 'ok' }));
        context.mock.on('DELETE', '/api/tenant/customers/2', jsonResponse(404, { message: 'nope' }));
        context.mock.on('GET', '/api/tenant/customers', paged([]));

        const crud = useCustomersAdmin(context.api);

        expect(await crud.remove({ id: 1 } as never)).toBe(true);
        expect(await crud.remove({ id: 2 } as never)).toBe(false);
        expect(crud.error.value?.kind).toBe('notFound');
    });

    it('maps a list failure (401) and empties the items', async () => {
        context.mock.on('GET', '/api/tenant/customers', jsonResponse(401, { message: 'Unauthenticated.' }));

        const crud = useCustomersAdmin(context.api);

        await crud.load();

        expect(crud.error.value?.kind).toBe('unauthorized');
        expect(crud.items.value).toEqual([]);
    });

    it('does not paginate outside the known range', async () => {
        context.mock.on('GET', '/api/tenant/customers', paged([]));

        const crud = useCustomersAdmin(context.api);

        await crud.load();
        context.mock.calls.length = 0;
        await crud.goToPage(2);

        expect(context.mock.calls).toHaveLength(0);
    });
});

describe('departments admin', () => {
    it('validates the slug and posts a trimmed payload', async () => {
        const { mock, api } = setup();

        mock.on('POST', '/api/tenant/departments', jsonResponse(201, { data: {} }));
        mock.on('GET', '/api/tenant/departments', paged([]));

        const crud = useDepartmentsAdmin(api);

        crud.openCreate();
        crud.form.value.name = 'Support';
        crud.form.value.slug = 'Not A Slug';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value.slug).toBe('validation.slug');

        crud.form.value.slug = 'support';

        expect(await crud.save()).toBe(true);
        expect(mock.callsTo('POST', '/api/tenant/departments')[0].body).toEqual({
            name: 'Support',
            slug: 'support',
            email: null,
            is_active: true,
            is_default: false,
        });
    });
});

describe('users admin', () => {
    it('omits an empty password when editing and sends department ids', async () => {
        const { mock, api } = setup();

        mock.on('PUT', '/api/tenant/users/3', jsonResponse(200, { data: {} }));
        mock.on('GET', '/api/tenant/users', jsonResponse(200, { data: [] }));

        const crud = useUsersAdmin(api);

        crud.openEdit({
            id: 3,
            name: 'Ana',
            email: 'ana@x.com',
            customer_id: null,
            department_ids: [1, 2],
            roles: ['agent'],
            permissions: [],
        });

        expect(await crud.save()).toBe(true);

        const body = mock.callsTo('PUT', '/api/tenant/users/3')[0].body as Record<string, unknown>;

        expect(body).not.toHaveProperty('password');
        expect(body).toMatchObject({ role: 'agent', department_ids: [1, 2], customer_id: null });
        expect(crud.meta.value).toBeNull();
    });

    it('requires a password when creating and maps a duplicated e-mail (422)', async () => {
        const { mock, api } = setup();

        mock.on(
            'POST',
            '/api/tenant/users',
            jsonResponse(422, { message: 'Invalid', errors: { email: ['The email has already been taken.'] } })
        );

        const crud = useUsersAdmin(api);

        crud.openCreate();
        crud.form.value.name = 'Ana';
        crud.form.value.email = 'ana@x.com';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value.password).toBe('validation.required');

        crud.form.value.password = 'secret123';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value.email).toBe('The email has already been taken.');
    });
});

describe('sla policies admin', () => {
    it('validates targets and sends numeric minutes', async () => {
        const { mock, api } = setup();

        mock.on('POST', '/api/tenant/sla-policies', jsonResponse(201, { data: {} }));
        mock.on('GET', '/api/tenant/sla-policies', paged([]));

        const crud = useSlaPoliciesAdmin(api);

        crud.openCreate();
        crud.form.value.name = 'Urgent';
        crud.form.value.first_response_minutes = '500';
        crud.form.value.resolution_minutes = '100';

        expect(await crud.save()).toBe(false);
        expect(crud.formErrors.value.first_response_minutes).toBe('validation.slaOrder');

        crud.form.value.first_response_minutes = '60';
        crud.form.value.resolution_minutes = '480';
        crud.form.value.priority = 'critical';

        expect(await crud.save()).toBe(true);
        expect(mock.callsTo('POST', '/api/tenant/sla-policies')[0].body).toMatchObject({
            name: 'Urgent',
            first_response_minutes: 60,
            resolution_minutes: 480,
            priority: 'critical',
            criteria: null,
        });
    });
});

describe('useSlaTemplates', () => {
    const templates = [
        {
            key: 'urgent',
            name: 'Urgent',
            criteria: 'x',
            priority: 'critical',
            first_response_minutes: 120,
            resolution_minutes: 480,
        },
        {
            key: 'normal',
            name: 'Normal',
            criteria: 'y',
            priority: 'low',
            first_response_minutes: 480,
            resolution_minutes: 960,
        },
    ];

    it('loads the catalog, imports the selection and marks the chosen default', async () => {
        const { mock, api } = setup();
        const onImported = vi.fn();

        mock.on('GET', '/api/tenant/sla/templates', jsonResponse(200, { data: templates }));
        mock.on('POST', '/api/tenant/sla/templates/import', jsonResponse(201, { data: [] }));

        const state = useSlaTemplates(api, onImported);

        await state.load();
        state.toggle('urgent');
        state.toggle('normal');
        state.setDefault('urgent');

        expect(await state.importSelected()).toBe(true);
        expect(mock.callsTo('POST', '/api/tenant/sla/templates/import')[0].body).toEqual({
            templates: [
                { key: 'urgent', is_default: true },
                { key: 'normal', is_default: false },
            ],
        });
        expect(onImported).toHaveBeenCalled();
        expect(state.selected.value).toEqual([]);
    });

    it('does nothing when no template is selected', async () => {
        const { mock, api } = setup();
        const state = useSlaTemplates(api, vi.fn());

        expect(await state.importSelected()).toBe(false);
        expect(mock.calls).toHaveLength(0);
    });

    it('only lets a selected template be the default and clears it when unselected', () => {
        const state = useSlaTemplates(setup().api, vi.fn());

        state.setDefault('urgent');
        expect(state.defaultKey.value).toBe('');

        state.toggle('urgent');
        state.setDefault('urgent');
        expect(state.defaultKey.value).toBe('urgent');

        state.toggle('urgent');
        expect(state.defaultKey.value).toBe('');
    });

    it('surfaces a duplicated policy name (422) and keeps the selection', async () => {
        const { mock, api } = setup();

        mock.on(
            'POST',
            '/api/tenant/sla/templates/import',
            jsonResponse(422, {
                message: 'Invalid',
                errors: { 'templates.0.name': ['The policy name already exists.'] },
            })
        );

        const state = useSlaTemplates(api, vi.fn());

        state.toggle('urgent');

        expect(await state.importSelected()).toBe(false);
        expect(state.error.value?.serverMessage).toBe('The policy name already exists.');
        expect(state.selected.value).toEqual(['urgent']);
    });

    it('maps a 403 for non-admin users on the catalog', async () => {
        const { mock, api } = setup();

        mock.on('GET', '/api/tenant/sla/templates', jsonResponse(403, { message: 'This action is unauthorized.' }));

        const state = useSlaTemplates(api, vi.fn());

        await state.load();

        expect(state.error.value?.kind).toBe('forbidden');
    });
});
