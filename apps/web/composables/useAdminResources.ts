import type { Customer, Department, SlaPolicy, TenantUser } from '../types/api';
import {
    onlyDigits,
    validateCustomer,
    validateDepartment,
    validateSlaPolicy,
    validateUser,
    type CustomerForm,
    type DepartmentForm,
    type SlaPolicyForm,
    type UserForm,
} from '../utils/adminValidation';
import type { AdminApi } from './useAdminApi';
import { useCrudResource } from './useCrudResource';

function nullable(value: string): string | null {
    const trimmed = value.trim();

    return trimmed === '' ? null : trimmed;
}

export function useCustomersAdmin(api: AdminApi) {
    return useCrudResource<Customer, CustomerForm>({
        list: api.customers.list,
        create: api.customers.create,
        update: api.customers.update,
        remove: api.customers.remove,
        validate: (form) => validateCustomer(form),
        toPayload: (form) => ({
            name: form.name.trim(),
            document: nullable(onlyDigits(form.document)),
            email: nullable(form.email),
            phone: nullable(form.phone),
            contact_name: nullable(form.contact_name),
            address_street: nullable(form.address_street),
            address_number: nullable(form.address_number),
            address_complement: nullable(form.address_complement),
            address_district: nullable(form.address_district),
            address_city: nullable(form.address_city),
            address_state: nullable(form.address_state.toUpperCase()),
            address_zipcode: nullable(form.address_zipcode),
            is_active: form.is_active,
        }),
        emptyForm: () => ({
            name: '',
            document: '',
            email: '',
            phone: '',
            contact_name: '',
            address_street: '',
            address_number: '',
            address_complement: '',
            address_district: '',
            address_city: '',
            address_state: '',
            address_zipcode: '',
            is_active: true,
        }),
        toForm: (item) => ({
            name: item.name,
            document: item.document ?? '',
            email: item.email ?? '',
            phone: item.phone ?? '',
            contact_name: item.contact_name ?? '',
            address_street: item.address.street ?? '',
            address_number: item.address.number ?? '',
            address_complement: item.address.complement ?? '',
            address_district: item.address.district ?? '',
            address_city: item.address.city ?? '',
            address_state: item.address.state ?? '',
            address_zipcode: item.address.zipcode ?? '',
            is_active: item.is_active,
        }),
    });
}

export function useDepartmentsAdmin(api: AdminApi) {
    return useCrudResource<Department, DepartmentForm>({
        list: api.departments.list,
        create: api.departments.create,
        update: api.departments.update,
        remove: api.departments.remove,
        validate: (form) => validateDepartment(form),
        toPayload: (form) => ({
            name: form.name.trim(),
            slug: form.slug.trim(),
            email: nullable(form.email),
            is_active: form.is_active,
            is_default: form.is_default,
        }),
        emptyForm: () => ({ name: '', slug: '', email: '', is_active: true, is_default: false }),
        toForm: (item) => ({
            name: item.name,
            slug: item.slug,
            email: item.email ?? '',
            is_active: item.is_active,
            is_default: item.is_default,
        }),
    });
}

export function useUsersAdmin(api: AdminApi) {
    return useCrudResource<TenantUser, UserForm>({
        list: () => api.users.list(),
        create: api.users.create,
        update: api.users.update,
        remove: api.users.remove,
        validate: (form, editing) => validateUser(form, editing !== null),
        toPayload: (form, editing) => {
            const payload: Record<string, unknown> = {
                name: form.name.trim(),
                email: form.email.trim(),
                role: form.role,
                customer_id: form.customer_id === '' ? null : Number(form.customer_id),
                department_ids: form.department_ids,
            };

            if (form.password.length > 0 || editing === null) {
                payload.password = form.password;
            }

            return payload;
        },
        emptyForm: () => ({ name: '', email: '', password: '', role: 'agent', customer_id: '', department_ids: [] }),
        toForm: (item) => ({
            name: item.name,
            email: item.email,
            password: '',
            role: item.roles[0] ?? '',
            customer_id: item.customer_id === null ? '' : String(item.customer_id),
            department_ids: [...item.department_ids],
        }),
    });
}

export function useSlaPoliciesAdmin(api: AdminApi) {
    return useCrudResource<SlaPolicy, SlaPolicyForm>({
        list: api.sla.list,
        create: api.sla.create,
        update: api.sla.update,
        remove: api.sla.remove,
        validate: (form) => validateSlaPolicy(form),
        toPayload: (form) => ({
            name: form.name.trim(),
            criteria: nullable(form.criteria),
            priority: form.priority === '' ? null : form.priority,
            first_response_minutes: Number(form.first_response_minutes),
            resolution_minutes: Number(form.resolution_minutes),
            is_default: form.is_default,
            is_active: form.is_active,
        }),
        emptyForm: () => ({
            name: '',
            criteria: '',
            priority: '',
            first_response_minutes: '',
            resolution_minutes: '',
            is_default: false,
            is_active: true,
        }),
        toForm: (item) => ({
            name: item.name,
            criteria: item.criteria ?? '',
            priority: item.priority ?? '',
            first_response_minutes: String(item.first_response_minutes),
            resolution_minutes: String(item.resolution_minutes),
            is_default: item.is_default,
            is_active: item.is_active,
        }),
    });
}
