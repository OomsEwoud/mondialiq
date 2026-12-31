<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('football_settings', function (Blueprint $t) {
            $t->id();
            $t->json('options');
            $t->unsignedInteger('revision')->default(0);
        });
        DB::table('football_settings')->insert(['id' => 1, 'options' => '{}']);
        Schema::create('football_seasons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('provider_id');
            $t->unsignedSmallInteger('season');
            $t->string('name');
            $t->json('coverage');
            $t->boolean('current');
            $t->date('starts')->nullable();
            $t->timestamp('observed_at');
            $t->unique(['provider_id', 'season']);
            $t->index('name');
        });
        Schema::create('football_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->json('details');
            $t->timestamp('created_at');
        });
        Schema::create('football_requests', function (Blueprint $t) {
            $t->id();
            $t->timestamp('created_at')->index();
            $t->string('endpoint', 64)->index();
            $t->string('caller')->index();
            $t->string('service', 120);
            $t->string('competition', 40)->nullable()->index();
            $t->string('result', 20)->index();
            $t->unsignedTinyInteger('attempt');
            $t->unsignedSmallInteger('status')->nullable();
            $t->unsignedInteger('duration_ms');
            $t->unsignedInteger('records');
            $t->unsignedInteger('page')->nullable();
            $t->unsignedInteger('daily_left')->nullable();
            $t->unsignedInteger('minute_left')->nullable();
        });
        Schema::create('football_budgets', function (Blueprint $t) {
            $t->string('account', 64)->primary();
            $t->date('day');
            $t->unsignedInteger('used');
            $t->unsignedInteger('remaining')->nullable();
            $t->unsignedInteger('daily_limit')->nullable();
            $t->unsignedBigInteger('blocked_until')->default(0);
            $t->unsignedBigInteger('window');
            $t->unsignedInteger('minute_used');
            $t->unsignedInteger('minute_left')->nullable();
            $t->unsignedInteger('minute_limit')->nullable();
            $t->unsignedBigInteger('observed')->nullable();
        });
        Schema::create('football_injuries', function (Blueprint $t) {
            $t->foreignId('fixture_id')->primary()->constrained()->cascadeOnDelete();
            $t->timestamp('observed_at');
            $t->unsignedInteger('home_count');
            $t->unsignedInteger('away_count');
        });
        Schema::create('football_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->restrictOnDelete();
            $t->string('model', 64);
            $t->timestamp('observed_at');
            $t->string('kickoff', 40);
            $t->json('payload');
            $t->char('checksum', 64);
            $t->unique(['fixture_id', 'model', 'observed_at']);
            $t->index('observed_at');
        });
        Schema::create('football_imports', function (Blueprint $t) {
            $t->id();
            $t->string('pair', 40)->unique();
            $t->json('datasets');
            $t->string('state', 24)->index();
            $t->unsignedInteger('generation')->default(1);
            $t->unsignedInteger('expected')->nullable();
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('enriched')->default(0);
            $t->string('reason')->nullable();
            $t->timestamps();
        });
        Schema::create('football_import_details', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_id')->constrained('football_imports')->restrictOnDelete();
            $t->unsignedBigInteger('external_id');
            $t->json('payload');
            $t->char('checksum', 64);
            $t->timestamp('fetched_at');
            $t->unique(['import_id', 'external_id']);
        });
    }

    public function down(): void
    {
        foreach (['football_injuries', 'football_import_details', 'football_imports', 'football_snapshots', 'football_budgets', 'football_requests', 'football_changes', 'football_seasons', 'football_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
