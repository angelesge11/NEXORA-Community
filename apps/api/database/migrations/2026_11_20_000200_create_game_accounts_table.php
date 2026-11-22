<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('game', 8);
            $table->string('account_name', 64);
            $table->string('region', 8)->nullable();
            // Always false until an official API integration can verify ownership.
            $table->boolean('is_verified')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'game']);
            $table->index('game');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE game_accounts ADD CONSTRAINT game_accounts_game_check CHECK (game IN ('lol','tft','val','cs2','r6'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('game_accounts');
    }
};
