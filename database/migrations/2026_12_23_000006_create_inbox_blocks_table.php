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

        // A user's rule about another user: junk (route to junk) or block (drop).
        Schema::create('inbox_blocks', function (Blueprint $table) use ($users): void {
            $table->id();
            $table->foreignId('user_id')->constrained($users)->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained($users)->cascadeOnDelete();
            $table->string('type', 8);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'blocked_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_blocks');
    }
};
