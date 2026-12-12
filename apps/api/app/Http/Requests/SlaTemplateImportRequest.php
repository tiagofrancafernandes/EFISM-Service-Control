<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Domain\SlaPolicyService;
use App\Services\Domain\SlaTemplateCatalog;
use App\Models\SlaPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SlaTemplateImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked here so a forbidden user gets 403 before any validation error.
        return (bool) $this->user()?->can('importTemplates', SlaPolicy::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxMinutes = 'max:' . SlaPolicyService::MAX_MINUTES;

        return [
            'templates' => ['required', 'array', 'min:1', 'max:' . count(SlaTemplateCatalog::keys())],
            'templates.*.key' => ['required', 'string', 'distinct', Rule::in(SlaTemplateCatalog::keys())],
            'templates.*.name' => ['sometimes', 'string', 'max:255', 'distinct'],
            'templates.*.first_response_minutes' => ['sometimes', 'integer', 'min:1', $maxMinutes],
            'templates.*.resolution_minutes' => ['sometimes', 'integer', 'min:1', $maxMinutes],
            'templates.*.is_default' => ['sometimes', 'boolean'],
        ];
    }
}
