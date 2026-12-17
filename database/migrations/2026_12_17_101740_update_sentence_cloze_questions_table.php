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
        Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
            $table->foreignId('group_id')
                ->nullable()
                ->after('vocabulary_id')
                ->constrained('groups')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence')->default(1)->after('group_id');
            $table->dropUnique(['vocabulary_id']);
            $table->unique(['vocabulary_id', 'sequence'], 'sentence_cloze_vocab_sequence_unique');
            $table->index(['group_id', 'vocabulary_id'], 'sentence_cloze_group_vocab_index');
        });
    }
};
