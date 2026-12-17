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
        Schema::create('sentence_cloze_question_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sentence_cloze_question_id')
                ->constrained('sentence_cloze_questions')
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
    }
};
