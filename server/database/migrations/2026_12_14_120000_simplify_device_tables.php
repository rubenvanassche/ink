<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The server speaks the Tesserae protocol only and registers a device on its first discover,
 * so the columns of the own contract and of the approval step go.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('device_requests')->whereNull('endpoint')->update(['endpoint' => 'frame']);

        Schema::table('device_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_request_id');
        });

        Schema::table('device_requests', function (Blueprint $table) {
            $table->dropColumn([
                'protocol',
                'wake_reason',
                'wifi_ms',
                'reset_reason',
                'prev_awake_ms',
                'prev_result',
                'failed_wakes',
                'if_none_match',
                'etag',
                'slot_at',
                'rendered_on_request',
                'seconds_since_previous',
                'extra',
            ]);
        });

        Schema::table('tesserae_devices', function (Blueprint $table) {
            $table->dropColumn(['announced_id', 'kind', 'approved_at', 'token_used_at', 'repair_requested_at']);
        });
    }
};
