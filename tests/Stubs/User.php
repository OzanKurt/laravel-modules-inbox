<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Tests\Stubs;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Kurt\Modules\Inbox\Concerns\IsInboxParticipant;
use Kurt\Modules\Inbox\Contracts\InboxParticipant;

final class User extends Authenticatable implements InboxParticipant
{
    use IsInboxParticipant;
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}
