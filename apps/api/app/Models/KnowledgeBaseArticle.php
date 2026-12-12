<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Tags\HasTags;

class KnowledgeBaseArticle extends Model
{
    use HasFactory;
    use HasTags;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'group_id',
        'author_id',
        'title',
        'slug',
        'summary',
        'content',
        'is_published',
        'views_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'views_count' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseGroup::class, 'group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
