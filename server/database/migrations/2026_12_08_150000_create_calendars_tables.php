<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendars', function (Blueprint $table) {
            $table->id();
            $table->string('entity_id')->unique();

            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('refreshed_from')->nullable();
            $table->timestamp('refreshed_until')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('title');
            $table->boolean('all_day');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->unique(['calendar_id', 'key']);
            $table->index(['calendar_id', 'starts_on']);
            $table->index(['calendar_id', 'starts_at']);
        });
    }
};
