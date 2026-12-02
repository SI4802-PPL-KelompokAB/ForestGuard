<?php

namespace App\Providers;

use App\Support\AppDatabaseChannel;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(ChannelManager::class)->extend('appDatabase', fn (): AppDatabaseChannel => new AppDatabaseChannel);

        View::composer('layouts.app', function (ViewContract $view): void {
            $user = auth()->user();

            $view->with(
                'unreadNotificationCount',
                $user?->notifications()->unread()->count() ?? 0,
            );
        });
    }
}
