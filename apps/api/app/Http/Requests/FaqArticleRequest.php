<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FaqArticleRequest extends FormRequest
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
        $article = $this->route('article');
        $presence = $article === null ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('faq_articles', 'slug')->ignore($article?->getKey()),
            ],
            'summary' => ['nullable', 'string', 'max:1000'],
            'content' => [$presence, 'string'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'is_published' => ['sometimes', 'boolean'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:100'],
        ];
    }
}
