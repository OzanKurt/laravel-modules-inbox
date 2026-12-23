<?php

declare(strict_types=1);

namespace Database\Factories\Kurt\Modules\Inbox;

use Illuminate\Database\Eloquent\Factories\Factory;
use Kurt\Modules\Inbox\Models\Conversation;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => $this->faker->sentence(4),
            'last_message_at' => now(),
        ];
    }
}
