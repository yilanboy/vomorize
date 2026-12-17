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
        if (! Schema::hasColumn('sentence_cloze_questions', 'group_id')) {
            Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
                $table->foreignId('group_id')
                    ->nullable()
                    ->after('vocabulary_id')
                    ->constrained('groups')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('sentence_cloze_questions', 'sequence')) {
            Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
                $table->unsignedSmallInteger('sequence')->default(1)->after('group_id');
            });
        }

        if (! Schema::hasIndex('sentence_cloze_questions', 'sentence_cloze_vocab_sequence_unique')) {
            Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
                $table->unique(['vocabulary_id', 'sequence'], 'sentence_cloze_vocab_sequence_unique');
            });
        }

        if (Schema::hasIndex('sentence_cloze_questions', ['vocabulary_id'], 'unique')) {
            Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
                $table->dropUnique(['vocabulary_id']);
            });
        }

        if (! Schema::hasIndex('sentence_cloze_questions', 'sentence_cloze_group_vocab_index')) {
            Schema::table('sentence_cloze_questions', function (Blueprint $table): void {
                $table->index(['group_id', 'vocabulary_id'], 'sentence_cloze_group_vocab_index');
            });
        }
    }
};
