import { describe, expect, it } from 'vitest';
import {
    onlyDigits,
    slugify,
    validateCustomer,
    validateDepartment,
    validateSlaPolicy,
    validateUser,
    type CustomerForm,
    type SlaPolicyForm,
    type UserForm,
} from '../../utils/adminValidation';

const customer: CustomerForm = {
    name: 'ACME',
    document: '12.345.678/0001-95',
    email: 'a@acme.com',
    phone: '',
    contact_name: '',
    address_street: '',
    address_number: '',
    address_complement: '',
    address_district: '',
    address_city: '',
    address_state: 'SP',
    address_zipcode: '',
    is_active: true,
};

describe('validateCustomer', () => {
    it('accepts a valid customer, normalising a formatted CNPJ', () => {
        expect(validateCustomer(customer)).toEqual({});
        expect(onlyDigits(customer.document)).toHaveLength(14);
    });

    it('requires a name and rejects malformed document, e-mail and state', () => {
        const errors = validateCustomer({
            ...customer,
            name: ' ',
            document: '123',
            email: 'nope',
            address_state: 'SPX',
        });

        expect(errors).toEqual({
            name: 'validation.required',
            document: 'validation.document',
            email: 'validation.email',
            address_state: 'validation.state',
        });
    });

    it('treats document and e-mail as optional', () => {
        expect(validateCustomer({ ...customer, document: '', email: '' })).toEqual({});
    });
});

describe('validateDepartment', () => {
    it('accepts a valid department', () => {
        expect(
            validateDepartment({ name: 'Support', slug: 'tech-support', email: '', is_active: true, is_default: false })
        ).toEqual({});
    });

    it('rejects an empty name, an empty slug and an invalid slug', () => {
        expect(validateDepartment({ name: '', slug: '', email: '', is_active: true, is_default: false })).toEqual({
            name: 'validation.required',
            slug: 'validation.required',
        });
        expect(
            validateDepartment({ name: 'x', slug: 'Bad Slug', email: 'bad', is_active: true, is_default: false })
        ).toEqual({
            slug: 'validation.slug',
            email: 'validation.email',
        });
    });

    it('slugifies names with accents and symbols', () => {
        expect(slugify('Suporte Técnico & Campo!')).toBe('suporte-tecnico-campo');
    });
});

const user: UserForm = {
    name: 'Ana',
    email: 'ana@x.com',
    password: 'secret123',
    role: 'agent',
    customer_id: '',
    department_ids: [],
};

describe('validateUser', () => {
    it('accepts a valid new user', () => {
        expect(validateUser(user, false)).toEqual({});
    });

    it('requires a password on create but not on update', () => {
        expect(validateUser({ ...user, password: '' }, false).password).toBe('validation.required');
        expect(validateUser({ ...user, password: '' }, true)).toEqual({});
    });

    it('rejects short passwords, bad e-mails and missing roles', () => {
        expect(validateUser({ ...user, password: 'short' }, true).password).toBe('validation.passwordMin');
        expect(validateUser({ ...user, email: 'x', role: '' }, false)).toMatchObject({
            email: 'validation.email',
            role: 'validation.required',
        });
    });

    it('requires a customer for client users', () => {
        expect(validateUser({ ...user, role: 'client' }, false).customer_id).toBe('validation.customerForClient');
        expect(validateUser({ ...user, role: 'client', customer_id: '4' }, false)).toEqual({});
    });
});

const sla: SlaPolicyForm = {
    name: 'Urgent',
    criteria: '',
    priority: 'critical',
    first_response_minutes: '60',
    resolution_minutes: '480',
    is_default: false,
    is_active: true,
};

describe('validateSlaPolicy', () => {
    it('accepts valid targets', () => {
        expect(validateSlaPolicy(sla)).toEqual({});
    });

    it('rejects empty, zero, fractional and out-of-range minutes (boundaries)', () => {
        expect(validateSlaPolicy({ ...sla, first_response_minutes: '' }).first_response_minutes).toBe(
            'validation.slaMinutes'
        );
        expect(validateSlaPolicy({ ...sla, first_response_minutes: '0' }).first_response_minutes).toBe(
            'validation.slaMinutes'
        );
        expect(validateSlaPolicy({ ...sla, resolution_minutes: '1.5' }).resolution_minutes).toBe(
            'validation.slaMinutes'
        );
        expect(validateSlaPolicy({ ...sla, resolution_minutes: '525601' }).resolution_minutes).toBe(
            'validation.slaMinutes'
        );
        expect(validateSlaPolicy({ ...sla, first_response_minutes: '1', resolution_minutes: '525600' })).toEqual({});
    });

    it('requires a name and a first response not above the resolution', () => {
        expect(validateSlaPolicy({ ...sla, name: '' }).name).toBe('validation.required');
        expect(validateSlaPolicy({ ...sla, first_response_minutes: '500' }).first_response_minutes).toBe(
            'validation.slaOrder'
        );
    });
});
