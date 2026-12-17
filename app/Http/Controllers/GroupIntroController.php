<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateStage1Session;
use App\Actions\GetGroupDetail;
use App\Actions\GetGroupProgress;
use App\Actions\GetNextReadyReviewGroup;
use App\Http\Resources\GroupResource;
use App\Http\Resources\VocabularyResource;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupIntroController extends Controller
{
    /**
     * Display the stage 1 vocabulary intro and quiz session.
     */
    public function show(
        Request $request,
        Group $group,
        GetGroupDetail $getGroupDetail,
        GenerateStage1Session $generateStage1Session,
        GetGroupProgress $getGroupProgress,
        GetNextReadyReviewGroup $getNextReadyReviewGroup,
    ): Response|RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();

        if ($user instanceof User && ! $request->session()->get('quiz_completed')) {
            $progress = $getGroupProgress->handle($group, $user);
            if ($progress['stage'] > LearningProgress::STAGE_UNSTARTED) {
                return redirect()->route('groups.show', $group);
            }
        }

        $detail = $getGroupDetail->handle($group);

        return Inertia::render('groups/intro/Page', [
            'group' => GroupResource::make($detail['group']),
            'session' => function () use ($generateStage1Session, $group): array {
                $session = $generateStage1Session->handle($group);
                $session['steps'] = VocabularyResource::mapSessionSteps($session['steps']);

                return $session;
            },
            'progress' => $user instanceof User ? $getGroupProgress->handle($group, $user) : null,
            'nextReadyGroup' => $user instanceof User ? $getNextReadyReviewGroup->handle($user, $group) : null,
        ]);
    }
}
