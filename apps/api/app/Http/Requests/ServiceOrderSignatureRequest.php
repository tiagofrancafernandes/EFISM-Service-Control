<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;

class ServiceOrderSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('service_order');

        return $order instanceof ServiceOrder && ($this->user()?->can('execute', $order) ?? false);
    }

    /**
     * The image itself is checked by the service (PNG signature, size and dimensions).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signature' => ['required', 'string'],
            'signer_name' => ['required', 'string', 'max:150'],
        ];
    }
}
