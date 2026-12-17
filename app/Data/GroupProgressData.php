<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\DetermineGroupStatus;
use App\Enums\GroupStatus;
use App\Models\LearningProgress;
use Carbon\CarbonInterface;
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
        DetermineGroupStatus $determineGroupStatus,
        ?CarbonInterface $now = null,
    ): self {
        $statusResult = $determineGroupStatus->handle($progress, $now);

        return new self(
            status: $statusResult['status'],
            stage: $progress->stage ?? 0,
            nextReviewAt: $progress?->next_review_at?->toIso8601String(),
            cooldownRemainingSeconds: $statusResult['cooldown_remaining_seconds'],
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
