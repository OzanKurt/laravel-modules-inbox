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

        Schema::create('inbox_labels', function (Blueprint $table) use ($users): void {
            $table->id();
            $table->foreignId('user_id')->constrained($users)->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('color', 16)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('inbox_entry_label', function (Blueprint $table): void {
            $table->foreignId('entry_id')->constrained('inbox_entries')->cascadeOnDelete();
            $table->foreignId('label_id')->constrained('inbox_labels')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['entry_id', 'label_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_entry_label');
        Schema::dropIfExists('inbox_labels');
    }
};
