<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The slug is derived from the name when it is not provided on creation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->route('department') !== null) {
            return;
        }

        if ($this->filled('slug')) {
            return;
        }

        $name = $this->input('name');

        if (!is_string($name)) {
            return;
        }

        $this->merge(['slug' => Str::slug($name)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $department = $this->route('department');
        $presence = $department === null ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'slug' => [
                $presence,
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('departments', 'slug')->ignore($department?->getKey()),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
