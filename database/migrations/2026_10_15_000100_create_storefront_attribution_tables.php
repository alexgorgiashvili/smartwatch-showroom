<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('source', 40)->index();
            $table->boolean('source_is_ai')->default(false);
            $table->string('evidence', 20);
            $table->string('referrer_host', 253)->nullable();
            $table->string('landing_path', 500);
            $table->string('locale', 2);
            $table->json('first_touch');
            $table->json('last_touch')->nullable();
            $table->json('last_ai_touch')->nullable();
            $table->unsignedSmallInteger('attribution_version')->default(1);
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at');
        });

        Schema::create('traffic_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('traffic_session_id')->constrained('traffic_sessions')->cascadeOnDelete();
            $table->string('event_type', 30);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['traffic_session_id', 'event_type']);
        });

        Schema::create('order_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('traffic_session_id')->nullable()->constrained('traffic_sessions')->nullOnDelete();
            $table->string('source', 40)->index();
            $table->boolean('source_is_ai')->default(false);
            $table->string('evidence', 20);
            $table->json('first_touch');
            $table->json('last_touch')->nullable();
            $table->json('last_ai_touch')->nullable();
            $table->boolean('ai_assisted')->default(false);
            $table->unsignedSmallInteger('attribution_version')->default(1);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_attributions');
        Schema::dropIfExists('traffic_events');
        Schema::dropIfExists('traffic_sessions');
    }
};
