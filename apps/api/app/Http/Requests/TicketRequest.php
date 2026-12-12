<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketRequest extends FormRequest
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
        $isCreating = $this->route('ticket') === null;
        $presence = $isCreating ? 'required' : 'sometimes';

        $rules = [
            'title' => [$presence, 'string', 'max:255'],
            'description' => [$presence, 'string', 'max:20000'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'category_id' => ['sometimes', 'nullable', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['required', 'string', 'max:100'],
        ];

        if (!$isCreating) {
            $rules['department_id'] = ['sometimes', 'integer', Rule::exists('departments', 'id')->where('is_active', true)];

            return $rules;
        }

        $rules['customer_id'] = ['sometimes', 'integer', Rule::exists('customers', 'id')->where('is_active', true)];
        $rules['requester_id'] = ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')];
        $rules['assignee_id'] = ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')];
        $rules['sla_policy_id'] = ['sometimes', 'nullable', 'integer', Rule::exists('sla_policies', 'id')->where('is_active', true)];

        return $rules;
    }
}
