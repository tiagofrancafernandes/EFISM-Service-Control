<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\ServiceOrderPhotoKind;
use App\Enums\ServiceOrderStatus;
use App\Models\Attachment;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

if (!class_exists(ServiceOrderExecutionService::class)) {
    /**
     * Field execution of a service order: draft (report and checklist), before/after photos, client
     * signature and the readiness rules that must hold before the order can be completed.
     *
     * Every write locks the order row and only works while the order is `in_progress`; a completed order
     * answers 409 (it is final), any other status answers 422.
     */
    final class ServiceOrderExecutionService
    {
        private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

        private const SIGNATURE_MAX_DIMENSION = 4000;

        /**
         * Validation rules of the checklist (a simple JSON schema): a list of items, each with a label,
         * a checked flag, an optional `required` flag, an optional note and an optional client side id.
         *
         * @return array<string, mixed>
         */
        public static function checklistRules(string $field = 'checklist'): array
        {
            return [
                $field => ['sometimes', 'nullable', 'array', 'max:' . (int) config('attachments.service_order.checklist_max_items')],
                $field . '.*' => ['array:id,label,checked,required,note'],
                $field . '.*.id' => ['sometimes', 'nullable', 'string', 'max:64'],
                $field . '.*.label' => ['required', 'string', 'max:255'],
                $field . '.*.checked' => ['required', 'boolean'],
                $field . '.*.required' => ['sometimes', 'boolean'],
                $field . '.*.note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ];
        }

        /**
         * @param array<int|string, mixed> $items
         *
         * @return list<array{id: ?string, label: string, checked: bool, required: bool, note: ?string}>
         */
        public static function normalizeChecklist(array $items): array
        {
            $normalized = [];

            foreach ($items as $item) {
                $normalized[] = [
                    'id' => isset($item['id']) ? (string) $item['id'] : null,
                    'label' => (string) $item['label'],
                    'checked' => (bool) $item['checked'],
                    'required' => (bool) ($item['required'] ?? false),
                    'note' => isset($item['note']) ? (string) $item['note'] : null,
                ];
            }

            return $normalized;
        }

        /**
         * Saves the technical report and/or checklist; only the keys present in `$data` are touched.
         *
         * @param array<string, mixed> $data technical_report, checklist
         *
         * @throws Throwable
         */
        public static function saveDraft(ServiceOrder $order, array $data): ServiceOrder
        {
            return DB::transaction(static function () use ($order, $data): ServiceOrder {
                $locked = static::lockForExecution($order);

                static::applyDraft($locked, $data);

                $locked->save();

                return $locked->load(ServiceOrderService::RELATIONS);
            });
        }

        /**
         * @param array<string, mixed> $data technical_report, checklist
         */
        public static function applyDraft(ServiceOrder $order, array $data): void
        {
            if (array_key_exists('technical_report', $data)) {
                $report = $data['technical_report'] === null ? null : trim((string) $data['technical_report']);
                $order->technical_report = $report === '' ? null : $report;
            }

            if (array_key_exists('checklist', $data)) {
                $order->checklist = $data['checklist'] === null ? null : static::normalizeChecklist((array) $data['checklist']);
            }
        }

        /**
         * @throws ValidationException
         * @throws Throwable
         */
        public static function addPhoto(ServiceOrder $order, UploadedFile $file, ServiceOrderPhotoKind $kind, User $uploader): Attachment
        {
            return DB::transaction(static function () use ($order, $file, $kind, $uploader): Attachment {
                $locked = static::lockForExecution($order);

                $count = $locked->attachments()->where('kind', $kind->value)->count();

                if ($count >= (int) config('attachments.service_order.max_photos_per_kind')) {
                    throw ValidationException::withMessages([
                        'file' => ['The limit of ' . $kind->value . ' photos for this service order was reached.'],
                    ]);
                }

                return AttachmentService::store($file, $locked, $uploader, $kind->value);
            });
        }

        /**
         * @throws Throwable
         */
        public static function removePhoto(ServiceOrder $order, Attachment $photo): void
        {
            DB::transaction(static function () use ($order, $photo): void {
                static::lockForExecution($order);

                AttachmentService::delete($photo);
            });
        }

        /**
         * Stores the client signature (PNG, plain base64 or a `data:image/png;base64,` URI), replacing any
         * previous one, and the name of whoever signed.
         *
         * @throws ValidationException
         * @throws Throwable
         */
        public static function saveSignature(ServiceOrder $order, string $encoded, string $signerName): ServiceOrder
        {
            $binary = static::decodeSignature($encoded);

            return DB::transaction(static function () use ($order, $binary, $signerName): ServiceOrder {
                $locked = static::lockForExecution($order);

                $previousPath = $locked->client_signature_path;
                $path = static::signatureDirectory($locked) . '/signature-' . Str::uuid()->toString() . '.png';

                if (!Storage::disk(AttachmentService::disk())->put($path, $binary)) {
                    throw new RuntimeException('The signature could not be written to storage.');
                }

                try {
                    $locked->client_signature_path = $path;
                    $locked->client_signer_name = trim($signerName);
                    $locked->client_signed_at = now()->utc();
                    $locked->save();
                } catch (Throwable $exception) {
                    Storage::disk(AttachmentService::disk())->delete($path);

                    throw $exception;
                }

                static::discardFile($previousPath);

                return $locked->load(ServiceOrderService::RELATIONS);
            });
        }

        /**
         * Conditions to complete: technical report, client signature and every required checklist item checked.
         *
         * @throws ValidationException
         */
        public static function guardReadyToComplete(ServiceOrder $order): void
        {
            $errors = [];

            if ($order->technical_report === null || trim($order->technical_report) === '') {
                $errors['technical_report'] = ['The technical report is required to complete the service order.'];
            }

            if ($order->client_signature_path === null) {
                $errors['signature'] = ['The client signature is required to complete the service order.'];
            }

            if (static::pendingRequiredItems($order) !== []) {
                $errors['checklist'] = ['Every required checklist item must be checked: ' . implode(', ', static::pendingRequiredItems($order)) . '.'];
            }

            if ($errors === []) {
                return;
            }

            throw ValidationException::withMessages($errors);
        }

        /**
         * @return list<string> labels of the required items still unchecked
         */
        public static function pendingRequiredItems(ServiceOrder $order): array
        {
            $pending = [];

            foreach ((array) $order->checklist as $item) {
                if (($item['required'] ?? false) && !($item['checked'] ?? false)) {
                    $pending[] = (string) $item['label'];
                }
            }

            return $pending;
        }

        /**
         * Locks the order and checks it can still be executed.
         *
         * @throws ValidationException
         */
        public static function lockForExecution(ServiceOrder $order): ServiceOrder
        {
            $locked = ServiceOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            static::guardInProgress($locked);

            return $locked;
        }

        /**
         * @throws ValidationException
         */
        public static function guardInProgress(ServiceOrder $order): void
        {
            static::guardNotCompleted($order);

            if ($order->status === ServiceOrderStatus::IN_PROGRESS) {
                return;
            }

            throw ValidationException::withMessages([
                'status' => ['The service order must be in progress (current status: ' . $order->status->value . ').'],
            ]);
        }

        /**
         * A completed order is final: the conflict is reported as 409 instead of a validation error.
         */
        public static function guardNotCompleted(ServiceOrder $order): void
        {
            if ($order->status !== ServiceOrderStatus::COMPLETED) {
                return;
            }

            throw new ConflictHttpException('The service order is already completed.');
        }

        public static function orderDirectory(ServiceOrder $order): string
        {
            return AttachmentService::tenantDirectory() . '/service-orders/' . $order->code;
        }

        public static function discardFile(?string $path): void
        {
            if ($path === null || $path === '') {
                return;
            }

            try {
                Storage::disk(AttachmentService::disk())->delete($path);
            } catch (Throwable $exception) {
                Log::warning('Service order file could not be removed from storage.', [
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        private static function signatureDirectory(ServiceOrder $order): string
        {
            return static::orderDirectory($order);
        }

        /**
         * @throws ValidationException
         */
        private static function decodeSignature(string $encoded): string
        {
            $payload = preg_replace('/^data:image\/png;base64,/i', '', trim($encoded)) ?? '';
            $binary = base64_decode($payload, true);

            if ($binary === false || $binary === '' || !str_starts_with($binary, static::PNG_SIGNATURE)) {
                throw static::invalidSignature('The signature must be a base64 encoded PNG image.');
            }

            if (strlen($binary) > (int) config('attachments.service_order.signature_max_kb') * 1024) {
                throw static::invalidSignature('The signature image is too large.');
            }

            try {
                $info = getimagesizefromstring($binary);
            } catch (Throwable) {
                throw static::invalidSignature('The signature is not a valid PNG image.');
            }

            if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] < 1 || $info[1] < 1) {
                throw static::invalidSignature('The signature is not a valid PNG image.');
            }

            if ($info[0] > static::SIGNATURE_MAX_DIMENSION || $info[1] > static::SIGNATURE_MAX_DIMENSION) {
                throw static::invalidSignature('The signature image dimensions are too large.');
            }

            return $binary;
        }

        private static function invalidSignature(string $message): ValidationException
        {
            return ValidationException::withMessages(['signature' => [$message]]);
        }
    }
}
