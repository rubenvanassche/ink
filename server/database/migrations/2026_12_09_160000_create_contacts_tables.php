<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('number')->unique();
            $table->string('username_hash');
            $table->string('home_url')->nullable();
            $table->string('ctag')->nullable();
            $table->string('lists')->nullable();

            $table->unsignedInteger('cards_with_birthday')->nullable();
            $table->unsignedInteger('list_members')->nullable();
            $table->unsignedInteger('list_birthdays')->nullable();
            $table->unsignedInteger('family_list_members')->nullable();
            $table->unsignedInteger('family_list_birthdays')->nullable();
            $table->unsignedInteger('skipped_birthdays')->nullable();
            $table->json('problems')->nullable();

            $table->timestamp('synced_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();
        });

        Schema::create('contact_birthdays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_account_id')->constrained()->cascadeOnDelete();
            $table->string('uid_hash');
            $table->string('first_name');
            $table->string('full_name');
            $table->unsignedTinyInteger('month');
            $table->unsignedTinyInteger('day');
            $table->unsignedSmallInteger('year')->nullable();
            $table->boolean('family');

            $table->unique(['contact_account_id', 'uid_hash']);
        });
    }
};
