<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Paso 1: Eliminar la columna vieja
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->dropColumn('unsubscription_date');
        });

        // Paso 2: Agregar la nueva columna
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->timestamp('paid_date')->nullable()->after('affiliation_id');
        });
    }

    public function down()
    {
        // Paso 1: Eliminar la nueva columna
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->dropColumn('paid_date');
        });

        // Paso 2: Restaurar la columna original
        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->timestamp('unsubscription_date')->default(DB::raw('CURRENT_TIMESTAMP'))->after('affiliation_id');
        });
    }
};
