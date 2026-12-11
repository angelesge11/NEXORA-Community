<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 12)->default('draft');   // draft: organizers enter results; published: counted and public
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'number']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tournament_rounds ADD CONSTRAINT tournament_rounds_status_check CHECK (status IN ('draft','published'))");
            DB::statement('ALTER TABLE tournament_rounds ADD CONSTRAINT tournament_rounds_number_check CHECK (number BETWEEN 1 AND 12)');
            DB::statement("ALTER TABLE tournament_rounds ADD CONSTRAINT tournament_rounds_published_check CHECK ((status = 'published') = (published_at IS NOT NULL))");
            DB::statement('ALTER TABLE tournament_rounds ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_rounds');
    }
};
