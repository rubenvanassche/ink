<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tesserae_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->unique();
            $table->string('mac')->unique();
            $table->string('announced_id')->nullable();
            $table->string('kind')->nullable();
            $table->string('firmware')->nullable();

            $table->timestamp('approved_at')->nullable();
            $table->string('token_hash')->nullable()->unique();
            $table->timestamp('token_used_at')->nullable();
            $table->timestamp('repair_requested_at')->nullable();

            $table->string('button_frame')->nullable();
            $table->timestamp('button_pressed_at')->nullable();
            $table->unsignedBigInteger('last_button_event_id')->nullable();
            $table->string('failed_frame')->nullable();
            $table->string('frame_answer')->nullable();
            $table->timestamp('frame_answered_at')->nullable();

            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }
};
