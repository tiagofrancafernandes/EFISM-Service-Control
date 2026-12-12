<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Domain\AttachmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttachmentRequest extends FormRequest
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
            'attachable_type' => ['required', 'string', Rule::in(array_keys(AttachmentService::attachables()))],
            'attachable_id' => ['required', 'integer', 'min:1'],
            'file' => [
                'required',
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
            'file.mimetypes' => 'The file type is not allowed. Send an image, an audio file or a PDF.',
        ];
    }
}
