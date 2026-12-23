<?php

declare(strict_types=1);

use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Support\ScoutSearch;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->carol = $this->user('Carol');
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'Invoice March', 'body' => 'Payment is due']);
    Inbox::send($this->carol, ['to' => [$this->bob->id], 'subject' => 'Lunch', 'body' => 'Pizza?']);
});

it('matches subject, body and sender name in the user mailbox', function () {
    expect(Inbox::search($this->bob, 'invoice')->count())->toBe(1)
        ->and(Inbox::search($this->bob, 'pizza')->count())->toBe(1)
        ->and(Inbox::search($this->bob, 'Carol')->count())->toBe(1)
        ->and(Inbox::search($this->bob, '')->count())->toBe(2)
        ->and(Inbox::search($this->bob, 'nothing-like-this')->count())->toBe(0);
});

it('matches recipients for the sender and stays inside the user mailbox', function () {
    expect(Inbox::search($this->alice, 'Bob')->count())->toBe(1)
        ->and(Inbox::search($this->carol, 'Invoice')->count())->toBe(0);
});

it('narrows to a folder', function () {
    expect(Inbox::search($this->bob, 'Lunch', Folder::Archive)->count())->toBe(0)
        ->and(Inbox::search($this->bob, 'Lunch', Folder::Inbox)->count())->toBe(1);
});

it('can skip participant matching', function () {
    config(['inbox.search.user_columns' => []]);

    expect(Inbox::search($this->bob, 'Carol')->count())->toBe(0);
});

it('requires a searchable model for the scout driver', function () {
    config(['inbox.search.driver' => ScoutSearch::class]);

    Inbox::search($this->bob, 'x')->count();
})->throws(RuntimeException::class);
