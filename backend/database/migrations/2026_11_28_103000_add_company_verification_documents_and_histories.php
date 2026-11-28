<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('tax_code', 50)->nullable()->after('website_url');
            $table->string('legal_representative', 150)->nullable()->after('tax_code');
            $table->string('address', 255)->nullable()->after('legal_representative');
            $table->string('verification_request_status', 30)->default('not_submitted')->after('verification_status');
            $table->timestamp('verification_submitted_at')->nullable()->after('verification_request_status');
        });

        // Backfill các công ty đã được duyệt trước đó sang approved
        DB::table('companies')
            ->where('verification_status', 'verified')
            ->update(['verification_request_status' => 'approved']);

        Schema::create('company_verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('original_filename', 255);
            $table->string('storage_key', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('company_verification_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users');
            $table->string('action', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_verification_histories');
        Schema::dropIfExists('company_verification_documents');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'tax_code',
                'legal_representative',
                'address',
                'verification_request_status',
                'verification_submitted_at',
            ]);
        });
    }
};
