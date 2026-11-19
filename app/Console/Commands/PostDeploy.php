<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Runs after every `composer install` (composer.json post-install-cmd), which is what the
 * Hostinger Git deploy does after pulling. On production it migrates, seeds (idempotent:
 * the Lead and the platforms) and rebuilds the config and route caches. Anywhere else it does nothing,
 * so a local `composer install` is not affected.
 */
class PostDeploy extends Command
{
    protected $signature = 'app:post-deploy {--force : Run even when APP_ENV is not production}';

    protected $description = 'Migrate, seed and cache after a production deploy';

    public function handle(): int
    {
        if (! file_exists(base_path('.env'))) {
            $this->warn('No .env yet: skipping post-deploy. Create .env, then run php artisan app:post-deploy.');

            return self::SUCCESS;
        }

        if (! app()->isProduction() && ! $this->option('force')) {
            $this->line('Not production: skipping post-deploy.');

            return self::SUCCESS;
        }

        // Migrate before anything touches the database cache: on the first deploy the
        // cache table does not exist yet, and optimize:clear would fail on it.
        $this->call('config:clear');
        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--force' => true]);
        // Compiled views are rebuilt on first use. (view:cache in this same process fails on
        // the icon components, whose registration optimize:clear has just dropped.)
        $this->call('cache:clear');
        $this->call('view:clear');
        $this->call('config:cache');
        $this->call('route:cache');

        $this->info('Post-deploy done.');

        return self::SUCCESS;
    }
}
