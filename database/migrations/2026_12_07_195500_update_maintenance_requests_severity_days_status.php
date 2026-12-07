<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            if (Schema::hasColumn('maintenance_requests', 'priority') && ! Schema::hasColumn('maintenance_requests', 'severity')) {
                $table->renameColumn('priority', 'severity');
            }
        });

        Schema::table('maintenance_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('maintenance_requests', 'recommended_days')) {
                $table->unsignedInteger('recommended_days')->nullable()->after('severity');
            }
        });

        DB::table('maintenance_requests')
            ->where('status', 'submitted')
            ->update(['status' => 'created']);
    }

    public function down(): void
    {
        DB::table('maintenance_requests')
            ->where('status', 'created')
            ->update(['status' => 'submitted']);

        Schema::table('maintenance_requests', function (Blueprint $table) {
            if (Schema::hasColumn('maintenance_requests', 'recommended_days')) {
                $table->dropColumn('recommended_days');
            }

            if (Schema::hasColumn('maintenance_requests', 'severity') && ! Schema::hasColumn('maintenance_requests', 'priority')) {
                $table->renameColumn('severity', 'priority');
            }
        });
    }
};
