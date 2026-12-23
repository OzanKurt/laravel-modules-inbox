<?php

declare(strict_types=1);

use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Support\Collection;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\DatabaseSearch;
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

it('treats % and _ in the term as plain characters', function () {
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => '50% off', 'body' => 'x']);
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => '500 off', 'body' => 'a_c abc a!c']);
    $this->user('Ca_rol');

    expect(Inbox::search($this->bob, '50%')->count())->toBe(1)
        ->and(Inbox::search($this->bob, '%')->count())->toBe(1)
        ->and(Inbox::search($this->bob, 'a_c')->count())->toBe(1)
        ->and(Inbox::search($this->bob, 'a!c')->count())->toBe(1)
        ->and(Inbox::search($this->bob, 'Ca_ol')->count())->toBe(0);
});

it('does not match email addresses by default', function () {
    expect(Inbox::search($this->bob, '@example.test')->count())->toBe(0);
});

it('asks Scout for an explicit number of keys and still scopes them to the user', function () {
    $fake = new class
    {
        public static function search(string $term): object
        {
            return new class
            {
                public ?int $limit = null;

                public function take(int $limit): static
                {
                    $this->limit = $limit;

                    return $this;
                }

                public function keys(): Collection
                {
                    $GLOBALS['scoutLimit'] = $this->limit;

                    return Message::query()->pluck('id');
                }
            };
        }
    };
    config(['inbox.search.driver' => ScoutSearch::class, 'inbox.search.scout_model' => $fake::class]);
    $GLOBALS['scoutLimit'] = null;

    expect(Inbox::search($this->carol, 'anything')->count())->toBe(1)
        ->and($GLOBALS['scoutLimit'])->toBe(1000);
});

it('casts participant columns to text on Postgres and keeps the escape', function () {
    $method = new ReflectionMethod(DatabaseSearch::class, 'escapedLike');
    $expression = $method->invoke(app(DatabaseSearch::class), 'profile->name');

    expect($expression->getValue(new PostgresGrammar(DB::connection())))
        ->toBe("(\"profile\"->>'name')::text like ? escape '!'")
        ->and($expression->getValue(DB::connection()->getQueryGrammar()))
        ->toBe("json_extract(\"profile\", '$.\"name\"') like ? escape '!'");
});
