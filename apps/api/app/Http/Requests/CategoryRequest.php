<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class CategoryRequest extends FormRequest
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
        $category = $this->route('category');
        $presence = $category === null ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255', $this->uniqueNameRule($category?->getKey())],
            'description' => ['nullable', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Sibling names are unique: the same name is allowed under different parents.
     */
    private function uniqueNameRule(mixed $ignoreId): Unique
    {
        $category = $this->route('category');
        $parentId = $this->has('parent_id') ? $this->input('parent_id') : $category?->parent_id;

        $rule = Rule::unique('categories', 'name')->ignore($ignoreId);

        if ($parentId === null) {
            return $rule->whereNull('parent_id');
        }

        return $rule->where('parent_id', (int) $parentId);
    }
}
