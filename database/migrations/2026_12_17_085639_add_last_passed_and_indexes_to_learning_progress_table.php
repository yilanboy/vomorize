<?php

declare(strict_types=1);

use App\Models\LearningProgress;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('learning_progress', function (Blueprint $table): void {
            $table->boolean('last_passed')->default(true)->after('last_score');
            $table->index(['user_id', 'stage', 'next_review_at'], 'learning_progress_user_stage_review_index');
            $table->index(['user_id', 'level_id'], 'learning_progress_user_level_index');
        });

        DB::table('learning_progress')
            ->select(['id', 'stage', 'last_score', 'last_reviewed_at', 'next_review_at'])
            ->orderBy('id')
            ->chunkById(500, function (Collection $rows): void {
                $failedIds = [];

                foreach ($rows as $row) {
                    $lastReviewedAt = Carbon::parse((string) $row->last_reviewed_at);
                    $nextReviewAt = $row->next_review_at !== null
                        ? Carbon::parse((string) $row->next_review_at)
                        : null;

                    if (! LearningProgress::inferLastPassed((int) $row->stage, (int) $row->last_score, $lastReviewedAt, $nextReviewAt)) {
                        $failedIds[] = (int) $row->id;
                    }
                }

                if ($failedIds !== []) {
                    DB::table('learning_progress')
                        ->whereIn('id', $failedIds)
                        ->update(['last_passed' => false]);
                }
            });
    }
};
