<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Runs after every `composer install` (composer.json post-install-cmd), which is what the
 * Hostinger Git deploy does after pulling. On production it migrates, seeds (idempotent:
 * the Lead and the platforms) and rebuilds the caches. Anywhere else it does nothing,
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

        $this->call('optimize:clear');
        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--force' => true]);
        $this->call('optimize');

        $this->info('Post-deploy done.');

        return self::SUCCESS;
    }
}
