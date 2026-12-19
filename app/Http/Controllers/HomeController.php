<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BuildSentenceClozeQuestion;
use App\Actions\BuildSpellingQuestion;
use App\Http\Resources\LevelResource;
use App\Http\Resources\VocabularyResource;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\Vocabulary;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public const int FEATURED_LEVELS_LIMIT = 7;

    /**
     * Display the welcome page with vocabulary levels and an interactive sample vocabulary.
     */
    public function index(
        BuildSentenceClozeQuestion $buildSentenceClozeQuestion,
        BuildSpellingQuestion $buildSpellingQuestion,
    ): Response {
        $levels = Level::query()
            ->with('translation')
            ->withCount(['vocabularies', 'groups'])
            ->orderBy('id', 'asc')
            ->limit(self::FEATURED_LEVELS_LIMIT)
            ->get(['id']);

        $clozeCount = SentenceClozeQuestion::query()->count();
        if ($clozeCount === 0) {
            throw (new ModelNotFoundException)->setModel(SentenceClozeQuestion::class);
        }

        $cloze = SentenceClozeQuestion::query()
            ->with(['translation', 'vocabulary.translation'])
            ->offset(random_int(0, $clozeCount - 1))
            ->firstOrFail();

        /** @var Vocabulary $vocabulary */
        $vocabulary = $cloze->vocabulary;

        return Inertia::render('Page', [
            'levels' => LevelResource::collection($levels),
            'vocabulary' => VocabularyResource::make($vocabulary),
            'cloze_question' => $buildSentenceClozeQuestion->handle($vocabulary, $cloze),
            'spelling_question' => $buildSpellingQuestion->handle($vocabulary->word),
        ]);
    }
}
