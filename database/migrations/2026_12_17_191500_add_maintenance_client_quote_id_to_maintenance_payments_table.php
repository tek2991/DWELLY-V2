<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_payments', function (Blueprint $table) {
            $table->foreignUlid('maintenance_client_quote_id')
                ->nullable()
                ->after('maintenance_request_id')
                ->constrained('maintenance_client_quotes')
                ->nullOnDelete();

            $table->index('maintenance_client_quote_id');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_payments', function (Blueprint $table) {
            $table->dropForeign(['maintenance_client_quote_id']);
            $table->dropColumn('maintenance_client_quote_id');
        });
    }
};
