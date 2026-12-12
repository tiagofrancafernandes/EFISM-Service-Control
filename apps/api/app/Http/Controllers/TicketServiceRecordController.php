<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ServiceRecordRequest;
use App\Http\Resources\ServiceRecordResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Domain\ServiceRecordService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TicketServiceRecordController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Ticket $ticket): AnonymousResourceCollection
    {
        $this->authorize('viewServiceRecords', $ticket);

        $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . ServiceRecordService::MAX_PER_PAGE],
        ]);

        $records = ServiceRecordService::paginate(
            $ticket,
            (int) $request->input('per_page', ServiceRecordService::DEFAULT_PER_PAGE),
        );

        return ServiceRecordResource::collection($records)
            ->additional(['total_minutes' => ServiceRecordService::totalMinutes($ticket)]);
    }

    public function store(ServiceRecordRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('createServiceRecord', $ticket);

        /** @var User $user */
        $user = $request->user();

        $record = ServiceRecordService::record($ticket, $user, [
            'channel' => (string) $request->input('channel'),
            'minutes_spent' => (int) $request->input('minutes_spent'),
            'summary' => (string) $request->input('summary'),
        ]);

        return (new ServiceRecordResource($record))->response()->setStatusCode(201);
    }
}
