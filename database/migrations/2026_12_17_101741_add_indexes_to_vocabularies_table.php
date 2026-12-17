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
        Schema::table('vocabularies', function (Blueprint $table): void {
            $table->index('level_id', 'vocabularies_level_id_index');
            $table->index(['group_id', 'id'], 'vocabularies_group_id_id_index');
        });
    }
};
