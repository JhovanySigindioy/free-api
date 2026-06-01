<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->string('paid_status', 20)
                  ->default('Pendiente')
                  ->after('cost');

            $table->foreign('paid_status')
                  ->references('status_name')
                  ->on('payment_statuses')
                  ->onDelete('restrict'); // Puedes usar cascade|set null|restrict según lo que quieras
        });
    }

    public function down(): void
    {
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->dropForeign(['paid_status']);
            $table->dropColumn('paid_status');
        });
    }
};

