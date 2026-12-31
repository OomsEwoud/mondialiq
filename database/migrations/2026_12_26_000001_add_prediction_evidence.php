<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predictions', function (Blueprint $table) {
            $table->json('award_snapshot')->nullable();
            $table->json('ai_publication')->nullable();
        });
        Schema::table('scoreboards', function (Blueprint $table) {
            $table->unsignedTinyInteger('ranking_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('scoreboards', fn (Blueprint $table) => $table->dropColumn('ranking_version'));
        Schema::table('predictions', fn (Blueprint $table) => $table->dropColumn(['award_snapshot', 'ai_publication']));
    }
};
