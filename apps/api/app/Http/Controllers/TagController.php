<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\TagRequest;
use App\Http\Resources\TagResource;
use App\Services\Domain\TagService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\Tags\Tag;

class TagController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Tag::class);

        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . TagService::MAX_PER_PAGE],
        ]);

        $tags = TagService::paginate(
            $request->input('search'),
            (int) $request->input('per_page', TagService::DEFAULT_PER_PAGE),
        );

        return TagResource::collection($tags);
    }

    public function store(TagRequest $request): JsonResponse
    {
        $this->authorize('create', Tag::class);

        $tag = TagService::create((string) $request->input('name'));

        return (new TagResource($tag->refresh()))->response()->setStatusCode(201);
    }

    public function destroy(Tag $tag): JsonResponse
    {
        $this->authorize('delete', $tag);

        TagService::delete($tag);

        return response()->json(['message' => 'Tag deleted.']);
    }
}
