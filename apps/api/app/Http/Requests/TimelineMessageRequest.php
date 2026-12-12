<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of a public reply or internal note, with optional files sent together with it.
 */
class TimelineMessageRequest extends FormRequest
{
    public const MAX_FILES = 5;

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
            'content' => ['required', 'string', 'max:10000'],
            'attachments' => ['sometimes', 'array', 'max:' . static::MAX_FILES],
            'attachments.*' => [
                'file',
                'max:' . (int) config('attachments.max_size_kb'),
                'mimetypes:' . implode(',', (array) config('attachments.allowed_mimetypes')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attachments.*.mimetypes' => 'The file type is not allowed. Send an image, an audio file or a PDF.',
        ];
    }
}
