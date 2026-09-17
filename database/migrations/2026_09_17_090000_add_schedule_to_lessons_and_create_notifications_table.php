<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dateTime('available_from')->nullable()->after('is_published');
            $table->dateTime('due_at')->nullable()->after('available_from');
            $table->index(['is_published', 'available_from', 'due_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropIndex(['is_published', 'available_from', 'due_at']);
            $table->dropColumn(['available_from', 'due_at']);
        });
    }
};
