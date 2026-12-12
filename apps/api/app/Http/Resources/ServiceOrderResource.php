<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\TenantPermission;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Clients never receive the inherited ticket history (it carries internal notes) nor the internal fields.
 *
 * @mixin ServiceOrder
 */
class ServiceOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isStaff = $this->isStaff($request->user());

        $data = [
            'id' => $this->id,
            'code' => $this->code,
            'protocol' => $this->protocol,
            'ticket_id' => $this->ticket_id,
            'customer_id' => $this->customer_id,
            'department_id' => $this->department_id,
            'requester_id' => $this->requester_id,
            'technician_id' => $this->technician_id,
            'status' => $this->status->value,
            'title' => $this->title,
            'description' => $this->description,
            'address' => $this->address,
            'scheduled_for' => $this->scheduled_for?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'has_signature' => $this->client_signature_path !== null,
            'client_signer_name' => $this->client_signer_name,
            'client_signed_at' => $this->client_signed_at?->toIso8601String(),
            'report_available' => $this->report_pdf_path !== null,
            'report_generated_at' => $this->report_pdf_generated_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'ticket' => $this->whenLoaded('ticket', fn (): ?array => $this->ticket === null ? null : [
                'id' => $this->ticket->id,
                'code' => $this->ticket->code,
                'protocol' => $this->ticket->protocol,
                'title' => $this->ticket->title,
                'status' => $this->ticket->status->value,
            ]),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
            ]),
            'technician' => $this->whenLoaded('technician', fn (): ?array => $this->technician === null ? null : [
                'id' => $this->technician->id,
                'name' => $this->technician->name,
            ]),
        ];

        if (!$isStaff) {
            return $data;
        }

        return array_merge($data, [
            'ticket_history' => $this->ticket_history ?? [],
            'conversion_justification' => $this->conversion_justification,
            'cancellation_reason' => $this->cancellation_reason,
            'technical_report' => $this->technical_report,
            'checklist' => $this->checklist,
            'department' => $this->whenLoaded('department', fn (): ?array => $this->department === null ? null : [
                'id' => $this->department->id,
                'name' => $this->department->name,
            ]),
            'created_by' => $this->whenLoaded('creator', fn (): ?array => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
        ]);
    }

    private function isStaff(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->checkPermissionTo(TenantPermission::SERVICE_ORDERS_VIEW_ANY->value)
            || $user->checkPermissionTo(TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED->value);
    }
}
