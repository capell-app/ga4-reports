<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait UsesGa4DashboardCacheSchema
{
    public function beginDatabaseTransaction(): void
    {
        if (! Schema::hasTable('cache')) {
            // Laravel's own cache table, as created by `php artisan make:cache-table`.
            Schema::create('cache', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        parent::beginDatabaseTransaction();
    }
}
