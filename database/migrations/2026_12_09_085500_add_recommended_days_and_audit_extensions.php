<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audits', function (Blueprint $table) {
            if (! Schema::hasColumn('audits', 'recommended_days')) {
                $table->unsignedInteger('recommended_days')->nullable()->after('scheduled_at');
            }
        });

        Schema::create('audit_extension_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->char('audit_id', 26);
            $table->unsignedInteger('current_recommended_days')->nullable();
            $table->unsignedInteger('requested_extra_days');
            $table->unsignedInteger('proposed_total_days')->nullable();
            $table->text('reason');
            $table->string('status')->default('pending');
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['audit_id', 'status'], 'aud_ext_req_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_extension_requests');

        Schema::table('audits', function (Blueprint $table) {
            if (Schema::hasColumn('audits', 'recommended_days')) {
                $table->dropColumn('recommended_days');
            }
        });
    }
};
