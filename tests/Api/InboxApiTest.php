<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    Storage::fake('local');
    [$this->alice, $this->bob, $this->carol, $this->dave] = [$this->user('Alice'), $this->user('Bob'), $this->user('Carol'), $this->user('Dave')];
});

function entryFor($user, ?int $messageId = null): Entry
{
    return Entry::query()->where('user_id', $user->id)
        ->when($messageId, fn ($q) => $q->where('message_id', $messageId))
        ->orderByDesc('id')->firstOrFail();
}

it('requires authentication on every route', function () {
    $this->getJson('/api/inbox/folders/inbox')->assertUnauthorized();
    $this->postJson('/api/inbox/messages', [])->assertUnauthorized();
    $this->getJson('/api/inbox/unread-counts')->assertUnauthorized();
});

it('composes a message and keeps bcc out of every recipient response', function () {
    $response = $this->actingAs($this->alice)->postJson('/api/inbox/messages', [
        'to' => [$this->bob->id], 'cc' => [$this->carol->id], 'bcc' => [$this->dave->id],
        'subject' => 'Plan', 'body' => '<p onclick="x()">Hi</p><script>alert(1)</script>', 'client_token' => 'c-1',
    ])->assertCreated();

    expect($response->json('data.body'))->toBe('<p>Hi</p>')
        ->and(collect($response->json('data.recipients'))->pluck('type')->all())->toContain('bcc')
        ->and($response->json())->not->toHaveKey('data.client_token');

    $id = $response->json('data.id');

    // Recipients (to and cc) see no bcc anywhere.
    foreach ([$this->bob, $this->carol] as $viewer) {
        $entry = entryFor($viewer, $id);
        $show = $this->actingAs($viewer)->getJson("/api/inbox/entries/{$entry->id}")->assertOk();
        $thread = $this->actingAs($viewer)->getJson("/api/inbox/conversations/{$entry->conversation_id}")->assertOk();
        $list = $this->actingAs($viewer)->getJson('/api/inbox/folders/inbox')->assertOk();

        foreach ([$show, $thread, $list] as $r) {
            expect($r->getContent())->not->toContain('"bcc"')->not->toContain('Dave');
        }
    }

    // The bcc recipient sees only themselves as bcc.
    $daveShow = $this->actingAs($this->dave)->getJson('/api/inbox/entries/'.entryFor($this->dave, $id)->id)->assertOk();
    expect(collect($daveShow->json('data.message.recipients'))->where('type', 'bcc')->pluck('user.id')->all())->toBe([$this->dave->id]);

    // Repeating the token does not send twice.
    $this->actingAs($this->alice)->postJson('/api/inbox/messages', [
        'to' => [$this->bob->id], 'subject' => 'Plan', 'body' => 'x', 'client_token' => 'c-1',
    ])->assertCreated()->assertJsonPath('data.id', $id);
    expect(Message::query()->count())->toBe(1);
});

