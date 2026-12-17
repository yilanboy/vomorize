<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GetGroupDetail;
use App\Actions\GetGroupProgress;
use App\Actions\GetGroupVocabularies;
use App\Http\Resources\GroupResource;
use App\Models\Group;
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
        $progress = $user instanceof User ? $getGroupProgress->handle($group, $user) : null;

        if ($progress !== null && $progress->isUnstarted()) {
            return redirect()->route('groups.intro', $group);
        }

        $detail = $getGroupDetail->handle($group, includeAdjacent: true);
        $vocabularies = $getGroupVocabularies->handle($group);
        $detail['group']->setAttribute('vocabularies_count', count($vocabularies));

        return Inertia::render('groups/show/Page', [
            'group' => GroupResource::make($detail['group'])
                ->withAdjacentGroups($detail['prev_group_id'], $detail['next_group_id']),
            'vocabularies' => $vocabularies,
            'progress' => $progress,
        ]);
    }
}
