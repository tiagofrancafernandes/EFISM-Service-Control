export type FormErrors = Record<string, string>;

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const DOCUMENT_PATTERN = /^(\d{11}|\d{14})$/;

export const SLA_MAX_MINUTES = 525600;

export function onlyDigits(value: string): string {
    return value.replace(/\D+/g, '');
}

export function slugify(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

export interface CustomerForm {
    name: string;
    document: string;
    email: string;
    phone: string;
    contact_name: string;
    address_street: string;
    address_number: string;
    address_complement: string;
    address_district: string;
    address_city: string;
    address_state: string;
    address_zipcode: string;
    is_active: boolean;
}

export function validateCustomer(form: CustomerForm): FormErrors {
    const errors: FormErrors = {};
    const document = onlyDigits(form.document);

    if (form.name.trim().length === 0) {
        errors.name = 'validation.required';
    }

    if (form.document.trim() !== '' && !DOCUMENT_PATTERN.test(document)) {
        errors.document = 'validation.document';
    }

    if (form.email.trim() !== '' && !EMAIL_PATTERN.test(form.email.trim())) {
        errors.email = 'validation.email';
    }

    if (form.address_state.trim() !== '' && form.address_state.trim().length !== 2) {
        errors.address_state = 'validation.state';
    }

    return errors;
}

export interface DepartmentForm {
    name: string;
    slug: string;
    email: string;
    is_active: boolean;
    is_default: boolean;
}

export function validateDepartment(form: DepartmentForm): FormErrors {
    const errors: FormErrors = {};

    if (form.name.trim().length === 0) {
        errors.name = 'validation.required';
    }

    if (form.slug.trim().length === 0) {
        errors.slug = 'validation.required';
    }

    if (form.slug.trim().length > 0 && !SLUG_PATTERN.test(form.slug.trim())) {
        errors.slug = 'validation.slug';
    }

    if (form.email.trim() !== '' && !EMAIL_PATTERN.test(form.email.trim())) {
        errors.email = 'validation.email';
    }

    return errors;
}

export interface UserForm {
    name: string;
    email: string;
    password: string;
    role: string;
    customer_id: string;
    department_ids: number[];
}

export function validateUser(form: UserForm, isEditing: boolean): FormErrors {
    const errors: FormErrors = {};

    if (form.name.trim().length === 0) {
        errors.name = 'validation.required';
    }

    if (!EMAIL_PATTERN.test(form.email.trim())) {
        errors.email = 'validation.email';
    }

    if (form.role === '') {
        errors.role = 'validation.required';
    }

    if (!isEditing && form.password.length === 0) {
        errors.password = 'validation.required';
    }

    if (form.password.length > 0 && form.password.length < 8) {
        errors.password = 'validation.passwordMin';
    }

    if (form.role === 'client' && form.customer_id === '') {
        errors.customer_id = 'validation.customerForClient';
    }

    return errors;
}

export interface SlaPolicyForm {
    name: string;
    criteria: string;
    priority: string;
    first_response_minutes: string;
    resolution_minutes: string;
    is_default: boolean;
    is_active: boolean;
}

function isValidMinutes(value: string): boolean {
    const minutes = Number(value);

    return value.trim() !== '' && Number.isInteger(minutes) && minutes >= 1 && minutes <= SLA_MAX_MINUTES;
}

export function validateSlaPolicy(form: SlaPolicyForm): FormErrors {
    const errors: FormErrors = {};

    if (form.name.trim().length === 0) {
        errors.name = 'validation.required';
    }

    if (!isValidMinutes(form.first_response_minutes)) {
        errors.first_response_minutes = 'validation.slaMinutes';
    }

    if (!isValidMinutes(form.resolution_minutes)) {
        errors.resolution_minutes = 'validation.slaMinutes';
    }

    if (
        errors.first_response_minutes === undefined &&
        errors.resolution_minutes === undefined &&
        Number(form.first_response_minutes) > Number(form.resolution_minutes)
    ) {
        errors.first_response_minutes = 'validation.slaOrder';
    }

    return errors;
}
