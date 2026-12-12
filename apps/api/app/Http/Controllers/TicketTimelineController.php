<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TimelineEntryType;
use App\Http\Requests\TimelineMessageRequest;
use App\Http\Resources\TicketTimelineResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domain\TicketTimelineService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TicketTimelineController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Ticket $ticket): AnonymousResourceCollection
    {
        $this->authorize('view', $ticket);

        $filters = $request->validate([
            'type' => ['sometimes', 'nullable'],
            'type.*' => ['string', Rule::enum(TimelineEntryType::class)],
            'order' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . TicketTimelineService::MAX_PER_PAGE],
        ]);

        $this->validateCsvTypes($request);

        /** @var User $user */
        $user = $request->user();

        $entries = TicketTimelineService::paginate(
            $ticket,
            $user,
            $filters,
            (int) $request->input('per_page', TicketTimelineService::DEFAULT_PER_PAGE),
        );

        return TicketTimelineResource::collection($entries);
    }

    public function show(Request $request, Ticket $ticket, int $entry): TicketTimelineResource
    {
        $this->authorize('view', $ticket);

        /** @var User $user */
        $user = $request->user();

        return new TicketTimelineResource(TicketTimelineService::findVisible($ticket, $user, $entry));
    }

    public function reply(TimelineMessageRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('replyPublic', $ticket);

        /** @var User $user */
        $user = $request->user();

        $entry = TicketTimelineService::reply(
            $ticket,
            $user,
            (string) $request->input('content'),
            $request->file('attachments', []),
        );

        return (new TicketTimelineResource($entry))->response()->setStatusCode(201);
    }

    public function note(TimelineMessageRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('replyInternal', $ticket);

        /** @var User $user */
        $user = $request->user();

        $entry = TicketTimelineService::addInternalNote(
            $ticket,
            $user,
            (string) $request->input('content'),
            $request->file('attachments', []),
        );

        return (new TicketTimelineResource($entry))->response()->setStatusCode(201);
    }

    /**
     * `type` also accepts a comma separated list (`?type=public_reply,status_change`).
     */
    private function validateCsvTypes(Request $request): void
    {
        $value = $request->input('type');

        if (!is_string($value) || $value === '') {
            return;
        }

        $request->validate([
            'type' => [static function (string $attribute, mixed $given, \Closure $fail): void {
                foreach (explode(',', (string) $given) as $item) {
                    if (!in_array(trim($item), TimelineEntryType::values(), true)) {
                        $fail('The selected ' . $attribute . ' is invalid.');
                    }
                }
            }],
        ]);
    }
}
