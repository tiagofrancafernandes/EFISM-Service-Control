<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TimelineEntryType;
use App\Models\Concerns\IsImmutable;
use Database\Factories\TicketTimelineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One immutable entry of the chronological history of a ticket. Written only by TicketTimelineService.
 */
class TicketTimeline extends Model
{
    /** @use HasFactory<TicketTimelineFactory> */
    use HasFactory;
    use IsImmutable;

    protected $table = 'ticket_timelines';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ticket_id',
        'type',
        'is_internal',
        'content',
        'metadata',
        'author_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TimelineEntryType::class,
            'is_internal' => 'boolean',
            'metadata' => 'array',
            'ticket_id' => 'integer',
            'author_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Files sent together with a reply or note. Entries are never deleted, so no cleanup hook is needed.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Entries a client may see.
     *
     * @param Builder<static> $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_internal', false);
    }
}
