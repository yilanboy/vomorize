<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GetActionCenterQueue;
use App\Actions\GetDashboardKpis;
use App\Actions\NormalizeTimeZone;
use App\Models\LearningProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    /**
     * Display the user's learning dashboard.
     */
    public function index(
        Request $request,
        GetDashboardKpis $getDashboardKpis,
        GetActionCenterQueue $getActionCenterQueue,
        NormalizeTimeZone $normalizeTimeZone,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $now = now();
        $timezone = $normalizeTimeZone->handle($request->cookie('timezone'));

        /** @var Collection<int, LearningProgress> $userProgress */
        $userProgress = $user->learningProgress()
            ->with(['group.level.translation'])
            ->get();

        return Inertia::render('dashboard/Page', [
            'stats' => [
                'is_empty_state' => $userProgress->isEmpty(),
                'kpis' => $getDashboardKpis->handle($user, $userProgress, $timezone, $now),
                'action_center' => $getActionCenterQueue->handle($userProgress, $now),
            ],
        ]);
    }
}
