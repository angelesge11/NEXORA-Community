<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60)->nullable();
            $table->timestamps();

            $table->unique(['id', 'tournament_id']); // lets duo_members prove its tournament matches its duo's
        });

        Schema::create('duo_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('duo_id');
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete(); // denormalised: one duo per player per tournament
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // The duo must belong to the same tournament as this row says it does.
            $table->foreign(['duo_id', 'tournament_id'])->references(['id', 'tournament_id'])->on('duos')->cascadeOnDelete();

            $table->unique(['duo_id', 'user_id']);
            $table->unique(['tournament_id', 'user_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE duos ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE duo_members ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('duo_members');
        Schema::dropIfExists('duos');
    }
};
