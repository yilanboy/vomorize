<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LearningProgressFactory;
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

    protected $fillable = [
        'user_id',
        'level_id',
        'group_id',
        'stage',
        'last_score',
        'last_reviewed_at',
        'next_review_at',
    ];

    public static function passThresholdForStage(int $targetStage): int
    {
        return $targetStage >= self::STAGE_MASTERED
            ? self::PASS_THRESHOLD_MASTERED
            : self::PASS_THRESHOLD_DEFAULT;
    }

    public static function cooldownHoursForResult(int $targetStage, bool $isPassed): ?int
    {
        return $isPassed
            ? (self::STAGE_COOLDOWN_HOURS[$targetStage] ?? null)
            : (self::STAGE_FAILURE_COOLDOWN_HOURS[$targetStage] ?? null);
    }

    public static function totalCooldownDays(): int
    {
        $totalHours = array_sum(array_filter(
            self::STAGE_COOLDOWN_HOURS,
            static fn (?int $hours): bool => $hours !== null,
        ));

        return intdiv($totalHours, 24);
    }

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

    public function isLastAttemptFailed(): bool
    {
        $masteredRetryHours = self::STAGE_FAILURE_COOLDOWN_HOURS[self::STAGE_MASTERED];
        $isMasteredRetryWindow = $this->next_review_at === null
            || $this->last_reviewed_at->diffInHours($this->next_review_at, false) <= $masteredRetryHours;

        $isMasteredFailed = $this->stage === (self::STAGE_MASTERED - 1)
            && $this->last_score < self::PASS_THRESHOLD_MASTERED
            && $isMasteredRetryWindow;

        return $this->last_score < self::PASS_THRESHOLD_DEFAULT || $isMasteredFailed;
    }

    protected function casts(): array
    {
        return [
            'stage' => 'integer',
            'last_score' => 'integer',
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
