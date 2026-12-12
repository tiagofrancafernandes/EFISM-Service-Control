import { computed, ref } from 'vue';
import { HttpError, useAuthSession } from '@saas/ui';

export interface LoginFormValues {
    tenantId: string;
    email: string;
    password: string;
}

export type LoginFormErrors = Partial<Record<keyof LoginFormValues | 'form', string>>;

/**
 * Login form state: explicit validation and API error mapping (error values are i18n keys).
 */
export function useLoginForm() {
    const session = useAuthSession();
    const values = ref<LoginFormValues>({ tenantId: session.tenantId.value ?? '', email: '', password: '' });
    const errors = ref<LoginFormErrors>({});
    const isSubmitting = ref(false);
    const hasErrors = computed(() => Object.keys(errors.value).length > 0);

    function validate(): boolean {
        const result: LoginFormErrors = {};

        if (values.value.email.trim().length === 0) {
            result.email = 'auth.errors.emailRequired';
        }

        if (values.value.password.length === 0) {
            result.password = 'auth.errors.passwordRequired';
        }

        errors.value = result;

        return Object.keys(result).length === 0;
    }

    function mapApiError(error: unknown): LoginFormErrors {
        if (!(error instanceof HttpError)) {
            return { form: 'auth.errors.unexpected' };
        }

        if (error.status === 422) {
            return { form: 'auth.errors.invalidCredentials' };
        }

        if (error.status === 404) {
            return { tenantId: 'auth.errors.tenantNotFound' };
        }

        return { form: 'auth.errors.unexpected' };
    }

    async function submit(): Promise<boolean> {
        if (!validate()) {
            return false;
        }

        isSubmitting.value = true;

        try {
            await session.login({
                email: values.value.email.trim(),
                password: values.value.password,
                tenantId: values.value.tenantId,
            });

            return true;
        } catch (error) {
            errors.value = mapApiError(error);

            return false;
        } finally {
            isSubmitting.value = false;
        }
    }

    return { values, errors, hasErrors, isSubmitting, submit };
}
