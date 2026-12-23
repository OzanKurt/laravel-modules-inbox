<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiter;
use Kurt\Modules\Inbox\Exceptions\TooManyMessages;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\InboxManager;

it('limits sends per minute per sender', function () {
    config(['inbox.sending.rate_limit.per_minute' => 2]);
    [$alice, $bob, $carol] = [$this->user('Alice'), $this->user('Bob'), $this->user('Carol')];
    $data = ['to' => [$bob->id], 'subject' => 's', 'body' => 'b'];

    Inbox::send($alice, $data);
    Inbox::reply($bob, Entry::query()->where('user_id', $bob->id)->first(), ['body' => 'r']); // other sender, own budget
    Inbox::send($alice, $data);

    try {
        Inbox::send($alice, $data);
        $this->fail('Expected the rate limit.');
    } catch (TooManyMessages $e) {
        expect($e->status())->toBe(429)
            ->and($e->seconds())->toBeGreaterThan(0)
            ->and($e->headers())->toHaveKey('Retry-After')
            ->and($e->render()->getStatusCode())->toBe(429);
    }

    Inbox::send($carol, $data);
});

it('counts with one atomic increment, so a stale attempt check cannot let a send through', function () {
    config(['inbox.sending.rate_limit.per_minute' => 1]);
    // Simulates concurrent requests that all read the counter before any of them wrote it.
    app()->instance(RateLimiter::class, new class(app('cache')->store()) extends RateLimiter
    {
        public function tooManyAttempts($key, $maxAttempts)
        {
            return false;
        }
    });
    app()->forgetInstance(InboxManager::class);
    $inbox = app(InboxManager::class);
    [$alice, $bob] = [$this->user('Alice'), $this->user('Bob')];

    $inbox->send($alice, ['to' => [$bob->id], 'subject' => 's', 'body' => 'b']);
    $inbox->send($alice, ['to' => [$bob->id], 'subject' => 's', 'body' => 'b']);
})->throws(TooManyMessages::class);

it('can be switched off', function () {
    config(['inbox.sending.rate_limit.per_minute' => 0]);
    [$alice, $bob] = [$this->user('Alice'), $this->user('Bob')];

    foreach (range(1, 3) as $i) {
        Inbox::send($alice, ['to' => [$bob->id], 'subject' => 's', 'body' => 'b']);
    }

    expect(Entry::query()->where('user_id', $bob->id)->count())->toBe(3);
});
