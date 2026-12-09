<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('condition');
            $table->text('message');
            $table->timestamp('raised_at');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('cleared_at')->nullable();

            $table->index(['condition', 'cleared_at']);
        });
    }
};
