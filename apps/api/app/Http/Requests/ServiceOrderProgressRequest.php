<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Domain\ServiceOrderExecutionService;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Technical report and checklist, saved as a draft or together with the completion.
 */
class ServiceOrderProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('service_order');

        return $order instanceof ServiceOrder && ($this->user()?->can('execute', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'technical_report' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ], ServiceOrderExecutionService::checklistRules());
    }
}