it('validates input and returns domain errors as JSON', function () {
    $this->actingAs($this->alice)->postJson('/api/inbox/messages', ['subject' => '', 'body' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors(['subject', 'body']);

    $this->actingAs($this->alice)->postJson('/api/inbox/messages', ['subject' => 's', 'body' => 'b'])
        ->assertUnprocessable()->assertJsonPath('message', 'Add at least one recipient.');

    $this->actingAs($this->alice)->postJson('/api/inbox/messages', ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b', 'client_token' => 'bad token!'])
        ->assertUnprocessable()->assertJsonValidationErrors(['client_token']);
});

it('rate limits sending with a 429 and Retry-After', function () {
    config(['inbox.sending.rate_limit.per_minute' => 1]);
    $payload = ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b'];

    $this->actingAs($this->alice)->postJson('/api/inbox/messages', $payload)->assertCreated();
    $this->actingAs($this->alice)->postJson('/api/inbox/messages', $payload)->assertStatus(429)->assertHeader('Retry-After');
});

it('lists a folder with cursor pagination and filters', function () {
    foreach (range(1, 3) as $i) {
        Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => "Message {$i}", 'body' => 'b']);
    }
    Inbox::star(entryFor($this->bob));

    $first = $this->actingAs($this->bob)->getJson('/api/inbox/folders/inbox?per_page=2')->assertOk();
    expect($first->json('data'))->toHaveCount(2)
        ->and($first->json('data.0.message.subject'))->toBe('Message 3')
        ->and($first->json('data.0.message'))->not->toHaveKey('body');

    $next = $this->actingAs($this->bob)->getJson('/api/inbox/folders/inbox?per_page=2&cursor='.$first->json('meta.next_cursor'))->assertOk();
    expect($next->json('data'))->toHaveCount(1)->and($next->json('meta.next_cursor'))->toBeNull();

    $this->actingAs($this->bob)->getJson('/api/inbox/folders/inbox?starred=1')->assertJsonCount(1, 'data');
    $this->actingAs($this->bob)->getJson('/api/inbox/folders/inbox?q=Message%202')->assertJsonCount(1, 'data');
    $this->actingAs($this->bob)->getJson('/api/inbox/folders/inbox?unread=1')->assertJsonCount(3, 'data');
    $this->actingAs($this->bob)->getJson('/api/inbox/folders/nope')->assertNotFound();
    $this->actingAs($this->alice)->getJson('/api/inbox/folders/sent')->assertJsonCount(3, 'data');
});

it('updates, trashes, restores and purges an entry it owns only', function () {
    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
    $entry = entryFor($this->bob, $message->id);
    $label = Inbox::createLabel($this->bob, 'Work');

    $this->actingAs($this->bob)->patchJson("/api/inbox/entries/{$entry->id}", [
        'folder' => 'archive', 'read' => true, 'starred' => true, 'labels' => [$label->id],
        'user_id' => $this->carol->id,
    ])->assertOk()
        ->assertJsonPath('data.folder', 'archive')
        ->assertJsonPath('data.read', true)
        ->assertJsonPath('data.starred', true)
        ->assertJsonPath('data.labels.0.name', 'Work');

    expect($entry->fresh()->user_id)->toBe($this->bob->id);

    $this->actingAs($this->carol)->getJson("/api/inbox/entries/{$entry->id}")->assertNotFound();
    $this->actingAs($this->carol)->patchJson("/api/inbox/entries/{$entry->id}", ['read' => false])->assertNotFound();
    $this->actingAs($this->carol)->deleteJson("/api/inbox/entries/{$entry->id}")->assertNotFound();

    $this->actingAs($this->bob)->patchJson("/api/inbox/entries/{$entry->id}", ['folder' => 'drafts'])->assertUnprocessable();

    $this->actingAs($this->bob)->deleteJson("/api/inbox/entries/{$entry->id}")->assertNoContent();
    $this->actingAs($this->bob)->getJson('/api/inbox/folders/trash')->assertJsonCount(1, 'data')->assertJsonPath('data.0.folder', 'trash');
    $this->actingAs($this->bob)->postJson("/api/inbox/entries/{$entry->id}/restore")->assertOk()->assertJsonPath('data.folder', 'archive');
    $this->actingAs($this->bob)->deleteJson("/api/inbox/entries/{$entry->id}/purge")->assertNoContent();
    $this->actingAs($this->bob)->getJson("/api/inbox/entries/{$entry->id}")->assertNotFound();
});

it('shows a conversation only to participants', function () {
    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
    Inbox::reply($this->bob, entryFor($this->bob, $message->id), ['body' => 'r']);

    $this->actingAs($this->bob)->getJson("/api/inbox/conversations/{$message->conversation_id}")
        ->assertOk()->assertJsonCount(2, 'data.entries');
    $this->actingAs($this->carol)->getJson("/api/inbox/conversations/{$message->conversation_id}")->assertNotFound();
});

it('replies and forwards through the API with participant checks', function () {
    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 'Plan', 'body' => 'b']);
    $bobEntry = entryFor($this->bob, $message->id);

    $this->actingAs($this->bob)->postJson("/api/inbox/entries/{$bobEntry->id}/reply", ['body' => 'ok', 'all' => true])
        ->assertCreated()->assertJsonPath('data.subject', 'Re: Plan')
        ->assertJsonCount(1, 'data.recipients');

    $this->actingAs($this->bob)->postJson("/api/inbox/entries/{$bobEntry->id}/forward", ['to' => [$this->carol->id], 'body' => 'fyi'])
        ->assertCreated()->assertJsonPath('data.subject', 'Fwd: Plan');

    $this->actingAs($this->carol)->postJson("/api/inbox/entries/{$bobEntry->id}/reply", ['body' => 'x'])->assertNotFound();
});

