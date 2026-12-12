<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\SlaBusinessHours;
use App\Http\Requests\SlaBusinessHoursRequest;
use App\Models\SlaPolicy;
use App\Services\Domain\SlaSettingsService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class SlaBusinessHoursController extends Controller
{
    use AuthorizesRequests;

    public function show(): JsonResponse
    {
        $this->authorize('viewBusinessHours', SlaPolicy::class);

        return $this->respond(SlaSettingsService::businessHours(), SlaSettingsService::isConfigured());
    }

    public function update(SlaBusinessHoursRequest $request): JsonResponse
    {
        $this->authorize('updateBusinessHours', SlaPolicy::class);

        /** @var array{timezone: string, working_days: list<int>, start_time: string, end_time: string, warning_threshold_percent?: int} $data */
        $data = $request->validated();

        return $this->respond(SlaSettingsService::update($data), true);
    }

    private function respond(SlaBusinessHours $hours, bool $isConfigured): JsonResponse
    {
        return response()->json([
            'data' => [
                'timezone' => $hours->timezone,
                'working_days' => $hours->workingDays,
                'start_time' => sprintf('%02d:%02d', intdiv($hours->startMinute, 60), $hours->startMinute % 60),
                'end_time' => sprintf('%02d:%02d', intdiv($hours->endMinute, 60), $hours->endMinute % 60),
                'warning_threshold_percent' => $hours->warningThresholdPercent,
                'is_configured' => $isConfigured,
            ],
        ]);
    }
}
