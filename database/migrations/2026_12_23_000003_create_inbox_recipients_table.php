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

        Schema::create('inbox_recipients', function (Blueprint $table) use ($users): void {
            $table->id();
            $table->foreignId('message_id')->constrained('inbox_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained($users)->cascadeOnDelete();
            $table->string('type', 8);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['message_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_recipients');
    }
};
