<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\ServiceOrderPhotoKind;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\ServiceOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

if (!class_exists(ServiceOrderPdfService::class)) {
    /**
     * Builds the service order report (comprovante) as a PDF and keeps it on the tenant storage.
     *
     * The document is a pure function of the order data (customer, service, checklist, photos, signature,
     * protocol), so it can always be regenerated; the generation time is the stored `report_pdf_generated_at`.
     */
    final class ServiceOrderPdfService
    {
        private const PHOTO_MAX_EDGE = 1000;

        private const DATE_FORMAT = 'Y-m-d H:i';

        /**
         * Renders the PDF bytes without touching storage.
         *
         * @throws Throwable
         */
        public static function render(ServiceOrder $order): string
        {
            $order->loadMissing(['ticket:id,code,protocol,title', 'customer', 'technician:id,name']);

            $pdf = Pdf::loadView('pdf.service-order', static::viewData($order))
                ->setPaper('a4')
                ->setOption(['isRemoteEnabled' => false]);

            return $pdf->output();
        }

        /**
         * Renders the PDF, writes it to the tenant directory and links it to the order (`report_pdf_path`).
         * The caller decides when the order is saved; a previous file is discarded.
         *
         * @throws Throwable
         */
        public static function generate(ServiceOrder $order): string
        {
            $content = static::render($order);

            $path = ServiceOrderExecutionService::orderDirectory($order) . '/' . $order->code . '.pdf';

            if (!Storage::disk(AttachmentService::disk())->put($path, $content)) {
                throw new RuntimeException('The service order PDF could not be written to storage.');
            }

            $order->report_pdf_path = $path;
            $order->report_pdf_generated_at = now()->utc();

            return $path;
        }

        /**
         * Path of the stored PDF, regenerating it when the file is missing from storage.
         * Returns null while the order has not been completed.
         *
         * @throws Throwable
         */
        public static function ensureStored(ServiceOrder $order): ?string
        {
            if ($order->report_pdf_path === null) {
                return null;
            }

            $disk = Storage::disk(AttachmentService::disk());

            if ($disk->exists($order->report_pdf_path)) {
                return $order->report_pdf_path;
            }

            $path = static::generate($order);
            $order->save();

            return $path;
        }

        /**
         * @return array<string, mixed>
         */
        public static function viewData(ServiceOrder $order): array
        {
            $customer = $order->customer;

            return [
                'order' => $order,
                'ticket' => $order->ticket,
                'customer' => $customer,
                'customerAddress' => static::customerAddress($customer),
                'technician' => $order->technician,
                'checklist' => (array) $order->checklist,
                'signature' => static::signatureDataUri($order),
                'beforePhotos' => static::photoDataUris($order, ServiceOrderPhotoKind::BEFORE),
                'afterPhotos' => static::photoDataUris($order, ServiceOrderPhotoKind::AFTER),
                'dates' => [
                    'scheduled_for' => static::formatDate($order->scheduled_for),
                    'started_at' => static::formatDate($order->started_at),
                    'completed_at' => static::formatDate($order->completed_at),
                    'signed_at' => static::formatDate($order->client_signed_at),
                ],
            ];
        }

        private static function formatDate(?CarbonInterface $moment): string
        {
            if ($moment === null) {
                return '-';
            }

            return $moment->copy()->utc()->format(static::DATE_FORMAT) . ' UTC';
        }

        private static function customerAddress(?Customer $customer): string
        {
            if ($customer === null) {
                return '';
            }

            $street = trim(implode(', ', array_filter([
                $customer->address_street,
                $customer->address_number,
                $customer->address_complement,
            ])));

            return trim(implode(' - ', array_filter([
                $street,
                $customer->address_district,
                trim(implode('/', array_filter([$customer->address_city, $customer->address_state]))),
                $customer->address_zipcode,
            ])));
        }

        private static function signatureDataUri(ServiceOrder $order): ?string
        {
            if ($order->client_signature_path === null) {
                return null;
            }

            $disk = Storage::disk(AttachmentService::disk());

            if (!$disk->exists($order->client_signature_path)) {
                return null;
            }

            return 'data:image/png;base64,' . base64_encode((string) $disk->get($order->client_signature_path));
        }

        /**
         * @return list<array{uri: string, name: string}>
         */
        private static function photoDataUris(ServiceOrder $order, ServiceOrderPhotoKind $kind): array
        {
            $photos = $order->attachments()->where('kind', $kind->value)->orderBy('id')->get();
            $uris = [];

            foreach ($photos as $photo) {
                $uri = static::photoDataUri($photo);

                if ($uri === null) {
                    continue;
                }

                $uris[] = ['uri' => $uri, 'name' => $photo->original_name];
            }

            return $uris;
        }

        /**
         * Photos are downscaled and re-encoded as JPEG so a few phone pictures do not produce a huge PDF.
         */
        private static function photoDataUri(Attachment $photo): ?string
        {
            $disk = Storage::disk($photo->disk);

            if (!$disk->exists($photo->path)) {
                return null;
            }

            $binary = (string) $disk->get($photo->path);

            try {
                $source = imagecreatefromstring($binary);
            } catch (Throwable) {
                return null;
            }

            if ($source === false) {
                return null;
            }

            $scaled = static::downscale($source);

            ob_start();
            imagejpeg($scaled, null, 80);
            $jpeg = (string) ob_get_clean();

            return 'data:image/jpeg;base64,' . base64_encode($jpeg);
        }

        private static function downscale(\GdImage $source): \GdImage
        {
            $width = imagesx($source);
            $height = imagesy($source);
            $longest = max($width, $height);

            if ($longest <= static::PHOTO_MAX_EDGE) {
                return static::flatten($source, $width, $height);
            }

            $ratio = static::PHOTO_MAX_EDGE / $longest;
            $target = static::flatten($source, (int) round($width * $ratio), (int) round($height * $ratio), $width, $height);

            return $target;
        }

        /**
         * Copies the source onto a white canvas (JPEG has no alpha channel).
         */
        private static function flatten(\GdImage $source, int $width, int $height, ?int $sourceWidth = null, ?int $sourceHeight = null): \GdImage
        {
            $canvas = imagecreatetruecolor(max($width, 1), max($height, 1));
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled(
                $canvas,
                $source,
                0,
                0,
                0,
                0,
                max($width, 1),
                max($height, 1),
                $sourceWidth ?? $width,
                $sourceHeight ?? $height,
            );

            return $canvas;
        }
    }
}
