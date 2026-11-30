<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\NormalizeTimeZone;
use App\Actions\RecordTodayCheckIn;
use App\Actions\SaveGroupQuizProgress;
use App\Http\Requests\SaveGroupProgressRequest;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class GroupProgressController extends Controller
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
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $score = (int) $validated['score'];
        $now = now();
        $timezone = $normalizeTimeZone->handle($request->cookie('timezone'));

        $saveGroupQuizProgress->handle($user, $group, $score, $now);
        $recordTodayCheckIn->handle($user, $now, $timezone);

        $request->session()->flash('quiz_completed', true);

        return back();
    }
}
