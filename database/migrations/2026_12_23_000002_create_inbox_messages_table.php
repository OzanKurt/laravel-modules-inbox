<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $users = config('auth.providers.users.table', 'users');

        Schema::create('inbox_messages', function (Blueprint $table) use ($users): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            // Nullable so recipients keep their copy when the sender's account is deleted.
            $table->foreignId('sender_id')->nullable()->constrained($users)->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('inbox_messages')->nullOnDelete();
            $table->foreignId('forwarded_from_id')->nullable()->constrained('inbox_messages')->nullOnDelete();
            $table->string('subject');
            // Always sanitised HTML, safe to render as is.
            $table->longText('body');
            // The markdown source of a markdown message, kept for editing drafts.
            $table->longText('body_source')->nullable();
            $table->string('body_format', 16)->default('html');
            $table->string('preview')->default('');
            // Client-supplied idempotency token, unique per sender.
            $table->string('client_token', 64)->nullable();
            // Null while the message is a draft.
            $table->timestamp('sent_at')->nullable();
            // Set by moderation; a hidden message disappears for every participant.
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['sender_id', 'client_token']);
            $table->index(['conversation_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_messages');
    }
};
