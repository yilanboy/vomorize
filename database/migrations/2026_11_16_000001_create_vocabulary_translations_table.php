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
        Schema::create('vocabulary_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vocabulary_id')->constrained('vocabularies')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->text('definition');
            $table->text('example_translation');
            $table->timestamps();

            $table->unique(['vocabulary_id', 'locale']);
            $table->index(['locale', 'vocabulary_id']);
        });

        Schema::table('vocabularies', function (Blueprint $table): void {
            $table->dropColumn(['definition', 'example_translation']);
        });
    }
};
