<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateReviewQuizSession;
use App\Actions\GetGroupDetail;
use App\Actions\GetGroupProgress;
use App\Actions\GetNextReadyReviewGroup;
use App\Enums\GroupStatus;
use App\Http\Resources\GroupResource;
use App\Http\Resources\VocabularyResource;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupQuizController extends Controller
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
        GetNextReadyReviewGroup $getNextReadyReviewGroup,
    ): Response|RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();

        if ($user instanceof User && ! $request->session()->get('quiz_completed')) {
            $progress = $getGroupProgress->handle($group, $user);
            if ($progress['stage'] <= LearningProgress::STAGE_UNSTARTED) {
                return redirect()->route('groups.intro', $group);
            }

            if ($progress['status'] === GroupStatus::Cooldown->value) {
                return redirect()->route('groups.show', $group);
            }
        }

        $detail = $getGroupDetail->handle($group);

        return Inertia::render('groups/quiz/Page', [
            'group' => GroupResource::make($detail['group']),
            'session' => function () use ($generateReviewQuizSession, $group): array {
                $session = $generateReviewQuizSession->handle($group);
                $session['steps'] = VocabularyResource::mapSessionSteps($session['steps']);

                return $session;
            },
            'progress' => $user instanceof User ? $getGroupProgress->handle($group, $user) : null,
            'nextReadyGroup' => $user instanceof User ? $getNextReadyReviewGroup->handle($user, $group) : null,
        ]);
    }
}
