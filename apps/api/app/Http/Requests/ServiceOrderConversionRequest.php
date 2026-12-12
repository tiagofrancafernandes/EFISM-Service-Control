<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceOrderConversionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'justification' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'technician_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
            'scheduled_for' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
