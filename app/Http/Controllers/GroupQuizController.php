<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateReviewQuizSession;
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

final class GroupQuizController extends Controller
{
    /**
     * Display the stage 2~6 vocabulary review quiz session.
     */
    public function show(
        Request $request,
        Group $group,
        GetGroupDetail $getGroupDetail,
        GenerateReviewQuizSession $generateReviewQuizSession,
        GetGroupProgress $getGroupProgress,
    ): Response|RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();
        $progress = $user instanceof User ? $getGroupProgress->handle($group, $user) : null;

        if ($progress !== null) {
            if ($progress->isUnstarted()) {
                return redirect()->route('groups.intro', $group);
            }

            if ($progress->isInCooldown()) {
                return redirect()->route('groups.show', $group);
            }
        }

        return Inertia::render('groups/quiz/Page', [
            'group' => static fn (): GroupResource => GroupResource::make($getGroupDetail->handle($group)),
            'session' => static fn (): QuizSessionData => $generateReviewQuizSession->handle($group),
            'progress' => $progress,
        ]);
    }
}
