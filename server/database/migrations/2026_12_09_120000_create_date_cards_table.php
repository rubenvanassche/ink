<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('date_cards', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('decoration')->nullable();
            $table->string('rule');
            $table->unsignedSmallInteger('priority');
            $table->json('weather')->nullable();
            $table->timestamps();
        });
    }
};
