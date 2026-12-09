<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_extension_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->char('maintenance_request_id', 26);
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

            $table->index(['maintenance_request_id', 'status'], 'mnt_ext_req_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_extension_requests');
    }
};
