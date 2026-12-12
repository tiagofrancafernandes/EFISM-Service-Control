import { beforeEach, describe, expect, it } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { useSubscription } from '@saas/ui';
import CustomersPage from '../../pages/agent/customers.vue';
import DepartmentsPage from '../../pages/agent/admin/departments.vue';
import SlaPage from '../../pages/agent/admin/sla.vue';
import UsersPage from '../../pages/agent/admin/users.vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { ADMIN_PERMISSIONS, AGENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { paginated } from '../fixtures';

const policy = {
    id: 1,
    name: 'Normal',
    criteria: 'Cosmetic',
    priority: 'low',
    first_response_minutes: 480,
    resolution_minutes: 960,
    is_default: true,
    is_active: true,
};

const templates = [
    {
        key: 'urgent',
        name: 'Urgent',
        criteria: 'System down',
        priority: 'critical',
        first_response_minutes: 120,
        resolution_minutes: 480,
    },
    {
        key: 'medium',
        name: 'Medium',
        criteria: 'Workaround exists',
        priority: 'medium',
        first_response_minutes: 240,
        resolution_minutes: 600,
    },
];

async function mountSla(roles = ['admin'], permissions = ADMIN_PERMISSIONS) {
    const api = await signInWithPermissions(roles, permissions);

    api.on(
        'GET',
        '/api/tenant/sla-policies',
        jsonResponse(200, paginated([policy, { ...policy, id: 2, name: 'Urgent', is_default: false }]))
    );
    api.on('GET', '/api/tenant/sla/templates', jsonResponse(200, { data: templates }));

    const wrapper = mountWithApp(SlaPage);

    await flushPromises();

    return { api, wrapper };
}

describe('SLA policies admin page', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('lists policies with the default badge and business-minute targets', async () => {
        const { wrapper } = await mountSla();

        expect(wrapper.findAll('[data-test="row"]')).toHaveLength(2);
        expect(wrapper.findAll('[data-test="default-badge"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('8h');
        expect(wrapper.text()).toContain('16h');
    });

    it('offers management actions only to users with sla.manage', async () => {
        const { wrapper } = await mountSla(['agent'], AGENT_PERMISSIONS);

        expect(wrapper.findAll('[data-test="row"]')).toHaveLength(2);
        expect(wrapper.find('[data-test="create"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="import-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="edit"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="delete"]').exists()).toBe(false);
    });

    it('hides management actions in a read-only subscription', async () => {
        useSubscription().setReadOnly(true);

        const { wrapper } = await mountSla();

        expect(wrapper.find('[data-test="create"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="edit"]').exists()).toBe(false);
    });

    it('imports the selected templates, marking one as default, and reloads the list', async () => {
        const { api, wrapper } = await mountSla();

        api.on('POST', '/api/tenant/sla/templates/import', jsonResponse(201, { data: [] }));

        await wrapper.get('[data-test="import-open"]').trigger('click');
        await flushPromises();

        expect(wrapper.findAll('[data-test="template"]')).toHaveLength(2);
        expect(wrapper.get('[data-test="import-confirm"]').attributes('disabled')).toBeDefined();

        await wrapper.get('[data-test="template-urgent"]').setValue(true);
        await wrapper.get('[data-test="template-default-urgent"]').setValue(true);
        await wrapper.get('[data-test="import-confirm"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', '/api/tenant/sla/templates/import')[0].body).toEqual({
            templates: [{ key: 'urgent', is_default: true }],
        });
        expect(api.callsTo('GET', '/api/tenant/sla-policies')).toHaveLength(2);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('keeps the import dialog open and shows the error when a template name already exists (422)', async () => {
        const { api, wrapper } = await mountSla();

        api.on(
            'POST',
            '/api/tenant/sla/templates/import',
            jsonResponse(422, {
                message: 'Invalid',
                errors: { 'templates.0.name': ['A policy named Urgent already exists.'] },
            })
        );

        await wrapper.get('[data-test="import-open"]').trigger('click');
        await flushPromises();
        await wrapper.get('[data-test="template-urgent"]').setValue(true);
        await wrapper.get('[data-test="import-confirm"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('A policy named Urgent already exists.');
    });

    it('makes a policy the tenant default through the dedicated endpoint', async () => {
        const { api, wrapper } = await mountSla();

        api.on('POST', '/api/tenant/sla-policies/2/default', jsonResponse(200, { data: {} }));

        await wrapper.get('[data-test="make-default"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', '/api/tenant/sla-policies/2/default')).toHaveLength(1);
    });

    it('validates the policy form before calling the API', async () => {
        const { api, wrapper } = await mountSla();

        await wrapper.get('[data-test="create"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('This field is required.');
        expect(wrapper.get('[role="dialog"]').text()).toContain('Enter a whole number of minutes');
        expect(api.callsTo('POST', '/api/tenant/sla-policies')).toHaveLength(0);
    });

    it('creates a policy with numeric targets', async () => {
        const { api, wrapper } = await mountSla();

        api.on('POST', '/api/tenant/sla-policies', jsonResponse(201, { data: policy }));

        await wrapper.get('[data-test="create"]').trigger('click');
        await wrapper.get('#s-name').setValue('Gold');
        await wrapper.get('#s-first').setValue('30');
        await wrapper.get('#s-resolution').setValue('240');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', '/api/tenant/sla-policies')[0].body).toMatchObject({
            name: 'Gold',
            first_response_minutes: 30,
            resolution_minutes: 240,
        });
    });

    it('asks for confirmation before deleting and maps a failed delete', async () => {
        const { api, wrapper } = await mountSla();

        api.on(
            'DELETE',
            '/api/tenant/sla-policies/1',
            jsonResponse(422, { message: 'Invalid', errors: { policy: ['The default policy cannot be deleted.'] } })
        );

        await wrapper.get('[data-test="delete"]').trigger('click');

        expect(api.callsTo('DELETE', '/api/tenant/sla-policies/1')).toHaveLength(0);

        await wrapper.get('[data-test="confirm-delete"]').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('The default policy cannot be deleted.');
    });

    it('shows a permission error when listing is forbidden (403)', async () => {
        const api = await signInWithPermissions(['agent'], []);

        api.on('GET', '/api/tenant/sla-policies', jsonResponse(403, { message: 'unauthorized' }));

        const wrapper = mountWithApp(SlaPage);

        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('You do not have permission');
    });
});

describe('departments admin page', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('suggests the slug from the name while creating and posts the department', async () => {
        const api = await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        api.on('GET', '/api/tenant/departments', jsonResponse(200, paginated([])));
        api.on('POST', '/api/tenant/departments', jsonResponse(201, { data: {} }));

        const wrapper = mountWithApp(DepartmentsPage);

        await flushPromises();
        await wrapper.get('[data-test="create"]').trigger('click');
        await wrapper.get('#d-name').setValue('Suporte Técnico');
        await flushPromises();

        expect((wrapper.get('#d-slug').element as HTMLInputElement).value).toBe('suporte-tecnico');

        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', '/api/tenant/departments')[0].body).toMatchObject({
            name: 'Suporte Técnico',
            slug: 'suporte-tecnico',
        });
    });

    it('does not offer creation to users without departments.manage', async () => {
        const api = await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        api.on(
            'GET',
            '/api/tenant/departments',
            jsonResponse(
                200,
                paginated([{ id: 1, name: 'Support', slug: 'support', email: null, is_active: true, is_default: true }])
            )
        );

        const wrapper = mountWithApp(DepartmentsPage);

        await flushPromises();

        expect(wrapper.findAll('[data-test="row"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="create"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="edit"]').exists()).toBe(false);
    });
});

