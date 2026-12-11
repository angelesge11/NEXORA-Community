<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete(); // one tournament per event
            $table->string('format', 24);                    // tft_solo | tft_double_up (league formats arrive with Milestone 4C)
            $table->string('status', 16)->default('setup');  // setup -> running -> completed
            $table->jsonb('rules');                          // {"rounds": 4, "points": [8,7,6,5,4,3,2,1]}
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tournaments ADD CONSTRAINT tournaments_format_check CHECK (format IN ('tft_solo','tft_double_up'))");
            DB::statement("ALTER TABLE tournaments ADD CONSTRAINT tournaments_status_check CHECK (status IN ('setup','running','completed'))");
            DB::statement('ALTER TABLE tournaments ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};
