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
        if (! Schema::hasTable('sentence_cloze_question_translations')) {
            Schema::create('sentence_cloze_question_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('sentence_cloze_question_id')
                    ->constrained('sentence_cloze_questions', indexName: 'cloze_translations_question_id_foreign')
                    ->cascadeOnDelete();
                $table->string('locale', 10);
                $table->text('translation');
                $table->timestamps();

                $table->unique(
                    ['sentence_cloze_question_id', 'locale'],
                    'cloze_translations_question_locale_unique',
                );
                $table->index(
                    ['locale', 'sentence_cloze_question_id'],
                    'cloze_translations_locale_question_index',
                );
            });

            return;
        }

        if (! Schema::hasForeignKey('sentence_cloze_question_translations', ['sentence_cloze_question_id'])) {
            Schema::table('sentence_cloze_question_translations', function (Blueprint $table): void {
                $table->foreign('sentence_cloze_question_id', 'cloze_translations_question_id_foreign')
                    ->references('id')
                    ->on('sentence_cloze_questions')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasIndex('sentence_cloze_question_translations', 'cloze_translations_question_locale_unique')) {
            Schema::table('sentence_cloze_question_translations', function (Blueprint $table): void {
                $table->unique(
                    ['sentence_cloze_question_id', 'locale'],
                    'cloze_translations_question_locale_unique',
                );
            });
        }

        if (! Schema::hasIndex('sentence_cloze_question_translations', 'cloze_translations_locale_question_index')) {
            Schema::table('sentence_cloze_question_translations', function (Blueprint $table): void {
                $table->index(
                    ['locale', 'sentence_cloze_question_id'],
                    'cloze_translations_locale_question_index',
                );
            });
        }
    }
};
