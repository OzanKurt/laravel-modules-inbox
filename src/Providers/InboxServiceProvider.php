<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Kurt\Modules\Core\Contracts\UserResolver;
use Kurt\Modules\Core\Modules\ModuleManifest;
use Kurt\Modules\Core\Providers\PackageServiceProvider;
use Kurt\Modules\Inbox\Console\Commands\PruneOrphansCommand;
use Kurt\Modules\Inbox\Console\Commands\PurgeTrashCommand;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;
use Kurt\Modules\Inbox\Contracts\SearchDriver;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Label;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Observers\EntryObserver;
use Kurt\Modules\Inbox\Observers\MessageObserver;
use Kurt\Modules\Inbox\Policies\AttachmentPolicy;
use Kurt\Modules\Inbox\Policies\BlockPolicy;
use Kurt\Modules\Inbox\Policies\DraftPolicy;
use Kurt\Modules\Inbox\Policies\EntryPolicy;
use Kurt\Modules\Inbox\Policies\LabelPolicy;
use Kurt\Modules\Inbox\Policies\MessagePolicy;
use Kurt\Modules\Inbox\Support\AllowAllMessaging;
use Kurt\Modules\Inbox\Support\DatabaseSearch;
use Kurt\Modules\Inbox\Support\InboxManager;
use Spatie\LaravelPackageTools\Package;
use WeakMap;

final class InboxServiceProvider extends PackageServiceProvider
{
    protected function module(): string
    {
        return 'inbox';
    }

    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-modules-inbox')
            ->hasConfigFile('inbox')
            ->hasTranslations()
            ->hasMigrations([
                '2026_12_23_000001_create_inbox_conversations_table',
                '2026_12_23_000002_create_inbox_messages_table',
                '2026_12_23_000003_create_inbox_recipients_table',
                '2026_12_23_000004_create_inbox_entries_table',
                '2026_12_23_000005_create_inbox_labels_table',
                '2026_12_23_000006_create_inbox_blocks_table',
            ])
            ->hasCommands([PurgeTrashCommand::class, PruneOrphansCommand::class]);
    }

    protected function moduleManifest(): ModuleManifest
    {
        return ModuleManifest::make('inbox')
            ->name('Inbox')
            ->description('Internal email-style messaging: folders, drafts, threads, attachments, junk and blocks.');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(InboxManager::class);

        $this->app->bind(MessagingPolicy::class, function ($app) {
            $class = config('inbox.messaging_policy', AllowAllMessaging::class);

            return $app->make(is_string($class) ? $class : AllowAllMessaging::class);
        });

        $this->app->bind(SearchDriver::class, function ($app) {
            $class = config('inbox.search.driver', DatabaseSearch::class);

            return $app->make(is_string($class) ? $class : DatabaseSearch::class);
        });
    }

    public function packageBooted(): void
    {
        parent::packageBooted();

        // Short `inbox::` namespace next to the package-tools one.
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'inbox');

        $this->registerModuleApi(__DIR__.'/../../routes/api.php');

        Entry::observe(EntryObserver::class);
        Message::observe(MessageObserver::class);

        /** @var Gate $gate */
        $gate = $this->app->make(Gate::class);
        $gate->policy(Message::class, MessagePolicy::class);
        $gate->policy(Draft::class, DraftPolicy::class);
        $gate->policy(Entry::class, EntryPolicy::class);
        $gate->policy(Label::class, LabelPolicy::class);
        $gate->policy(Block::class, BlockPolicy::class);
        $gate->define('inbox.attachment.download', AttachmentPolicy::class.'@download');
        $gate->define('inbox.attachment.upload', AttachmentPolicy::class.'@upload');
        $gate->define('inbox.attachment.delete', AttachmentPolicy::class.'@delete');

        // Moderation is closed until the app defines its own gate, before or after this provider boots.
        $this->app->booted(function () use ($gate): void {
            if (! $gate->has('moderateInbox')) {
                $gate->define('moderateInbox', fn (): bool => false);
            }
        });

        if ((bool) config('inbox.cleanup.on_user_delete', true)) {
            $this->forgetDeletedUsers();
        }

        if ((bool) config('inbox.broadcasting.enabled', false)) {
            require __DIR__.'/../../routes/channels.php';
        }

        if ($this->app->runningInConsole() && (bool) config('inbox.trash.schedule', true)) {
            $this->app->booted(function (): void {
                /** @var Schedule $schedule */
                $schedule = $this->app->make(Schedule::class);
                $schedule->command('inbox:purge-trash')->daily();
                $schedule->command('inbox:prune-orphans')->daily();
            });
        }
    }

    private function forgetDeletedUsers(): void
    {
        $class = $this->app->make(UserResolver::class)->modelClass();

        if (! is_subclass_of($class, Model::class)) {
            return;
        }

        // A soft delete keeps the account restorable, so only a real delete cleans up.
        $soft = in_array(SoftDeletes::class, class_uses_recursive($class), true);
        $events = $this->app->make(Dispatcher::class);
        /** @var WeakMap<Model, list<int|string>> $pending */
        $pending = new WeakMap;

        // Before the delete: note which messages to check, read-only, because the
        // FK cascade drops the user's entries. A vetoed delete stops here.
        $events->listen(
            'eloquent.'.($soft ? 'forceDeleting' : 'deleting').": {$class}",
            function (Model $user) use ($pending): void {
                $pending[$user] = $this->app->make(InboxManager::class)->messageIdsOf($user);
            },
        );

        // Only after the delete succeeded and committed: a rolled-back delete keeps
        // the user, so it must keep their mailbox and files too.
        $events->listen(
            'eloquent.'.($soft ? 'forceDeleted' : 'deleted').": {$class}",
            function (Model $user) use ($pending): void {
                $ids = $pending[$user] ?? [];
                unset($pending[$user]);

                DB::afterCommit(function () use ($user, $ids): void {
                    $inbox = $this->app->make(InboxManager::class);
                    $inbox->forgetUser($user);
                    $inbox->pruneOrphans($ids);
                });
            },
        );
    }
}
