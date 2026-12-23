<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Kurt\Modules\Inbox\Filament\InboxPlugin;

/** Minimal panel that registers the version-dispatching Inbox plugin. */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->default()
            ->plugin(InboxPlugin::make());
    }
}
