<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('users');
            $table->string('name', 100);
            $table->string('game_id');
            $table->enum('format', ['league', 'cup']);
            $table->text('description')->nullable();
            $table->string('prize', 100)->nullable();
            $table->dateTime('registration_starts_at');
            $table->dateTime('registration_ends_at');
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('min_teams');
            $table->unsignedSmallInteger('max_teams');
            $table->unsignedSmallInteger('win_points')->default(3);
            $table->unsignedSmallInteger('draw_points')->default(1);
            $table->unsignedSmallInteger('loss_points')->default(0);
            $table->enum('status', ['registration', 'live', 'finished'])->default('registration');
            $table->timestamps();
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained();
            $table->foreignId('team_id')->constrained();
            $table->timestamp('created_at');
            $table->unique(['competition_id', 'team_id']);
            $table->index('team_id');
        });

        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained();
            $table->foreignId('team_a_id')->constrained('teams');
            $table->foreignId('team_b_id')->constrained('teams');
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('slot');
            $table->dateTime('scheduled_at');
            $table->enum('status', ['scheduled', 'pending', 'disputed', 'finished'])->default('scheduled');
            $table->unsignedSmallInteger('score_a')->nullable();
            $table->unsignedSmallInteger('score_b')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users');
            $table->foreignId('reported_team_id')->nullable()->constrained('teams');
            $table->foreignId('disputed_by')->nullable()->constrained('users');
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['competition_id', 'round', 'slot']);
        });

        Schema::create('match_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches');
            $table->foreignId('user_id')->constrained();
            $table->text('body');
            $table->string('attachment')->nullable();
            $table->timestamp('created_at');
            $table->index(['match_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_comments');
        Schema::dropIfExists('matches');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('competitions');
    }
};
