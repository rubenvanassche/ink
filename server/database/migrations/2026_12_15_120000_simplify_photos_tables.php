<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->json('faces')->nullable();
            $table->boolean('hidden')->default(false);
        });

        foreach (DB::table('photos')->get() as $photo) {
            DB::table('photos')->where('id', $photo->id)->update([
                'faces' => DB::table('photo_faces')->where('photo', "album/{$photo->file}")->whereNull('error')->value('faces'),
                'hidden' => DB::table('hidden_photos')->where('key', "album:{$photo->fingerprint}")->exists(),
            ]);
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn(['rendition', 'bytes', 'first_seen_at']);
        });

        Schema::table('photo_albums', function (Blueprint $table) {
            $table->dropColumn(['skipped_videos', 'skipped_unreadable', 'changed_at']);
        });

        Schema::drop('photo_faces');
        Schema::drop('hidden_photos');
        Schema::drop('photo_showings');
    }
};
