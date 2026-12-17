<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateListeningQuizSession;
use App\Actions\GenerateSentenceClozeQuizSession;
use App\Actions\GenerateSpellingQuizSession;
use App\Actions\GenerateStandardQuizSession;
use App\Enums\QuizMode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class QuizPlayController extends Controller
{
    /**
     * Display the custom quiz room using session configuration.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var array{question_count?: int, quiz_mode?: string, passed_group_ids?: array<int, int>}|null $config */
        $config = $request->session()->get('custom_quiz_config');

        if (! is_array($config) || ! isset($config['question_count'])) {
            return to_route('quiz.index');
        }

        /** @var User|null $user */
        $user = $request->user();
        $questionCount = (int) $config['question_count'];
        $quizMode = QuizMode::tryFrom((string) ($config['quiz_mode'] ?? '')) ?? QuizMode::defaultMode();
        /** @var array<int, int> $passedGroupIds */
        $passedGroupIds = array_map(intval(...), (array) ($config['passed_group_ids'] ?? []));

        $session = match ($quizMode) {
            QuizMode::Standard => app(GenerateStandardQuizSession::class)->handle($questionCount, $user, $passedGroupIds),
            QuizMode::Listening => app(GenerateListeningQuizSession::class)->handle($questionCount, $user, $passedGroupIds),
            QuizMode::SentenceCloze => app(GenerateSentenceClozeQuizSession::class)->handle($questionCount, $user, $passedGroupIds),
            QuizMode::Spelling => app(GenerateSpellingQuizSession::class)->handle($questionCount, $user, $passedGroupIds),
        };

        return Inertia::render('quiz/play/Page', [
            'session' => $session,
            'questionCount' => $questionCount,
            'quizMode' => $quizMode->value,
            'canDisableListening' => $quizMode->allowsDisablingListening(),
        ]);
    }
}
