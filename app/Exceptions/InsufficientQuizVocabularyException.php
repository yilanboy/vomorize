<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;

class InsufficientQuizVocabularyException extends DomainException implements ShouldntReport
{
    public static function forQuestionCount(int $questionCount): self
    {
        return new self("Insufficient vocabulary pool for the requested {$questionCount} questions.");
    }

    public static function forSentenceCloze(int $questionCount): self
    {
        return new self("Insufficient sentence cloze questions for the requested {$questionCount} questions.");
    }
}
