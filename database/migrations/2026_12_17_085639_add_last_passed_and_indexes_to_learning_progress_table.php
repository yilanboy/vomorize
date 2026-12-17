<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }
};
