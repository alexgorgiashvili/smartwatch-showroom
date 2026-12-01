<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && ! Schema::hasColumn('orders', 'meta_tracking_context')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->json('meta_tracking_context')->nullable();
            });
        }

        if (Schema::hasTable('traffic_sessions') && ! Schema::hasColumn('traffic_sessions', 'campaign_source')) {
            Schema::table('traffic_sessions', function (Blueprint $table) {
                $table->string('campaign_source', 60)->nullable()->index()->after('referrer_host');
                $table->string('campaign_medium', 60)->nullable()->after('campaign_source');
                $table->string('campaign_name', 160)->nullable()->index()->after('campaign_medium');
                $table->string('campaign_content', 160)->nullable()->after('campaign_name');
            });
        }

        if (Schema::hasTable('order_attributions') && ! Schema::hasColumn('order_attributions', 'campaign_source')) {
            Schema::table('order_attributions', function (Blueprint $table) {
                $table->string('campaign_source', 60)->nullable()->index()->after('evidence');
                $table->string('campaign_medium', 60)->nullable()->after('campaign_source');
                $table->string('campaign_name', 160)->nullable()->index()->after('campaign_medium');
                $table->string('campaign_content', 160)->nullable()->after('campaign_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_attributions') && Schema::hasColumn('order_attributions', 'campaign_source')) {
            Schema::table('order_attributions', function (Blueprint $table) {
                $table->dropColumn(['campaign_source', 'campaign_medium', 'campaign_name', 'campaign_content']);
            });
        }

        if (Schema::hasTable('traffic_sessions') && Schema::hasColumn('traffic_sessions', 'campaign_source')) {
            Schema::table('traffic_sessions', function (Blueprint $table) {
                $table->dropColumn(['campaign_source', 'campaign_medium', 'campaign_name', 'campaign_content']);
            });
        }

        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'meta_tracking_context')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('meta_tracking_context');
            });
        }
    }
};
