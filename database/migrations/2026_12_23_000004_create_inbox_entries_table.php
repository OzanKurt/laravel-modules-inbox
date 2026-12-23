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

        // One row per participant per message: the participant's own copy.
        Schema::create('inbox_entries', function (Blueprint $table) use ($users): void {
            $table->id();
            $table->foreignId('message_id')->constrained('inbox_messages')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained($users)->cascadeOnDelete();
            // sender or recipient; a self-addressed message has one of each.
            $table->string('role', 16);
            $table->string('folder', 16);
            $table->timestamp('read_at')->nullable();
            $table->boolean('starred')->default(false);
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
            // Trash marker: a trashed entry keeps its folder, so restore only clears it.
            $table->softDeletes();

            $table->unique(['message_id', 'user_id', 'role']);
            $table->index(['user_id', 'folder', 'deleted_at']);
            $table->index(['user_id', 'conversation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_entries');
    }
};