it('autosaves, edits and sends a draft only for its author', function () {
    $created = $this->actingAs($this->alice)->postJson('/api/inbox/drafts', ['subject' => 'Draft', 'body' => '**hi**', 'format' => 'markdown'])
        ->assertCreated()->assertJsonPath('data.is_draft', true)->assertJsonPath('data.body_source', '**hi**');
    $id = $created->json('data.id');

    $this->actingAs($this->alice)->patchJson("/api/inbox/drafts/{$id}", ['to' => [$this->bob->id]])
        ->assertOk()->assertJsonPath('data.subject', 'Draft')->assertJsonPath('data.body', '<p><strong>hi</strong></p>');

    $this->actingAs($this->alice)->getJson("/api/inbox/drafts/{$id}")->assertOk();
    $this->actingAs($this->bob)->getJson("/api/inbox/drafts/{$id}")->assertNotFound();
    $this->actingAs($this->bob)->patchJson("/api/inbox/drafts/{$id}", ['subject' => 'x'])->assertNotFound();
    $this->actingAs($this->bob)->postJson("/api/inbox/drafts/{$id}/send")->assertNotFound();

    $this->actingAs($this->alice)->postJson("/api/inbox/drafts/{$id}/send")->assertOk()->assertJsonPath('data.is_draft', false);
    // Sent: no longer a draft, so the draft routes no longer resolve it.
    $this->actingAs($this->alice)->patchJson("/api/inbox/drafts/{$id}", ['subject' => 'x'])->assertNotFound();

    $other = $this->actingAs($this->alice)->postJson('/api/inbox/drafts', ['subject' => 'x'])->json('data.id');
    $this->actingAs($this->bob)->deleteJson("/api/inbox/drafts/{$other}")->assertNotFound();
    $this->actingAs($this->alice)->deleteJson("/api/inbox/drafts/{$other}")->assertNoContent();
});

it('uploads to a draft and downloads only with access, with range support', function () {
    $draftId = $this->actingAs($this->alice)->postJson('/api/inbox/drafts', ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b'])->json('data.id');

    $this->actingAs($this->bob)->postJson("/api/inbox/drafts/{$draftId}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('n.txt', 'x'),
    ])->assertNotFound();

    $upload = $this->actingAs($this->alice)->postJson("/api/inbox/drafts/{$draftId}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('notes.txt', 'hello world, inbox'),
    ])->assertCreated()->assertJsonPath('data.name', 'notes.txt')->assertJsonPath('data.mime_type', 'text/plain');
    $mediaId = $upload->json('data.id');
    expect($upload->json('data.download_url'))->toEndWith("/api/inbox/attachments/{$mediaId}");

    // Only the author can fetch a draft file.
    $this->actingAs($this->bob)->get("/api/inbox/attachments/{$mediaId}")->assertNotFound();
    $this->actingAs($this->alice)->get("/api/inbox/attachments/{$mediaId}")->assertOk();

    $this->actingAs($this->alice)->postJson("/api/inbox/drafts/{$draftId}/send")->assertOk();

    $full = $this->actingAs($this->bob)->get("/api/inbox/attachments/{$mediaId}")->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    expect($full->headers->get('Content-Disposition'))->toContain('attachment')->toContain('notes.txt');

    $partial = $this->actingAs($this->bob)->get("/api/inbox/attachments/{$mediaId}", ['Range' => 'bytes=0-4']);
    $partial->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-4/18');
    ob_start();
    $partial->baseResponse->sendContent();
    expect(ob_get_clean())->toBe('hello');

    $this->actingAs($this->carol)->get("/api/inbox/attachments/{$mediaId}")->assertNotFound();
    $this->actingAs($this->carol)->get('/api/inbox/attachments/999999')->assertNotFound();
});

