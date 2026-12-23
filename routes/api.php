<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kurt\Modules\Inbox\Http\Controllers\AttachmentController;
use Kurt\Modules\Inbox\Http\Controllers\BlockController;
use Kurt\Modules\Inbox\Http\Controllers\ConversationController;
use Kurt\Modules\Inbox\Http\Controllers\DraftController;
use Kurt\Modules\Inbox\Http\Controllers\EntryController;
use Kurt\Modules\Inbox\Http\Controllers\FolderController;
use Kurt\Modules\Inbox\Http\Controllers\LabelController;
use Kurt\Modules\Inbox\Http\Controllers\MessageController;

/*
|--------------------------------------------------------------------------
| Inbox JSON API
|--------------------------------------------------------------------------
|
| Loaded by InboxServiceProvider through the Core API kit only when
| `inbox.http.mode` is `api` or `ui` (prefix `api/inbox`, name prefix
| `inbox.api.`, `inbox-api` throttle). The inbox is private by nature, so the
| whole group requires authentication. Ownership is enforced per action by the
| inbox policies; responses never contain another user's bcc.
|
*/

Route::middleware(config('inbox.http.auth_middleware', ['auth']))->group(function (): void {
    Route::get('unread-counts', [FolderController::class, 'unreadCounts'])->name('unread-counts');
    Route::get('folders/{folder}', [FolderController::class, 'index'])->name('folders.index');

    Route::get('entries/{entry}', [EntryController::class, 'show'])->withTrashed()->name('entries.show');
    Route::patch('entries/{entry}', [EntryController::class, 'update'])->withTrashed()->name('entries.update');
    Route::delete('entries/{entry}', [EntryController::class, 'destroy'])->name('entries.destroy');
    Route::post('entries/{entry}/restore', [EntryController::class, 'restore'])->withTrashed()->name('entries.restore');
    Route::delete('entries/{entry}/purge', [EntryController::class, 'purge'])->withTrashed()->name('entries.purge');
    Route::post('entries/{entry}/reply', [MessageController::class, 'reply'])->withTrashed()->name('entries.reply');
    Route::post('entries/{entry}/forward', [MessageController::class, 'forward'])->withTrashed()->name('entries.forward');

    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');

    Route::post('messages', [MessageController::class, 'store'])->name('messages.store');

    Route::post('drafts', [DraftController::class, 'store'])->name('drafts.store');
    Route::get('drafts/{draft}', [DraftController::class, 'show'])->name('drafts.show');
    Route::patch('drafts/{draft}', [DraftController::class, 'update'])->name('drafts.update');
    Route::delete('drafts/{draft}', [DraftController::class, 'destroy'])->name('drafts.destroy');
    Route::post('drafts/{draft}/send', [DraftController::class, 'send'])->name('drafts.send');
    Route::post('drafts/{draft}/attachments', [AttachmentController::class, 'store'])->name('drafts.attachments.store');
    Route::delete('drafts/{draft}/attachments/{media}', [AttachmentController::class, 'destroy'])->whereNumber('media')->name('drafts.attachments.destroy');

    Route::get('attachments/{media}', [AttachmentController::class, 'show'])->whereNumber('media')->name('attachments.show');

    Route::get('blocks', [BlockController::class, 'index'])->name('blocks.index');
    Route::post('blocks', [BlockController::class, 'store'])->name('blocks.store');
    Route::delete('blocks/{user}', [BlockController::class, 'destroy'])->whereNumber('user')->name('blocks.destroy');

    Route::get('labels', [LabelController::class, 'index'])->name('labels.index');
    Route::post('labels', [LabelController::class, 'store'])->name('labels.store');
    Route::delete('labels/{label}', [LabelController::class, 'destroy'])->name('labels.destroy');
});
