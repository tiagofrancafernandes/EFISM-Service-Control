<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Documents (CPF/CNPJ) are stored as digits only so that duplicates are detected regardless of formatting.
     */
    protected function prepareForValidation(): void
    {
        $document = $this->input('document');

        if (!is_string($document)) {
            return;
        }

        $digits = preg_replace('/\D+/', '', $document) ?? '';

        $this->merge(['document' => $digits === '' ? null : $digits]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');
        $presence = $customer === null ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'document' => [
                'nullable',
                'string',
                'regex:/^(\d{11}|\d{14})$/',
                Rule::unique('customers', 'document')->ignore($customer?->getKey()),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_number' => ['nullable', 'string', 'max:20'],
            'address_complement' => ['nullable', 'string', 'max:255'],
            'address_district' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zipcode' => ['nullable', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document.regex' => 'The document must be a CPF (11 digits) or a CNPJ (14 digits).',
        ];
    }
}
