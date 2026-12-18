<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('template_id')
                ->constrained('templates')
                ->cascadeOnDelete();

            $table->string('status')->default('draft'); // draft, published, archived
            $table->integer('version_number');

            // Temporal resolution
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_until')->nullable();

            // Pluggable driver & data contract
            $table->string('driver')->default('blade');
            $table->string('resolver_class')->nullable();
            $table->longText('content')->nullable();
            $table->string('asset_path')->nullable();
            $table->jsonb('meta')->nullable();

            $table->timestamps();

            $table->unique(['template_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_versions');
    }
};