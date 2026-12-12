<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Concerns\HasAttachments;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Tags\HasTags;

class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasAttachments;
    use HasFactory;
    use HasTags;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'protocol',
        'code',
        'public_token',
        'title',
        'description',
        'status',
        'priority',
        'department_id',
        'category_id',
        'customer_id',
        'requester_id',
        'assignee_id',
        'sla_first_response_due_at',
        'sla_resolution_due_at',
        'sla_paused_at',
        'sla_policy_id',
        'sla_paused_minutes',
        'sla_first_response_breached_at',
        'sla_resolution_breached_at',
        'first_responded_at',
        'resolved_at',
        'closed_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'public_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'department_id' => 'integer',
            'category_id' => 'integer',
            'customer_id' => 'integer',
            'requester_id' => 'integer',
            'assignee_id' => 'integer',
            'sla_first_response_due_at' => 'datetime',
            'sla_resolution_due_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_policy_id' => 'integer',
            'sla_paused_minutes' => 'integer',
            'sla_first_response_breached_at' => 'datetime',
            'sla_resolution_breached_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<SlaPolicy, $this>
     */
    public function slaPolicy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class, 'sla_policy_id');
    }

    /**
     * @return HasMany<TicketTimeline, $this>
     */
    public function timeline(): HasMany
    {
        return $this->hasMany(TicketTimeline::class);
    }

    /**
     * @return HasMany<ServiceRecord, $this>
     */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(ServiceRecord::class);
    }

    /**
     * @return HasMany<ServiceOrder, $this>
     */
    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }
}
