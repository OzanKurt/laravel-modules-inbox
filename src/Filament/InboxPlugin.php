<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Filament;

use Filament\Contracts\Plugin;
use Kurt\Modules\Core\Support\FilamentVersion;

/**
 * Version-dispatching facade for the Inbox Filament plugin. Register with
 * `->plugin(\Kurt\Modules\Inbox\Filament\InboxPlugin::make())`; the resource
 * set matching the installed Filament major is loaded, and only that one.
 */
final class InboxPlugin
{
    public static function make(): Plugin
    {
        return match (FilamentVersion::major()) {
            5 => new V5\InboxPlugin,
            4 => new V4\InboxPlugin,
            3 => new V3\InboxPlugin,
            default => throw new \RuntimeException('Filament is not installed; cannot register the Inbox plugin.'),
        };
    }
}
