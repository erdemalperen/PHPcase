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
        Schema::create('product_import_errors', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64)->nullable();
            $table->string('external_id')->nullable();
            $table->json('errors');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->foreignId('run_id')->constrained('product_import_runs')->onDelete('cascade');
            $table->timestamps();

            $table->index(['run_id', 'occurred_at']);
            $table->index('sku');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_import_errors');
    }
};
