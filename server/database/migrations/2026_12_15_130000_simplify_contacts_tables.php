<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('contact_birthdays', 'contact_birthdays_old');

        Schema::create('contact_birthdays', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('account');
            $table->string('first_name');
            $table->string('full_name');
            $table->unsignedTinyInteger('month');
            $table->unsignedTinyInteger('day');
            $table->unsignedSmallInteger('year')->nullable();
            $table->boolean('family');

            $table->index('account');
        });

        DB::table('contact_birthdays')->insertUsing(
            ['account', 'first_name', 'full_name', 'month', 'day', 'year', 'family'],
            DB::table('contact_birthdays_old')
                ->join('contact_accounts', 'contact_accounts.id', '=', 'contact_birthdays_old.contact_account_id')
                ->select('contact_accounts.number', 'first_name', 'full_name', 'month', 'day', 'year', 'family'),
        );

        Schema::drop('contact_birthdays_old');
        Schema::drop('contact_accounts');
    }
};
