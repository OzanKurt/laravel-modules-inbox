<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Tests;

use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\RateLimiter;
use Kurt\Modules\Core\Support\FilamentVersion;
use Kurt\Modules\Core\Testing\PackageTestCase;
use Kurt\Modules\Inbox\Providers\InboxServiceProvider;
use Kurt\Modules\Inbox\Tests\Fixtures\AdminPanelProvider;
use Kurt\Modules\Inbox\Tests\Stubs\User;
use Livewire\LivewireServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

abstract class TestCase extends PackageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testbench loses Livewire's shared singletons after the first
        // registration; re-registering restores them for the panel tests.
        if (FilamentVersion::major() !== null && class_exists(LivewireServiceProvider::class)) {
            (new LivewireServiceProvider($this->app))->register();
        }

        RateLimiter::clear('inbox-send:1');
    }

    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function modulePackageProviders($app): array
    {
        return array_merge([
            MediaLibraryServiceProvider::class,
            InboxServiceProvider::class,
        ], $this->filamentProviders());
    }

    /**
     * @return array<int, class-string>
     */
    protected function filamentProviders(): array
    {
        if (FilamentVersion::major() === null) {
            return [];
        }

        return array_values(array_filter([
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            AdminPanelProvider::class,
        ], static fn (string $provider): bool => class_exists($provider)));
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('kurtmodules.user_model', User::class);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(__DIR__.'/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function user(string $name = 'User'): User
    {
        static $n = 0;
        $n++;

        return User::query()->create(['name' => $name, 'email' => strtolower($name).$n.'@example.test']);
    }
}
