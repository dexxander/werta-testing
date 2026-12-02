<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviewers are internal by default. An author may suggest an outside reviewer,
 * who joins the pool only after an admin checks their CV (origin = external).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviewers', function (Blueprint $table) {
            $table->string('origin', 20)->default('internal')->after('status');
            $table->string('position')->nullable()->after('title');
            $table->string('phone', 40)->nullable()->after('email');
            $table->string('cv_path')->nullable()->after('proof_path');
            $table->string('suggested_by')->nullable()->after('cv_path'); // author key, e.g. client:Client User
        });
    }

    public function down(): void
    {
        Schema::table('reviewers', function (Blueprint $table) {
            $table->dropColumn(['origin', 'position', 'phone', 'cv_path', 'suggested_by']);
        });
    }
};
