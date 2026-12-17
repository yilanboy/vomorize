<?php

declare(strict_types=1);

namespace App\Enums;

enum QuizMode: string
{
    case Standard = 'standard';
    case Listening = 'listening';
    case SentenceCloze = 'sentence_cloze';
    case Spelling = 'spelling';

    /** @var array<int, int> */
    public const array QUESTION_COUNT_OPTIONS = [10, 20, 30, 50, 100];

    public const int DEFAULT_QUESTION_COUNT = 10;

    /**
     * Modes currently enabled for custom quizzes.
     *
     * @return array<int, self>
     */
    public static function availableModes(): array
    {
        return [
            self::Standard,
            self::Listening,
            self::SentenceCloze,
            self::Spelling,
        ];
    }

    /**
     * String values of modes currently enabled for custom quizzes.
     *
     * @return array<int, string>
     */
    public static function availableValues(): array
    {
        return array_map(
            static fn (self $mode): string => $mode->value,
            self::availableModes(),
        );
    }

    public static function defaultMode(): self
    {
        return self::Standard;
    }

    public function allowsDisablingListening(): bool
    {
        return match ($this) {
            self::Standard, self::Spelling => true,
            self::Listening, self::SentenceCloze => false,
        };
    }
}
