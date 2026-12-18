<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_requests', function (Blueprint $table) {
            $table->unsignedInteger('sleep_seconds')->nullable()->change();
        });

        Schema::table('device_requests', function (Blueprint $table) {
            $table->string('protocol')->default('familieframe')->after('requested_at');
            $table->string('endpoint')->nullable()->after('protocol');
            $table->json('extra')->nullable()->after('seconds_since_previous');
        });
    }
};
