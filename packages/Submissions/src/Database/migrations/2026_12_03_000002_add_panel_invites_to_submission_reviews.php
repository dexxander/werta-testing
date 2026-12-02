<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review panel of 5: up to 2 reviewers suggested by the author, the rest drawn at random.
 * Each panel member is invited by email and accepts or declines.
 * Status flow: pending_approval (outside reviewer, CV check) → invited → assigned (accepted) → completed | declined.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_reviews', function (Blueprint $table) {
            $table->string('source', 20)->default('admin')->after('status'); // suggested | random | admin
            $table->string('invite_token', 64)->nullable()->unique()->after('source');
            $table->timestamp('invited_at')->nullable()->after('assigned_at');
            $table->timestamp('responded_at')->nullable()->after('invited_at');
        });
    }

    public function down(): void
    {
        Schema::table('submission_reviews', function (Blueprint $table) {
            $table->dropUnique(['invite_token']);
            $table->dropColumn(['source', 'invite_token', 'invited_at', 'responded_at']);
        });
    }
};
