<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * The app has no users and no queue, so the tables of the Laravel skeleton for those go.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'password_reset_tokens', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
