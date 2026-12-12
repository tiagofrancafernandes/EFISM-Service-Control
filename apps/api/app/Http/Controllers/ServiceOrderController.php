<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ServiceOrderStatus;
use App\Http\Requests\ServiceOrderConversionRequest;
use App\Http\Requests\ServiceOrderPhotoRequest;
use App\Http\Requests\ServiceOrderProgressRequest;
use App\Http\Requests\ServiceOrderScheduleRequest;
use App\Http\Requests\ServiceOrderSignatureRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\ServiceOrderResource;
use App\Models\Attachment;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use App\Enums\ServiceOrderPhotoKind;
use App\Services\Domain\AttachmentService;
use App\Services\Domain\ServiceOrderConversionService;
use App\Services\Domain\ServiceOrderExecutionService;
use App\Services\Domain\ServiceOrderPdfService;
use App\Services\Domain\ServiceOrderService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function draft(ServiceOrderProgressRequest $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('execute', $serviceOrder);

        return new ServiceOrderResource(ServiceOrderExecutionService::saveDraft($serviceOrder, $request->validated()));
    }

    public function photos(ServiceOrder $serviceOrder): AnonymousResourceCollection
    {
        $this->authorize('viewAny', [Attachment::class, $serviceOrder]);

        $photos = $serviceOrder->photos()->with('uploader:id,name')->orderBy('id')->get();

        return AttachmentResource::collection($photos);
    }

    public function storePhoto(ServiceOrderPhotoRequest $request, ServiceOrder $serviceOrder): JsonResponse
    {
        $this->authorize('execute', $serviceOrder);

        /** @var User $user */
        $user = $request->user();

        $photo = ServiceOrderExecutionService::addPhoto(
            $serviceOrder,
            $request->file('file'),
            ServiceOrderPhotoKind::from((string) $request->input('kind')),
            $user,
        );

        return (new AttachmentResource($photo))->response()->setStatusCode(201);
    }

    public function destroyPhoto(ServiceOrder $serviceOrder, Attachment $attachment): JsonResponse
    {
        $this->authorize('execute', $serviceOrder);

        $belongsToOrder = $attachment->kind !== null
            && $attachment->attachable_type === $serviceOrder->getMorphClass()
            && (int) $attachment->attachable_id === (int) $serviceOrder->getKey();

        abort_unless($belongsToOrder, 404);

        ServiceOrderExecutionService::removePhoto($serviceOrder, $attachment);

        return response()->json(['message' => 'Photo deleted.']);
    }

    public function signature(ServiceOrderSignatureRequest $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('execute', $serviceOrder);

        $order = ServiceOrderExecutionService::saveSignature(
            $serviceOrder,
            (string) $request->input('signature'),
            (string) $request->input('signer_name'),
        );

        return new ServiceOrderResource($order);
    }

    public function complete(ServiceOrderProgressRequest $request, ServiceOrder $serviceOrder): ServiceOrderResource
    {
        $this->authorize('execute', $serviceOrder);

        /** @var User $user */
        $user = $request->user();

        return new ServiceOrderResource(ServiceOrderService::complete($serviceOrder, $user, $request->validated()));
    }

    public function pdf(ServiceOrder $serviceOrder): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $serviceOrder);

        $path = ServiceOrderPdfService::ensureStored($serviceOrder);

        if ($path === null) {
            return response()->json(['message' => 'The service order report is not available yet.'], 404);
        }

        return Storage::disk(AttachmentService::disk())->download($path, $serviceOrder->code . '.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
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
