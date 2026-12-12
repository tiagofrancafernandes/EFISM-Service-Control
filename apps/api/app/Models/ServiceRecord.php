<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceChannel;
use App\Models\Concerns\IsImmutable;
use Database\Factories\ServiceRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only registry of a service (atendimento) performed on a ticket: channel, time spent and summary.
 */
class ServiceRecord extends Model
{
    /** @use HasFactory<ServiceRecordFactory> */
    use HasFactory;
    use IsImmutable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ticket_id',
        'channel',
        'minutes_spent',
        'summary',
        'author_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => ServiceChannel::class,
            'minutes_spent' => 'integer',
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
}
