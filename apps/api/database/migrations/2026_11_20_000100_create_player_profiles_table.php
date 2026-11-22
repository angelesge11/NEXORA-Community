<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('username', 24)->unique(); // stored lowercase: [a-z0-9_]
            $table->string('display_name', 40);
            $table->string('bio', 280)->nullable();
            $table->string('region', 8)->nullable();
            $table->string('avatar_url')->nullable(); // synced from Discord on login
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            // Defence in depth: the API validates and lowercases usernames, the database refuses anything else.
            DB::statement("ALTER TABLE player_profiles ADD CONSTRAINT player_profiles_username_check CHECK (username ~ '^[a-z0-9_]{3,24}$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('player_profiles');
    }
};
