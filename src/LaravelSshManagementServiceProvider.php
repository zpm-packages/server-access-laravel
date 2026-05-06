<?php

namespace ZPMPackages\LaravelSshManagement;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use ZPMPackages\LaravelSshManagement\Console\Commands\SetupDatabaseCommand;
use ZPMPackages\LaravelSshManagement\Console\Commands\SyncDataCommand;
use ZPMPackages\LaravelSshManagement\Services\SshDatabaseSyncService;
use ZPMPackages\LaravelSshManagement\Services\SshDirectDataService;
use ZPMPackages\LaravelSshManagement\Services\SshManagerResolver;
use ZPMPackages\LaravelSshManagement\Services\SshSystemUserService;
use ZPMPackages\LaravelSshManagement\Services\SshUserManagerService;

class LaravelSshManagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ssh-management.php', 'ssh-management');

        $this->app->singleton(SshManagerResolver::class);
        $this->app->singleton(SshDatabaseSyncService::class);
        $this->app->singleton(SshDirectDataService::class);
        $this->app->singleton(SshSystemUserService::class);
        $this->app->singleton(SshUserManagerService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/ssh-management.php' => config_path('ssh-management.php'),
            ], 'ssh-management-config');

            $this->publishesMigrations([
                __DIR__ . '/../database/migrations/' => database_path('migrations'),
            ]);

            $this->commands([
                SetupDatabaseCommand::class,
                SyncDataCommand::class,
            ]);
        }

        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! config('ssh-management.sync_with_database', false)) {
                return;
            }

            $frequency = (string) config('ssh-management.database_sync_schedule', 'hourly');
            $event = $schedule->command(SyncDataCommand::class);

            if (method_exists($event, $frequency)) {
                $event->{$frequency}();

                return;
            }

            $event->hourly();
        });
    }
}