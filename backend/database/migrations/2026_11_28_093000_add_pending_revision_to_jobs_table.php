<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->json('pending_revision_payload')->nullable()->after('hidden_reason');
            $table->timestamp('pending_revision_submitted_at')->nullable()->after('pending_revision_payload');
            $table->text('revision_rejection_reason')->nullable()->after('pending_revision_submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn([
                'pending_revision_payload',
                'pending_revision_submitted_at',
                'revision_rejection_reason',
            ]);
        });
    }
};
