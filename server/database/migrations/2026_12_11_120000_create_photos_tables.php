<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_albums', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name')->nullable();
            $table->unsignedInteger('skipped_videos')->default(0);
            $table->unsignedInteger('skipped_unreadable')->default(0);

            $table->timestamp('synced_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_album_id')->constrained()->cascadeOnDelete();
            $table->string('asset_id');
            $table->string('fingerprint');
            $table->string('file');
            $table->string('rendition');
            $table->string('checksum');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('bytes');
            $table->timestamp('taken_at')->nullable();
            $table->timestamp('first_seen_at');

            $table->timestamps();

            $table->unique(['photo_album_id', 'asset_id']);
            $table->index('fingerprint');
        });
    }
};
