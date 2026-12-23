<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    // Two tenants: users only see and message their own.
    app()->bind(MessagingPolicy::class, fn () => new class implements MessagingPolicy
    {
        public function canMessage(Model $from, Model $to): bool
        {
            return str_starts_with((string) $from->getAttribute('name'), 'Red')
                === str_starts_with((string) $to->getAttribute('name'), 'Red');
        }
    });

    $this->eve = $this->user('Eve');
    $this->hidden = $this->user('RedSecretName');
    $this->unknown = $this->hidden->id + 1000;
});

it('answers a block on a forbidden id exactly like one on an unknown id', function (string $type) {
    $forbidden = $this->actingAs($this->eve)->postJson('/api/inbox/blocks', ['user_id' => $this->hidden->id, 'type' => $type]);
    $unknown = $this->actingAs($this->eve)->postJson('/api/inbox/blocks', ['user_id' => $this->unknown, 'type' => $type]);

    expect($forbidden->status())->toBe(422)
        ->and($forbidden->status())->toBe($unknown->status())
        ->and($forbidden->json())->toBe($unknown->json())
        ->and($forbidden->getContent())->not->toContain('RedSecretName');
})->with(['block', 'junk']);

it('answers a draft, a message and a draft update to a forbidden id exactly like an unknown id', function () {
    foreach (['/api/inbox/drafts', '/api/inbox/messages'] as $uri) {
        $forbidden = $this->actingAs($this->eve)->postJson($uri, ['to' => [$this->hidden->id], 'subject' => 's', 'body' => 'b']);
        $unknown = $this->actingAs($this->eve)->postJson($uri, ['to' => [$this->unknown], 'subject' => 's', 'body' => 'b']);

        expect($forbidden->status())->toBe(422)
            ->and($forbidden->json())->toBe($unknown->json())
            ->and($forbidden->getContent())->not->toContain('RedSecretName');
    }

    $id = $this->actingAs($this->eve)->postJson('/api/inbox/drafts', ['subject' => 's'])->assertCreated()->json('data.id');
    $forbidden = $this->actingAs($this->eve)->patchJson("/api/inbox/drafts/{$id}", ['cc' => [$this->hidden->id]]);
    $unknown = $this->actingAs($this->eve)->patchJson("/api/inbox/drafts/{$id}", ['cc' => [$this->unknown]]);

    expect($forbidden->status())->toBe(422)
        ->and($forbidden->json())->toBe($unknown->json());

    $this->actingAs($this->eve)->getJson("/api/inbox/drafts/{$id}")->assertOk()->assertJsonPath('data.recipients', []);
    expect(Message::query()->count())->toBe(1);
});

it('still lets a user block someone who can message them', function () {
    $red = $this->user('RedAlice');

    $this->actingAs($red)->postJson('/api/inbox/blocks', ['user_id' => $this->user('RedBob')->id, 'type' => 'block'])
        ->assertCreated()->assertJsonPath('data.user.name', 'RedBob');
});
