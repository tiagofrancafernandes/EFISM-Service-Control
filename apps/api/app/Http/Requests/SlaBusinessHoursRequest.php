<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\SlaPolicy;
use Illuminate\Foundation\Http\FormRequest;

class SlaBusinessHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked here so a forbidden user gets 403 before any validation error.
        return (bool) $this->user()?->can('updateBusinessHours', SlaPolicy::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'string', 'timezone:all'],
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'warning_threshold_percent' => ['sometimes', 'integer', 'between:1,99'],
        ];
    }
}
