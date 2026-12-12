<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ServiceOrderPhotoKind;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceOrderPhotoRequest extends FormRequest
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
        return [
            'kind' => ['required', 'string', Rule::enum(ServiceOrderPhotoKind::class)],
            'file' => [
                'required',
                'file',
                'max:' . (int) config('attachments.max_size_kb'),
                'mimetypes:' . implode(',', (array) config('attachments.service_order.photo_mimetypes')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimetypes' => 'The photo must be a JPEG, PNG or WebP image.',
        ];
    }
}
