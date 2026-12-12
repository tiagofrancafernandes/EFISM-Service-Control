<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TicketPriority;
use App\Services\Domain\SlaPolicyService;
use App\Models\SlaPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SlaPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $policy = $this->route('sla_policy');

        // Checked here so a forbidden user gets 403 before any validation error.
        if ($policy === null) {
            return (bool) $this->user()?->can('create', SlaPolicy::class);
        }

        return (bool) $this->user()?->can('update', $policy);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $policy = $this->route('sla_policy');
        $presence = $policy === null ? 'required' : 'sometimes';
        $maxMinutes = 'max:' . SlaPolicyService::MAX_MINUTES;

        return [
            'name' => [$presence, 'string', 'max:255', Rule::unique('sla_policies', 'name')->ignore($policy?->getKey())],
            'criteria' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'priority' => ['sometimes', 'nullable', Rule::enum(TicketPriority::class)],
            'first_response_minutes' => [$presence, 'integer', 'min:1', $maxMinutes],
            'resolution_minutes' => [$presence, 'integer', 'min:1', $maxMinutes],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