describe('customers admin page', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('is read-only for agents and editable for admins', async () => {
        const customer = {
            id: 1,
            name: 'ACME',
            document: '12345678000195',
            email: 'a@acme.com',
            phone: null,
            contact_name: 'Rita',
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
        };

        const agentApi = await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        agentApi.on('GET', '/api/tenant/customers', jsonResponse(200, paginated([customer])));

        const agentView = mountWithApp(CustomersPage);

        await flushPromises();

        expect(agentView.findAll('[data-test="row"]')).toHaveLength(1);
        expect(agentView.find('[data-test="create"]').exists()).toBe(false);

        const adminApi = await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        adminApi.on('GET', '/api/tenant/customers', jsonResponse(200, paginated([customer])));

        const adminView = mountWithApp(CustomersPage);

        await flushPromises();

        expect(adminView.find('[data-test="create"]').exists()).toBe(true);
        expect(adminView.find('[data-test="edit"]').exists()).toBe(true);
    });

    it('rejects an invalid document before calling the API', async () => {
        const api = await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        api.on('GET', '/api/tenant/customers', jsonResponse(200, paginated([])));

        const wrapper = mountWithApp(CustomersPage);

        await flushPromises();
        await wrapper.get('[data-test="create"]').trigger('click');
        await wrapper.get('#c-name').setValue('ACME');
        await wrapper.get('#c-document').setValue('123');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('Enter 11 (CPF) or 14 (CNPJ) digits.');
        expect(api.callsTo('POST', '/api/tenant/customers')).toHaveLength(0);
    });
});

describe('users admin page', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('requires a customer for a client user and posts the new user', async () => {
        const api = await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        api.on('GET', '/api/tenant/users', jsonResponse(200, { data: [] }));
        api.on('GET', '/api/tenant/departments', jsonResponse(200, paginated([{ id: 1, name: 'Support' }])));
        api.on('GET', '/api/tenant/customers', jsonResponse(200, paginated([{ id: 8, name: 'ACME' }])));
        api.on('POST', '/api/tenant/users', jsonResponse(201, { data: {} }));

        const wrapper = mountWithApp(UsersPage);

        await flushPromises();
        await wrapper.get('[data-test="create"]').trigger('click');
        await wrapper.get('#u-name').setValue('Rita');
        await wrapper.get('#u-email').setValue('rita@acme.com');
        await wrapper.get('#u-password').setValue('secret123');
        await wrapper.get('#u-role').setValue('client');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('Select the customer of this client user.');
        expect(api.callsTo('POST', '/api/tenant/users')).toHaveLength(0);

        await wrapper.get('#u-customer').setValue('8');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', '/api/tenant/users')[0].body).toMatchObject({
            name: 'Rita',
            role: 'client',
            customer_id: 8,
            password: 'secret123',
        });
    });

    it('shows the API 403 when a non admin reaches the page', async () => {
        const api = await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        api.on('GET', '/api/tenant/users', jsonResponse(403, { message: 'This action is unauthorized.' }));

        const wrapper = mountWithApp(UsersPage);

        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('You do not have permission');
    });
});
