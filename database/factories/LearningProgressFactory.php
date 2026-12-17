<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Actions\InferLastPassed;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<LearningProgress>
 */
class LearningProgressFactory extends Factory
{
    protected $model = LearningProgress::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'level_id' => Level::factory(),
            'group_id' => Group::factory(),
            'stage' => 1,
            'last_score' => 100,
            'last_reviewed_at' => now(),
            'next_review_at' => now()->addDay(),
            'last_passed' => static function (array $attributes): bool {
                $lastReviewedAt = $attributes['last_reviewed_at'] instanceof CarbonInterface
                    ? $attributes['last_reviewed_at']
                    : Carbon::parse((string) $attributes['last_reviewed_at']);

                $nextReviewAt = match (true) {
                    $attributes['next_review_at'] === null => null,
                    $attributes['next_review_at'] instanceof CarbonInterface => $attributes['next_review_at'],
                    default => Carbon::parse((string) $attributes['next_review_at']),
                };

                return (new InferLastPassed)->handle(
                    (int) $attributes['stage'],
                    (int) $attributes['last_score'],
                    $lastReviewedAt,
                    $nextReviewAt,
                );
            },
        ];
    }

    public function readyForReview(int $stage = 1, int $lastScore = 85): static
    {
        return $this->state(fn (): array => [
            'stage' => $stage,
            'last_score' => $lastScore,
            'last_reviewed_at' => now()->subDay(),
            'next_review_at' => now()->subMinute(),
        ]);
    }

    public function failed(int $stage = 1, int $lastScore = 70): static
    {
        return $this->state(fn (): array => [
            'stage' => $stage,
            'last_score' => $lastScore,
            'last_passed' => false,
            'last_reviewed_at' => now()->subDay(),
            'next_review_at' => now()->subMinute(),
        ]);
    }
}
