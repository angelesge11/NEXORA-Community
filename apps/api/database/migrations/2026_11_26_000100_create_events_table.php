<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('game', 8);
            $table->string('mode', 16);
            $table->string('status', 16)->default('draft');
            $table->timestampTz('starts_at');
            $table->timestampTz('registration_opens_at');
            $table->timestampTz('registration_closes_at');
            $table->unsignedSmallInteger('check_in_minutes')->default(30);
            $table->unsignedSmallInteger('capacity');
            $table->boolean('requires_approval')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
            $table->index('game');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE events ADD CONSTRAINT events_game_check CHECK (game IN ('lol','tft','val','cs2','r6'))");
            DB::statement("ALTER TABLE events ADD CONSTRAINT events_status_check CHECK (status IN ('draft','published','cancelled','completed'))");
            DB::statement("ALTER TABLE events ADD CONSTRAINT events_mode_check CHECK ((game = 'lol' AND mode IN ('aram','summoners_rift')) OR (game = 'tft' AND mode IN ('solo','double_up')) OR (game IN ('val','cs2','r6') AND mode = '5v5'))");
            DB::statement('ALTER TABLE events ADD CONSTRAINT events_capacity_check CHECK (capacity BETWEEN 1 AND 1000)');
            DB::statement('ALTER TABLE events ADD CONSTRAINT events_check_in_check CHECK (check_in_minutes BETWEEN 0 AND 1440)');
            DB::statement('ALTER TABLE events ADD CONSTRAINT events_window_check CHECK (registration_opens_at < registration_closes_at AND registration_closes_at <= starts_at)');
            // Supabase exposes public tables through a REST API; keep these closed (Laravel's owner role bypasses RLS).
            DB::statement('ALTER TABLE events ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
