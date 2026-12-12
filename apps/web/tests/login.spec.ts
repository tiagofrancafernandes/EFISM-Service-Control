import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import LoginPage from '../pages/login.vue';
import { navigateToMock } from './nuxtStubs';
import { configureSession, jsonResponse, loginResponse, mountWithApp, resetSharedState } from './helpers';

async function fillAndSubmit(wrapper: ReturnType<typeof mountWithApp>, email: string, password: string, tenant = '') {
    await wrapper.get('#tenantId').setValue(tenant);
    await wrapper.get('#email').setValue(email);
    await wrapper.get('#password').setValue(password);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
}

describe('login page', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        resetSharedState();
    });

    it('renders the translated form fields', () => {
        const wrapper = mountWithApp(LoginPage);

        expect(wrapper.get('h1').text()).toBe('Sign in');
        expect(wrapper.find('#tenantId').exists()).toBe(true);
        expect(wrapper.find('#email').exists()).toBe(true);
        expect(wrapper.find('#password').exists()).toBe(true);
    });

    it.each([
        ['agent', '/agent'],
        ['technician', '/technician'],
        ['client', '/portal'],
    ])('logs in as %s and navigates to %s', async (role, home) => {
        const fetchImpl = vi.fn().mockResolvedValue(loginResponse([role]));
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, 'jane@mail.com', 'secret', 'demo');

        expect(fetchImpl).toHaveBeenCalledTimes(1);
        expect(navigateToMock).toHaveBeenCalledWith(home);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('shows required-field errors and does not call the API', async () => {
        const fetchImpl = vi.fn();
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, '', '');

        expect(wrapper.text()).toContain('Enter your e-mail.');
        expect(wrapper.text()).toContain('Enter your password.');
        expect(fetchImpl).not.toHaveBeenCalled();
        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it('shows the invalid credentials message on a 422 response', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(422, { message: 'Invalid', errors: {} }));
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, 'jane@mail.com', 'wrong');

        expect(wrapper.get('[role="alert"]').text()).toBe('The provided credentials are incorrect.');
        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it('shows the workspace error on a 404 response', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(404, { error: 'TENANT_NOT_FOUND' }));
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, 'jane@mail.com', 'secret', 'nope');

        expect(wrapper.text()).toContain('Workspace not found.');
        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it('shows a generic error on a 401 or server failure', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(500, { message: 'boom' }));
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, 'jane@mail.com', 'secret');

        expect(wrapper.get('[role="alert"]').text()).toBe('Something went wrong. Try again.');
    });

    it('shows a generic error when the network request fails', async () => {
        const fetchImpl = vi.fn().mockRejectedValue(new TypeError('network down'));
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, 'jane@mail.com', 'secret');

        expect(wrapper.get('[role="alert"]').text()).toBe('Something went wrong. Try again.');
    });

    it('disables the submit button while the request is pending and restores it afterwards', async () => {
        let resolveFetch: (response: Response) => void = () => undefined;
        const fetchImpl = vi.fn().mockReturnValue(
            new Promise<Response>((resolve) => {
                resolveFetch = resolve;
            })
        );
        configureSession(fetchImpl as unknown as typeof fetch);
        const wrapper = mountWithApp(LoginPage);

        await wrapper.get('#email').setValue('jane@mail.com');
        await wrapper.get('#password').setValue('secret');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined();

        resolveFetch(jsonResponse(422, { message: 'Invalid' }));
        await flushPromises();

        expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeUndefined();
    });
});
