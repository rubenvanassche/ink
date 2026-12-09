<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_faces', function (Blueprint $table) {
            $table->id();
            $table->string('photo')->unique();
            $table->string('file_signature');
            $table->string('detector');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->json('faces')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('detected_at');

            $table->timestamps();
        });

        Schema::create('hidden_photos', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->timestamp('hidden_at');

            $table->timestamps();
        });

        Schema::create('photo_showings', function (Blueprint $table) {
            $table->id();
            $table->string('slot')->unique();
            $table->string('photo');
            $table->string('photo_key');
            $table->unsignedInteger('round');
            $table->timestamp('shown_at');

            $table->timestamps();

            $table->index(['round', 'photo_key']);
            $table->index('photo_key');
        });
    }
};
