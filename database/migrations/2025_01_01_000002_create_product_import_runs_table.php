<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_import_runs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->integer('last_page')->default(0);
            $table->string('last_cursor')->nullable();
            $table->integer('total_imported')->default(0);
            $table->integer('total_failed')->default(0);
            $table->enum('status', ['running', 'failed', 'completed'])->default('running');
            $table->json('options')->nullable();
            $table->timestamps();

            $table->index(['status', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_import_runs');
    }
};
