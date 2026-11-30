<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateCustomQuizSession;
use App\Actions\ResolveAvailableQuizGroupIds;
use App\Enums\QuizMode;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class QuizPlayController extends Controller
{
    /**
     * Display the custom quiz room using session configuration.
     */
    public function show(
        Request $request,
        ResolveAvailableQuizGroupIds $resolveAvailableQuizGroupIds,
        GenerateCustomQuizSession $generateCustomQuizSession,
    ): Response|RedirectResponse {
        /** @var array{question_count?: int, quiz_mode?: string, passed_group_ids?: array<int, int>}|null $config */
        $config = $request->session()->get('custom_quiz_config');

        if (! is_array($config) || ! isset($config['question_count'])) {
            return to_route('quiz.index');
        }

        /** @var User|null $user */
        $user = $request->user();
        $questionCount = (int) $config['question_count'];
        $quizMode = (string) ($config['quiz_mode'] ?? QuizMode::defaultMode()->value);
        /** @var array<int, int> $passedGroupIds */
        $passedGroupIds = array_map('intval', (array) ($config['passed_group_ids'] ?? []));

        $availableGroupIds = $resolveAvailableQuizGroupIds->handle($user, $passedGroupIds);

        if (count($availableGroupIds) * Group::VOCABULARY_PER_GROUP < $questionCount || $questionCount <= 0) {
            return to_route('quiz.index');
        }

        try {
            $session = $generateCustomQuizSession->handle($questionCount, $user, $availableGroupIds, $quizMode);
        } catch (InvalidArgumentException) {
            return to_route('quiz.index');
        }

        return Inertia::render('quiz/play/Page', [
            'session' => $session,
            'questionCount' => $questionCount,
            'quizMode' => $quizMode,
        ]);
    }
}
