<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Filament\V5;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Kurt\Modules\Inbox\Filament\V5\Resources\BlockResource;
use Kurt\Modules\Inbox\Filament\V5\Resources\MessageResource;

final class InboxPlugin implements Plugin
{
    public function getId(): string
    {
        return 'kurtmodules-inbox';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            MessageResource::class,
            BlockResource::class,
        ]);
    }

    public function boot(Panel $panel): void {}

    public static function make(): static
    {
        /** @var static */
        return app(self::class);
    }
}
