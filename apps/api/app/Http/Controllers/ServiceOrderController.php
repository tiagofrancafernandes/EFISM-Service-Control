<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ServiceOrderStatus;
use App\Http\Requests\ServiceOrderConversionRequest;
use App\Http\Requests\ServiceOrderScheduleRequest;
use App\Http\Resources\ServiceOrderResource;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domain\ServiceOrderConversionService;
use App\Services\Domain\ServiceOrderService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ServiceOrderController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ServiceOrder::class);

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable'],
            'status.*' => ['string', Rule::enum(ServiceOrderStatus::class)],
            'ticket_id' => ['sometimes', 'integer'],
            'customer_id' => ['sometimes', 'integer'],
            'technician_id' => ['sometimes', 'integer'],
            'scheduled_from' => ['sometimes', 'date'],
            'scheduled_to' => ['sometimes', 'date'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . ServiceOrderService::MAX_PER_PAGE],
        ]);

        $this->validateCsvStatus($request);

        /** @var User $user */
        $user = $request->user();

        $orders = ServiceOrderService::paginate(
            $user,
            $filters,
            (int) $request->input('per_page', ServiceOrderService::DEFAULT_PER_PAGE),
        );

        return ServiceOrderResource::collection($orders);
    }

    public function show(ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('view', $serviceOrder);

        return new ServiceOrderResource($serviceOrder->load(ServiceOrderService::RELATIONS));
    }

    public function convert(ServiceOrderConversionRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('convertToServiceOrder', $ticket);
        $this->authorize('create', ServiceOrder::class);

        /** @var User $user */
        $user = $request->user();

        $order = ServiceOrderConversionService::fromTicket($ticket, $user, $request->validated());

        return (new ServiceOrderResource($order))->response()->setStatusCode(201);
    }

    public function schedule(ServiceOrderScheduleRequest $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('assign', $serviceOrder);

        $order = ServiceOrderService::schedule(
            $serviceOrder,
            (int) $request->input('technician_id'),
            $request->input('scheduled_for'),
        );

        return new ServiceOrderResource($order);
    }

    public function start(Request $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('execute', $serviceOrder);

        /** @var User $user */
        $user = $request->user();

        return new ServiceOrderResource(ServiceOrderService::start($serviceOrder, $user));
    }

    public function complete(Request $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('execute', $serviceOrder);

        $validated = $request->validate([
            'technical_report' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return new ServiceOrderResource(ServiceOrderService::complete($serviceOrder, $user, $validated));
    }

    public function cancel(Request $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('cancel', $serviceOrder);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return new ServiceOrderResource(ServiceOrderService::cancel($serviceOrder, $user, (string) $validated['reason']));
    }

    /**
     * `status` also accepts a comma separated list (`?status=pending,scheduled`).
     */
    private function validateCsvStatus(Request $request): void
    {
        $value = $request->input('status');

        if (!is_string($value) || $value === '') {
            return;
        }

        $request->validate([
            'status' => [static function (string $attribute, mixed $given, \Closure $fail): void {
                foreach (explode(',', (string) $given) as $item) {
                    if (!in_array(trim($item), ServiceOrderStatus::values(), true)) {
                        $fail('The selected ' . $attribute . ' is invalid.');
                    }
                }
            }],
        ]);
    }
}
