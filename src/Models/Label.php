<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Kurt\Modules\Core\Concerns\ResolvesUser;

/**
 * A user-defined label. Labels add to the system folders; an entry keeps its
 * folder and can carry any number of its owner's labels.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $color
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Model|null $user
 */
class Label extends Model
{
    use ResolvesUser;
    use SoftDeletes;

    protected $table = 'inbox_labels';

    /** @var list<string> */
    protected $fillable = ['name', 'color'];

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->userBelongsTo('user_id');
    }

    /**
     * @return BelongsToMany<Entry, $this>
     */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(Entry::class, 'inbox_entry_label', 'label_id', 'entry_id')->withTimestamps();
    }
}
