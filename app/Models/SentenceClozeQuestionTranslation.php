<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sentence_cloze_question_id
 * @property string $locale
 * @property string $translation
 */
class SentenceClozeQuestionTranslation extends Model
{
    protected $fillable = [
        'sentence_cloze_question_id',
        'locale',
        'translation',
    ];

    /**
     * @return BelongsTo<SentenceClozeQuestion, $this>
     */
    public function sentenceClozeQuestion(): BelongsTo
    {
        return $this->belongsTo(SentenceClozeQuestion::class);
    }
}
