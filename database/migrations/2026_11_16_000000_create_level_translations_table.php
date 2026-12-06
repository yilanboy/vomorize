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
        Schema::create('level_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('level_id')->constrained('levels')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('name');
            $table->text('description');
            $table->timestamps();

            $table->unique(['level_id', 'locale']);
            $table->index(['locale', 'level_id']);
        });

        Schema::table('levels', function (Blueprint $table): void {
            $table->dropColumn(['name', 'description']);
        });
    }
};
