<?php

namespace Tests\Analytics;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Monolog\Handler\NullHandler;

abstract class AnalyticsTestCase extends TestCase
{
    public function createApplication()
    {
        foreach (['APP_CONFIG_CACHE' => 'config.php', 'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $key => $file) {
            $value = __DIR__.'/empty-environment/'.$file;
            putenv($key.'='.$value);
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        $app = require __DIR__.'/../../bootstrap/app.php';
        // Do not load project credentials or the ordinary test bootstrap's automatic migrations.
        $app->useEnvironmentPath(__DIR__.'/empty-environment');
        $app->afterBootstrapping(LoadConfiguration::class, function ($app) {
            $app['config']->set([
                'app.env' => 'testing', 'app.url' => 'http://localhost',
                'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
                'database.default' => 'analytics_test',
                'database.connections.analytics_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
                'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync',
                'logging.default' => 'null', 'logging.channels.null' => ['driver' => 'monolog', 'handler' => NullHandler::class],
                'storefront_analytics.attribution_enabled' => true,
                'view.compiled' => sys_get_temp_dir().'/mytechnic-analytics-test-views',
            ]);
            $app->detectEnvironment(fn () => 'testing');
        });
        // Ignore any cached production configuration/routes without deleting or reading it.
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number');
            $table->unsignedTinyInteger('payment_type')->default(1);
            $table->string('status')->default('pending');
            $table->string('payment_status')->default('pending');
            $table->decimal('total_amount', 12, 2)->default(100);
            $table->string('currency')->default('GEL');
            $table->json('gift_cost_snapshot')->nullable();
            $table->timestamps();
        });
        (require __DIR__.'/../../database/migrations/2026_10_15_000100_create_storefront_attribution_tables.php')->up();
        (require __DIR__.'/../../database/migrations/2026_12_01_100000_add_meta_capi_and_campaign_attribution_columns.php')->up();
        $this->travelTo(now()->setDate(2026, 10, 15)->setTime(12, 0));
    }
}
