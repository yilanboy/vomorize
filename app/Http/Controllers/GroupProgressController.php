<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DetermineGroupStatus;
use App\Actions\GetNextReadyReviewGroup;
use App\Actions\NormalizeTimeZone;
use App\Actions\RecordTodayCheckIn;
use App\Actions\SaveGroupQuizProgress;
use App\Data\GroupProgressData;
use App\Http\Requests\SaveGroupProgressRequest;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class GroupProgressController extends Controller
{
    /**
     * Save group quiz progress for the authenticated user.
     */
    public function store(
        SaveGroupProgressRequest $request,
        Group $group,
        SaveGroupQuizProgress $saveGroupQuizProgress,
        RecordTodayCheckIn $recordTodayCheckIn,
        NormalizeTimeZone $normalizeTimeZone,
        DetermineGroupStatus $determineGroupStatus,
        GetNextReadyReviewGroup $getNextReadyReviewGroup,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $score = (int) $validated['score'];
        $now = now();
        $timezone = $normalizeTimeZone->handle($request->cookie('timezone'));

        $learningProgress = $saveGroupQuizProgress->handle($user, $group, $score, $now);

        if ($learningProgress->wasRecentlyCreated || $learningProgress->wasChanged()) {
            $recordTodayCheckIn->handle($user, $timezone, $now);
        }

        ['status' => $status, 'cooldown_remaining_seconds' => $cooldownRemainingSeconds] = $determineGroupStatus->handle(
            $learningProgress,
            $now,
        );
        $progress = GroupProgressData::fromModel($learningProgress, $status, $cooldownRemainingSeconds);
        $nextReadyGroup = $getNextReadyReviewGroup->handle($user, $group, $now);

        return response()->json([
            'progress' => $progress->toArray(),
            'next_ready_group' => $nextReadyGroup,
        ]);
    }
}
