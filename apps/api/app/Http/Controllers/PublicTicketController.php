<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\PublicTicketResource;
use App\Services\Domain\TicketLookupService;
use App\Services\Domain\TicketTimelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicTicketController extends Controller
{
    /**
     * Protocol plus the secret token or the registered e-mail. Unknown protocols and wrong proofs are
     * indistinguishable (same 404) so protocols cannot be enumerated.
     */
    public function lookup(Request $request): JsonResponse|PublicTicketResource
    {
        $validated = $request->validate([
            'protocol' => ['required', 'string', 'max:30'],
            'email' => ['required_without:token', 'nullable', 'email', 'max:255'],
            'token' => ['required_without:email', 'nullable', 'string', 'max:64'],
        ]);

        $ticket = TicketLookupService::find(
            (string) $validated['protocol'],
            $validated['email'] ?? null,
            $validated['token'] ?? null,
        );

        if ($ticket === null) {
            return response()->json([
                'message' => 'Ticket not found.',
                'code' => 'TICKET_NOT_FOUND',
            ], 404);
        }

        $ticket->setRelation('publicTimeline', TicketTimelineService::publicEntries($ticket));

        return new PublicTicketResource($ticket);
    }
}
