<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateIntroSession;
use App\Actions\GetGroupDetail;
use App\Actions\GetGroupProgress;
use App\Data\QuizSessionData;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GroupIntroController extends Controller
{
    /**
     * Display the stage 1 vocabulary intro and quiz session.
     */
    public function show(
        Request $request,
        Group $group,
        GetGroupDetail $getGroupDetail,
        GenerateIntroSession $generateIntroSession,
        GetGroupProgress $getGroupProgress,
    ): Response|RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();
        $progress = $user instanceof User ? $getGroupProgress->handle($group, $user) : null;

        if ($progress !== null && $progress->hasStarted()) {
            return redirect()->route('groups.show', $group);
        }

        return Inertia::render('groups/intro/Page', [
            'group' => static fn (): GroupResource => GroupResource::make($getGroupDetail->handle($group)),
            'session' => static fn (): QuizSessionData => $generateIntroSession->handle($group),
            'progress' => $progress,
        ]);
    }
}
