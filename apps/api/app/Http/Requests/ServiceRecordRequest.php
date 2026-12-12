<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ServiceChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRecordRequest extends FormRequest
{
    public const MAX_MINUTES = 1440;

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
            'channel' => ['required', 'string', Rule::enum(ServiceChannel::class)],
            'minutes_spent' => ['required', 'integer', 'min:1', 'max:' . static::MAX_MINUTES],
            'summary' => ['required', 'string', 'max:5000'],
        ];
    }
}
