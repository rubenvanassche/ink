<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_requests', function (Blueprint $table) {
            $table->id();
            $table->timestamp('requested_at');

            $table->string('device_id')->nullable();
            $table->string('firmware')->nullable();
            $table->string('wake_reason')->nullable();
            $table->unsignedInteger('battery_mv')->nullable();
            $table->integer('rssi')->nullable();
            $table->unsignedInteger('wifi_ms')->nullable();
            $table->string('reset_reason')->nullable();
            $table->unsignedInteger('prev_awake_ms')->nullable();
            $table->string('prev_result')->nullable();
            $table->unsignedInteger('failed_wakes')->nullable();
            $table->string('if_none_match')->nullable();

            $table->unsignedSmallInteger('status');
            $table->string('etag')->nullable();
            $table->unsignedInteger('sleep_seconds');
            $table->timestamp('slot_at')->nullable();
            $table->string('frame')->nullable();
            $table->boolean('rendered_on_request')->default(false);

            $table->foreignId('previous_request_id')->nullable()->constrained('device_requests')->nullOnDelete();
            $table->unsignedInteger('seconds_since_previous')->nullable();

            $table->index(['device_id', 'requested_at']);
            $table->index('requested_at');
        });
    }
};
