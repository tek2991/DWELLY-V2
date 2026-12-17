<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('audits', function (Blueprint $table) {
            if (! Schema::hasColumn('audits', 'recommended_date')) {
                $table->date('recommended_date')->nullable()->after('recommended_days');
            }
        });

        Schema::create('audit_date_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->char('audit_id', 26);
            $table->date('previous_date')->nullable();
            $table->date('new_date');
            $table->text('remark');
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('audit_id', 'aud_date_logs_aud_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_date_logs');

        Schema::table('audits', function (Blueprint $table) {
            if (Schema::hasColumn('audits', 'recommended_date')) {
                $table->dropColumn('recommended_date');
            }
        });
    }
};
