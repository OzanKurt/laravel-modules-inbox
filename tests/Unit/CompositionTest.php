<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Kurt\Modules\Inbox\Enums\BodyFormat;
use Kurt\Modules\Inbox\Support\Composition;

it('normalises ids, format and token', function () {
    $user = $this->user('Ann');

    $c = Composition::from([
        'to' => [$user, 2, '3', '', null, 2],
        'cc' => 4,
        'format' => 'markdown',
        'client_token' => '',
        'attachments' => [UploadedFile::fake()->create('a.txt'), 'not a file'],
    ]);

    expect($c->to)->toBe([$user->id, 2, '3'])
        ->and($c->cc)->toBe([4])
        ->and($c->format)->toBe(BodyFormat::Markdown)
        ->and($c->clientToken)->toBeNull()
        ->and($c->attachments)->toHaveCount(1)
        ->and(Composition::from($c))->toBe($c);
});

it('ranks to over cc over bcc', function () {
    expect((new Composition(to: [1], cc: [1, 2], bcc: [2, 3]))->addressees())
        ->toBe(['2' => 'cc', '3' => 'bcc', '1' => 'to']);
});
