<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GetGroupDetail;
use App\Actions\GetGroupProgress;
use App\Actions\GetGroupVocabularies;
use App\Http\Resources\GroupResource;
use App\Http\Resources\VocabularyResource;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupController extends Controller
{
    /**
     * Display the group vocabulary list page.
     */
    public function show(
        Request $request,
        Group $group,
        GetGroupDetail $getGroupDetail,
        GetGroupVocabularies $getGroupVocabularies,
        GetGroupProgress $getGroupProgress,
    ): Response|RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();

        if ($user instanceof User) {
            $progress = $getGroupProgress->handle($group, $user);
            if ($progress['stage'] <= LearningProgress::STAGE_UNSTARTED) {
                return redirect()->route('groups.intro', $group);
            }
        }

        $detail = $getGroupDetail->handle($group, includeAdjacent: true);

        return Inertia::render('groups/show/Page', [
            'group' => GroupResource::make($detail['group'])
                ->withAdjacentGroups($detail['prev_group_id'], $detail['next_group_id']),
            'vocabularies' => VocabularyResource::collection($getGroupVocabularies->handle($group)),
            'progress' => $user instanceof User ? $getGroupProgress->handle($group, $user) : null,
        ]);
    }
}
