<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\User;
use App\Services\Domain\AttachmentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'attachable_type' => ['required', 'string', Rule::in(array_keys(AttachmentService::attachables()))],
            'attachable_id' => ['required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . AttachmentService::MAX_PER_PAGE],
        ]);

        $attachable = $this->resolveAttachable(
            (string) $request->input('attachable_type'),
            (int) $request->input('attachable_id'),
        );

        $this->authorize('viewAny', [Attachment::class, $attachable]);

        $attachments = AttachmentService::paginateFor(
            $attachable,
            (int) $request->input('per_page', AttachmentService::DEFAULT_PER_PAGE),
        );

        return AttachmentResource::collection($attachments);
    }

    public function store(AttachmentRequest $request): JsonResponse
    {
        $attachable = $this->resolveAttachable(
            (string) $request->input('attachable_type'),
            (int) $request->input('attachable_id'),
        );

        $this->authorize('create', [Attachment::class, $attachable]);

        /** @var User $user */
        $user = $request->user();

        $attachment = AttachmentService::store($request->file('file'), $attachable, $user);

        return (new AttachmentResource($attachment))->response()->setStatusCode(201);
    }

    public function show(Attachment $attachment): AttachmentResource
    {
        $this->authorize('view', $attachment);

        return new AttachmentResource($attachment->load('uploader:id,name'));
    }

    /**
     * Streams the file through the API, so access is always checked against the authenticated user.
     */
    public function download(Attachment $attachment): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $attachment);

        if (!AttachmentService::exists($attachment)) {
            return response()->json(['message' => 'The attachment file is no longer available.'], 404);
        }

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    }

    /**
     * Short-lived pre-signed URL, to be opened directly by browsers and mobile clients.
     */
    public function temporaryUrl(Attachment $attachment): JsonResponse
    {
        $this->authorize('view', $attachment);

        if (!AttachmentService::exists($attachment)) {
            return response()->json(['message' => 'The attachment file is no longer available.'], 404);
        }

        return response()->json(['data' => AttachmentService::temporaryUrl($attachment)]);
    }

    public function destroy(Attachment $attachment): JsonResponse
    {
        $this->authorize('delete', $attachment);

        AttachmentService::delete($attachment);

        return response()->json(['message' => 'Attachment deleted.']);
    }

    /**
     * @throws ValidationException
     */
    private function resolveAttachable(string $type, int $id): Model
    {
        $attachable = AttachmentService::resolveAttachable($type, $id);

        if ($attachable === null) {
            throw ValidationException::withMessages([
                'attachable_id' => ['The selected record does not exist.'],
            ]);
        }

        return $attachable;
    }
}
