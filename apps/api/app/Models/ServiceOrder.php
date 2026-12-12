<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderStatus;
use App\Models\Concerns\HasAttachments;
use Database\Factories\ServiceOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Field service order generated from a ticket. Customer, address, description and history are inherited.
 */
class ServiceOrder extends Model
{
    /** @use HasFactory<ServiceOrderFactory> */
    use HasAttachments;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'protocol',
        'ticket_id',
        'customer_id',
        'department_id',
        'requester_id',
        'technician_id',
        'created_by',
        'status',
        'title',
        'description',
        'address',
        'ticket_history',
        'conversion_justification',
        'scheduled_for',
        'technical_report',
        'checklist',
        'client_signature_path',
        'client_signer_name',
        'client_signed_at',
        'report_pdf_path',
        'report_pdf_generated_at',
        'started_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ServiceOrderStatus::class,
            'ticket_id' => 'integer',
            'customer_id' => 'integer',
            'department_id' => 'integer',
            'requester_id' => 'integer',
            'technician_id' => 'integer',
            'created_by' => 'integer',
            'ticket_history' => 'array',
            'checklist' => 'array',
            'scheduled_for' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'client_signed_at' => 'datetime',
            'report_pdf_generated_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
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
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Before/after photos of the field execution (attachments with a `kind`).
     *
     * @return MorphMany<Attachment, $this>
     */
    public function photos(): MorphMany
    {
        return $this->attachments()->whereNotNull('kind');
    }
}
