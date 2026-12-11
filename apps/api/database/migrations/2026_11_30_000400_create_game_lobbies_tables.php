<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_lobbies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('tournament_rounds')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->timestamps();

            $table->unique(['round_id', 'number']);
            $table->unique(['id', 'round_id']); // lets lobby_participants prove its round matches its lobby's
        });

        // One row per entrant per lobby. It holds the assignment AND the result, so there is a single place to read from.
        Schema::create('lobby_participants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lobby_id');
            $table->foreignId('round_id')->constrained('tournament_rounds')->cascadeOnDelete(); // denormalised: one lobby per entrant per round
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();         // Solo
            $table->foreignId('duo_id')->nullable()->constrained()->cascadeOnDelete();          // Double Up
            $table->string('outcome', 12)->default('pending');   // pending | placed | no_show | disqualified
            $table->unsignedSmallInteger('placement')->nullable();
            $table->unsignedSmallInteger('points')->default(0);
            $table->timestamps();

            // round_id must be the round of the lobby the row sits in: the database refuses any mismatch.
            $table->foreign(['lobby_id', 'round_id'])->references(['id', 'round_id'])->on('game_lobbies')->cascadeOnDelete();

            $table->unique(['round_id', 'user_id']);
            $table->unique(['round_id', 'duo_id']);
            $table->index('lobby_id');
        });

        // Two entrants cannot share a placement in one lobby (NULL placements are unrestricted). Works on PostgreSQL and SQLite.
        DB::statement('CREATE UNIQUE INDEX lobby_participants_lobby_placement_unique ON lobby_participants (lobby_id, placement) WHERE placement IS NOT NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE lobby_participants ADD CONSTRAINT lobby_participants_entrant_check CHECK ((user_id IS NOT NULL) <> (duo_id IS NOT NULL))');
            DB::statement("ALTER TABLE lobby_participants ADD CONSTRAINT lobby_participants_outcome_check CHECK (outcome IN ('pending','placed','no_show','disqualified'))");
            DB::statement("ALTER TABLE lobby_participants ADD CONSTRAINT lobby_participants_placement_check CHECK ((outcome = 'placed') = (placement IS NOT NULL) AND (placement IS NULL OR placement BETWEEN 1 AND 8))");
            DB::statement("ALTER TABLE lobby_participants ADD CONSTRAINT lobby_participants_points_check CHECK (points BETWEEN 0 AND 100 AND (outcome = 'placed' OR points = 0))");
            DB::statement('ALTER TABLE game_lobbies ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE lobby_participants ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lobby_participants');
        Schema::dropIfExists('game_lobbies');
    }
};
