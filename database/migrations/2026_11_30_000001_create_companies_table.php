<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * iGaming and affiliate companies to approach directly, whether or not
 * they have an opening right now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type')->nullable()->index();
            $table->string('headquarters')->nullable()->index();
            $table->string('remote_policy')->default('unknown')->index();
            $table->string('website', 1024)->nullable();
            $table->string('careers_url', 1024)->nullable();
            $table->string('linkedin_url', 1024)->nullable();
            $table->string('contact_email')->nullable();
            $table->text('about')->nullable();

            // Public job feed, checked every morning by jobs:fetch.
            $table->string('careers_board')->nullable();
            $table->string('careers_board_slug')->nullable();
            $table->timestamp('board_checked_at')->nullable();
            $table->unsignedSmallInteger('board_open_jobs')->nullable();
            $table->string('board_error')->nullable();

            // My outreach.
            $table->string('outreach_status')->default('not_contacted')->index();
            $table->date('contacted_on')->nullable();
            $table->date('follow_up_on')->nullable()->index();
            $table->string('outreach_subject')->nullable();
            $table->longText('outreach_email')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