it('removes an attachment from a draft', function () {
    $draftId = $this->actingAs($this->alice)->postJson('/api/inbox/drafts', ['subject' => 's'])->json('data.id');
    $mediaId = $this->actingAs($this->alice)->postJson("/api/inbox/drafts/{$draftId}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('n.txt', 'plain text notes'),
    ])->assertCreated()->json('data.id');

    $this->actingAs($this->bob)->deleteJson("/api/inbox/drafts/{$draftId}/attachments/{$mediaId}")->assertNotFound();
    $this->actingAs($this->alice)->deleteJson("/api/inbox/drafts/{$draftId}/attachments/{$mediaId}")->assertNoContent();
    $this->actingAs($this->alice)->deleteJson("/api/inbox/drafts/{$draftId}/attachments/{$mediaId}")->assertNotFound();
});

it('rejects a disallowed upload with 422', function () {
    $draftId = $this->actingAs($this->alice)->postJson('/api/inbox/drafts', ['subject' => 's'])->json('data.id');

    $this->actingAs($this->alice)->postJson("/api/inbox/drafts/{$draftId}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('x.png', '<?php system($_GET[1]);'),
    ])->assertUnprocessable();
});

it('returns unread counts', function () {
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);

    $this->actingAs($this->bob)->getJson('/api/inbox/unread-counts')->assertOk()->assertJsonPath('data.inbox', 1);
});

it('manages blocks and labels', function () {
    $this->actingAs($this->bob)->postJson('/api/inbox/blocks', ['user_id' => $this->alice->id, 'type' => 'junk'])
        ->assertCreated()->assertJsonPath('data.type', 'junk')->assertJsonPath('data.user.name', 'Alice');
    $this->actingAs($this->bob)->postJson('/api/inbox/blocks', ['user_id' => $this->carol->id, 'type' => 'block'])->assertCreated();
    $this->actingAs($this->bob)->postJson('/api/inbox/blocks', ['user_id' => $this->bob->id, 'type' => 'block'])->assertUnprocessable();
    $this->actingAs($this->bob)->getJson('/api/inbox/blocks')->assertJsonCount(2, 'data');
    $this->actingAs($this->bob)->deleteJson("/api/inbox/blocks/{$this->carol->id}")->assertNoContent();
    $this->actingAs($this->bob)->getJson('/api/inbox/blocks')->assertJsonCount(1, 'data');

    $label = $this->actingAs($this->bob)->postJson('/api/inbox/labels', ['name' => 'Work', 'color' => '#00ff00'])->assertCreated()->json('data.id');
    $this->actingAs($this->bob)->postJson('/api/inbox/labels', ['name' => 'Work'])->assertUnprocessable();
    $this->actingAs($this->alice)->postJson('/api/inbox/labels', ['name' => 'Work'])->assertCreated();
    $this->actingAs($this->bob)->getJson('/api/inbox/labels')->assertJsonCount(1, 'data');
    $this->actingAs($this->alice)->deleteJson("/api/inbox/labels/{$label}")->assertNotFound();
    $this->actingAs($this->bob)->deleteJson("/api/inbox/labels/{$label}")->assertNoContent();
});

it('does not expose the ids of earlier messages a later recipient never held', function () {
    $original = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'private', 'body' => 'b']);
    $forward = Inbox::forward($this->bob, $original, ['to' => [$this->carol->id], 'body' => 'fyi']);
    $reply = Inbox::reply($this->carol, $forward, ['body' => 'thanks']);

    foreach ([$forward, $reply] as $message) {
        $json = $this->actingAs($this->carol)->getJson('/api/inbox/entries/'.entryFor($this->carol, $message->id)->id)->assertOk()->json('data.message');

        expect($json)->not->toHaveKey('parent_id')->not->toHaveKey('forwarded_from_id');
    }
});
