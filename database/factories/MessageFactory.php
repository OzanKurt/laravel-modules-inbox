<?php

declare(strict_types=1);

namespace Database\Factories\Kurt\Modules\Inbox;

use Illuminate\Database\Eloquent\Factories\Factory;
use Kurt\Modules\Inbox\Enums\BodyFormat;
use Kurt\Modules\Inbox\Models\Conversation;
use Kurt\Modules\Inbox\Models\Message;

/**
 * Raw message rows for admin and model tests. Real messages are created by the
 * Inbox service, which also writes recipients and mailbox entries.
 *
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $body = $this->faker->paragraph();

        return [
            'conversation_id' => Conversation::factory(),
            'subject' => $this->faker->sentence(4),
            'body' => '<p>'.$body.'</p>',
            'body_format' => BodyFormat::Html,
            'preview' => mb_substr($body, 0, 140),
            'sent_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['sent_at' => null]);
    }
}
