<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Events\AttachmentUploaded;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

if (!class_exists(AttachmentService::class)) {
    /**
     * Stores, serves and removes polymorphic attachments of the current tenant.
     *
     * Files live under `tenants/{tenant id}/attachments/` so tenants never share a storage path,
     * and the metadata table exists only inside each tenant schema.
     */
    final class AttachmentService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        /**
         * @return array<string, class-string<Model>>
         */
        public static function attachables(): array
        {
            return (array) config('attachments.attachables', []);
        }

        public static function disk(): string
        {
            return (string) config('attachments.disk');
        }

        /**
         * Resolves the parent model from its public alias; null when the alias is unknown or the record is missing.
         */
        public static function resolveAttachable(string $type, int $id): ?Model
        {
            $class = static::attachables()[$type] ?? null;

            if ($class === null) {
                return null;
            }

            return $class::query()->find($id);
        }

        /**
         * @return LengthAwarePaginator<int, Attachment>
         */
        public static function paginateFor(Model $attachable, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            return Attachment::query()
                ->where('attachable_type', $attachable->getMorphClass())
                ->where('attachable_id', $attachable->getKey())
                ->with('uploader:id,name')
                ->orderByDesc('id')
                ->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * @throws Throwable
         */
        public static function store(UploadedFile $file, Model $attachable, ?User $uploader, ?string $kind = null): Attachment
        {
            $disk = static::disk();
            $extension = $file->extension();
            $name = Str::uuid()->toString() . ($extension === '' ? '' : '.' . $extension);
            $directory = static::tenantDirectory() . '/' . now()->utc()->format('Y/m');

            $path = $file->storeAs($directory, $name, ['disk' => $disk]);

            if ($path === false) {
                throw new RuntimeException('The attachment could not be written to storage.');
            }

            try {
                $attachment = Attachment::query()->create([
                    'attachable_type' => $attachable->getMorphClass(),
                    'attachable_id' => $attachable->getKey(),
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                    'uploaded_by' => $uploader?->getKey(),
                    'kind' => $kind,
                ]);
            } catch (Throwable $exception) {
                Storage::disk($disk)->delete($path);

                throw $exception;
            }

            event(new AttachmentUploaded($attachment, $attachable, $uploader));

            return $attachment->load('uploader:id,name');
        }

        public static function delete(Attachment $attachment): void
        {
            $disk = $attachment->disk;
            $path = $attachment->path;

            $attachment->delete();

            static::removeFile($disk, $path);
        }

        /**
         * Removes every attachment (rows and files) of a model, e.g. when the model itself is deleted.
         */
        public static function deleteFor(Model $attachable): void
        {
            $attachments = Attachment::query()
                ->where('attachable_type', $attachable->getMorphClass())
                ->where('attachable_id', $attachable->getKey())
                ->get();

            foreach ($attachments as $attachment) {
                static::delete($attachment);
            }
        }

        public static function exists(Attachment $attachment): bool
        {
            return Storage::disk($attachment->disk)->exists($attachment->path);
        }

        /**
         * Temporary signed URL (S3 pre-signed URL on the production disk).
         *
         * @return array{url: string, expires_at: string}
         */
        public static function temporaryUrl(Attachment $attachment): array
        {
            $expiresAt = now()->utc()->addMinutes((int) config('attachments.url_ttl_minutes', 15));

            $url = Storage::disk($attachment->disk)->temporaryUrl($attachment->path, $expiresAt, [
                'ResponseContentDisposition' => 'attachment; filename="' . addcslashes($attachment->original_name, '"\\') . '"',
            ]);

            return [
                'url' => $url,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        }

        public static function tenantDirectory(): string
        {
            $tenant = tenancy()->tenant;

            if ($tenant === null) {
                throw new RuntimeException('Attachments can only be handled inside a tenant context.');
            }

            return 'tenants/' . $tenant->getTenantKey() . '/attachments';
        }

        private static function removeFile(string $disk, string $path): void
        {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable $exception) {
                Log::warning('Attachment file could not be removed from storage.', [
                    'disk' => $disk,
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
