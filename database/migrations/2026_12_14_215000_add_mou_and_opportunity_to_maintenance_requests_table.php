<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->char('property_id', 26)->nullable()->change();
            $table->foreignUlid('mou_id')->nullable()->after('property_id')->constrained('mous')->nullOnDelete();
            $table->foreignUlid('opportunity_id')->nullable()->after('mou_id')->constrained('opportunities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropForeign(['mou_id']);
            $table->dropForeign(['opportunity_id']);
            $table->dropColumn(['mou_id', 'opportunity_id']);
            $table->char('property_id', 26)->nullable(false)->change();
        });
    }
};
