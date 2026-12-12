<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use FirstlightUI\QuickControls\Console\CompileQuickControlsCommand;
use FirstlightUI\QuickControls\Console\RunControlCommand;
use FirstlightUI\QuickControls\Events\ControlPushed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Native\Mobile\Events\App\AppForegrounded;
use Native\Mobile\Events\Screen\ScreenMounted;
use Throwable;

final class QuickControlsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/quick-controls.php', 'quick-controls');

        $this->app->singleton(QuickControls::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/quick-controls.php' => config_path('quick-controls.php'),
        ], 'quick-controls-config');

        // Presses PHP could not run when they happened run once a screen is up, and whenever the
        // app comes forward. Listening on the native router's events keeps queue workers, which
        // boot the app too, from taking the queue.
        $launched = false;

        Event::listen(ScreenMounted::class, function () use (&$launched): void {
            if (! $launched) {
                $launched = true;
                $this->app->make(QuickControls::class)->runQueuedPresses();
            }
        });

        Event::listen(AppForegrounded::class, function (): void {
            $this->app->make(QuickControls::class)->runQueuedPresses();
        });

        // A state a server pushed, dispatched by an FCM push plugin in the app's PHP.
        Event::listen(ControlPushed::class, function (ControlPushed $pushed): void {
            try {
                $this->app->make(QuickControls::class)->set($pushed->control, new ControlState($pushed->on, $pushed->status));
            } catch (Throwable $e) {
                report($e);
            }
        });

        // Run by the native side through NativePHP's in-app runtimes, which are not always marked
        // as running in the console.
        $this->commands([RunControlCommand::class]);
        $_SERVER['PHP_SELF'] ??= 'artisan.php';

        if ($this->app->runningInConsole()) {
            $this->commands([CompileQuickControlsCommand::class]);
        }
    }
}
