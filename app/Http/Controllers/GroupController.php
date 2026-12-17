<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GetAdjacentGroupIds;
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

final class GroupController extends Controller
{
    public function __construct(
        private readonly GetGroupDetail $getGroupDetail,
        private readonly GetAdjacentGroupIds $getAdjacentGroupIds,
        private readonly GetGroupVocabularies $getGroupVocabularies,
        private readonly GetGroupProgress $getGroupProgress,
    ) {}

    /**
     * Display the group vocabulary list page.
     */
    public function show(Request $request, Group $group): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $progress = $user instanceof User ? $this->getGroupProgress->handle($group, $user) : null;

        if ($progress !== null && $progress->isUnstarted()) {
            return redirect()->route('groups.intro', $group);
        }

        $group = $this->getGroupDetail->handle($group);
        $adjacentGroupIds = $this->getAdjacentGroupIds->handle($group);
        $vocabularies = $this->getGroupVocabularies->handle($group);

        return Inertia::render('groups/show/Page', [
            'group' => GroupResource::make($group)
                ->withAdjacentGroups($adjacentGroupIds['prev_group_id'], $adjacentGroupIds['next_group_id']),
            'vocabularies' => $vocabularies,
            'progress' => $progress,
        ]);
    }
}
