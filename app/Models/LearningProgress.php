<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LearningProgressFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $level_id
 * @property int $group_id
 * @property int $stage
 * @property int $last_score
 * @property bool $last_passed
 * @property Carbon $last_reviewed_at
 * @property Carbon|null $next_review_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LearningProgress extends Model
{
    /** @use HasFactory<LearningProgressFactory> */
    use HasFactory;

    public const int STAGE_MASTERED = 6;

    public const int STAGE_UNSTARTED = 0;

    public const int PASS_THRESHOLD_DEFAULT = 80;

    public const int PASS_THRESHOLD_MASTERED = 90;

    /**
     * Cooldown hours after passing each stage (Stage 1..5). Stage 6 is mastered (no cooldown).
     *
     * @var array<int, int|null>
     */
    public const array STAGE_COOLDOWN_HOURS = [
        1 => 24,
        2 => 48,
        3 => 96,
        4 => 192,
        5 => 384,
        6 => null,
    ];

    /**
     * Stepped cooldown hours after failing each target stage (Stage 1..6).
     * Stage 1 keeps zero cooldown (null) for immediate retry; Stage 2..6 retain current stage with stepped cooldowns.
     *
     * @var array<int, int|null>
     */
    public const array STAGE_FAILURE_COOLDOWN_HOURS = [
        1 => null,
        2 => 24,
        3 => 24,
        4 => 48,
        5 => 48,
        6 => 96,
    ];

    protected $table = 'learning_progress';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'last_passed' => true,
    ];

    protected $fillable = [
        'user_id',
        'level_id',
        'group_id',
        'stage',
        'last_score',
        'last_passed',
        'last_reviewed_at',
        'next_review_at',
    ];

    /**
     * @return array{
     *     stage_unstarted: int,
     *     stage_mastered: int,
     *     pass_threshold_default: int,
     *     pass_threshold_mastered: int,
     *     stage_cooldown_hours: array<int, int|null>,
     *     stage_failure_cooldown_hours: array<int, int|null>,
     * }
     */
    public static function srsRules(): array
    {
        return [
            'stage_unstarted' => self::STAGE_UNSTARTED,
            'stage_mastered' => self::STAGE_MASTERED,
            'pass_threshold_default' => self::PASS_THRESHOLD_DEFAULT,
            'pass_threshold_mastered' => self::PASS_THRESHOLD_MASTERED,
            'stage_cooldown_hours' => self::STAGE_COOLDOWN_HOURS,
            'stage_failure_cooldown_hours' => self::STAGE_FAILURE_COOLDOWN_HOURS,
        ];
    }

    public function displayGroupTitle(): string
    {
        if ($this->group !== null) {
            return $this->group->displayTitle();
        }

        return (string) __('ui/learning.group.title', [
            'level_name' => (string) __('ui/learning.levels.level_badge', ['id' => $this->level_id]),
            'level_id' => $this->level_id,
            'sequence' => $this->group_id,
        ]);
    }

    public function isLastAttemptFailed(): bool
    {
        return ! $this->last_passed;
    }

    public function isInCooldown(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return
            $this->stage > self::STAGE_UNSTARTED
            && $this->stage < self::STAGE_MASTERED
            && $this->next_review_at !== null
            && $this->next_review_at->isAfter($now);
    }

    /**
     * Scope records whose review cooldown has elapsed and have not reached mastery.
     *
     * @param  Builder<LearningProgress>  $query
     */
    #[Scope]
    protected function readyForReview(Builder $query, CarbonInterface $now): void
    {
        $query
            ->where('stage', '>', self::STAGE_UNSTARTED)
            ->where('stage', '<', self::STAGE_MASTERED)
            ->where(static function (Builder $subQuery) use ($now): void {
                $subQuery->whereNull('next_review_at')
                    ->orWhere('next_review_at', '<=', $now);
            });
    }

    /**
     * Order ready review records: failed attempts first, then earliest due date (null first), then group ID.
     *
     * @param  Builder<LearningProgress>  $query
     */
    #[Scope]
    protected function orderByReviewPriority(Builder $query): void
    {
        $query
            ->orderBy('last_passed')
            ->orderByRaw('CASE WHEN next_review_at IS NULL THEN 0 ELSE 1 END')
            ->oldest('next_review_at')
            ->orderBy('group_id');
    }

    protected function casts(): array
    {
        return [
            'stage' => 'integer',
            'last_score' => 'integer',
            'last_passed' => 'boolean',
            'last_reviewed_at' => 'datetime',
            'next_review_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Level, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
