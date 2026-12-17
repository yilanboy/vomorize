<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\GroupStatus;
use App\Models\LearningProgress;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, int|string|null>
 */
readonly class GroupProgressData implements Arrayable, JsonSerializable
{
    public function __construct(
        public GroupStatus $status,
        public int $stage,
        public ?string $nextReviewAt,
        public ?int $cooldownRemainingSeconds,
    ) {}

    public static function fromModel(
        ?LearningProgress $progress,
        GroupStatus $status,
        ?int $cooldownRemainingSeconds,
    ): self {
        return new self(
            status: $status,
            stage: $progress->stage ?? 0,
            nextReviewAt: $progress?->next_review_at?->toIso8601String(),
            cooldownRemainingSeconds: $cooldownRemainingSeconds,
        );
    }

    public function isUnstarted(): bool
    {
        return $this->stage <= LearningProgress::STAGE_UNSTARTED;
    }

    public function hasStarted(): bool
    {
        return $this->stage > LearningProgress::STAGE_UNSTARTED;
    }

    public function isInCooldown(): bool
    {
        return $this->status === GroupStatus::Cooldown;
    }

    /**
     * @return array{
     *     status: string,
     *     stage: int,
     *     next_review_at: string|null,
     *     cooldown_remaining_seconds: int|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'stage' => $this->stage,
            'next_review_at' => $this->nextReviewAt,
            'cooldown_remaining_seconds' => $this->cooldownRemainingSeconds,
        ];
    }

    /**
     * @return array{
     *     status: string,
     *     stage: int,
     *     next_review_at: string|null,
     *     cooldown_remaining_seconds: int|null,
     * }
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
