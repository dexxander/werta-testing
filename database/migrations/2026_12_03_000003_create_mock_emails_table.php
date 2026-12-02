<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DEMO ONLY: emails the platform "sends", shown in the /demo/inbox page instead of being mailed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mock_emails', function (Blueprint $table) {
            $table->id();
            $table->string('to_name');
            $table->string('to_email');
            $table->string('subject');
            $table->text('body');
            $table->string('kind', 40)->default('notice');      // review_invite | notice
            $table->string('invite_token', 64)->nullable();     // links to submission_reviews.invite_token
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_emails');
    }
};
