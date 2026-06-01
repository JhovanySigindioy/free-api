<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // =====================
        // ENUMS (Tablas de Lookup)
        // =====================

        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_name', 20)->primary();
        });
        DB::table('user_roles')->insertOrIgnore([
            ['role_name' => 'admin'],
            ['role_name' => 'office_manager'],
            ['role_name' => 'viewer']
        ]);

        Schema::create('payment_statuses', function (Blueprint $table) {
            $table->string('status_name', 20)->primary();
        });
        DB::table('payment_statuses')->insertOrIgnore([
            ['status_name' => 'Pendiente'],
            ['status_name' => 'En Proceso'],
            ['status_name' => 'Pagado']
        ]);

        Schema::create('invoice_statuses', function (Blueprint $table) {
            $table->string('status_name', 20)->primary();
        });
        DB::table('invoice_statuses')->insertOrIgnore([
            ['status_name' => 'emitida'],
            ['status_name' => 'anulada'],
            ['status_name' => 'reemplazada']
        ]);

        // =====================
        // TABLAS DE CATÁLOGO
        // =====================

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('nit', 20)->unique()->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->unique()->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('eps_list', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('arl_list', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('ccf_list', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('pension_fund_list', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // =====================
        // TABLAS BASE
        // =====================

        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('representative_name', 100);
            $table->text('logo_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role', 20);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();

            $table->foreign('role')->references('role_name')->on('user_roles');
        });

        Schema::create('user_offices', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('office_id')->constrained('offices')->onDelete('cascade');
            $table->primary(['user_id', 'office_id']);
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 100);
            $table->string('identification', 50)->unique();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('client_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->onDelete('cascade');
            $table->string('phone_number', 20);
            $table->timestamps();
            $table->unique(['client_id', 'phone_number']);
        });

        // =====================
        // TABLA DE FACTURAS (creada antes de monthly_affiliations para resolver la dependencia circular)
        // monthly_affiliation_id se añade aquí, y su FK se define en un ALTER TABLE posterior.
        // =====================

        Schema::create('facturas', function (Blueprint $table) {
            $table->id();
            $table->string('numero_factura', 50)->unique();
            $table->date('fecha_emision');
            $table->decimal('valor_total', 12, 2);
            $table->text('descripcion_general')->nullable();

            $table->string('invoice_status', 20)->default('emitida');
            $table->foreign('invoice_status')->references('status_name')->on('invoice_statuses');

            $table->string('pdf_path')->nullable();
            $table->foreignId('office_id')->constrained('offices')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('client_id')->constrained('clients')->onDelete('cascade');

            $table->unsignedBigInteger('monthly_affiliation_id')->nullable(); // Se hará NOT NULL después de añadir la FK
            $table->unsignedBigInteger('replaces_factura_id')->nullable();
            $table->timestamps();

            $table->foreign('replaces_factura_id')->references('id')->on('facturas')->onDelete('set null');
        });

        // =====================
        // HISTORIAL DE AFILIACIONES MENSUALES
        // =====================

        Schema::create('monthly_affiliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->onDelete('cascade');
            $table->integer('month')->comment('Mes (1-12)');
            $table->integer('year')->comment('Año (>=2000)');
            $table->decimal('value', 12, 2);
            $table->foreignId('eps_id')->nullable()->constrained('eps_list');
            $table->foreignId('arl_id')->nullable()->constrained('arl_list');
            $table->foreignId('ccf_id')->nullable()->constrained('ccf_list');
            $table->foreignId('pension_fund_id')->nullable()->constrained('pension_fund_list');
            $table->string('risk', 50)->nullable();
            $table->text('observation')->nullable();
            $table->string('paid_status', 20)->default('Pendiente');
            $table->timestamp('date_paid_received')->nullable();
            $table->timestamp('gov_record_completed_at')->nullable();
            $table->foreignId('office_id')->constrained('offices')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->onDelete('cascade');
            $table->boolean('is_auto_renewed')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users');
            $table->foreignId('factura_id')->nullable()->constrained('facturas')->onDelete('set null');
            $table->timestamps();

            $table->foreign('paid_status')->references('status_name')->on('payment_statuses');
        });

        Schema::create('clients_unsubscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliation_id')->constrained('monthly_affiliations');
            $table->timestamp('unsubscription_date')->default(DB::raw('CURRENT_TIMESTAMP'));
            $table->text('reason')->nullable();
            $table->decimal('cost', 10, 2)->default(0.00);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->text('observation')->nullable();
        });

        // =====================
        // PASO FINAL: AÑADIR CLAVES FORÁNEAS FALTANTES Y ÚLTIMOS ÍNDICES
        // =====================

        // Añadir la FK de facturas a monthly_affiliations
        Schema::table('facturas', function (Blueprint $table) {
            $table->foreign('monthly_affiliation_id')
                  ->references('id')
                  ->on('monthly_affiliations')
                  ->onDelete('cascade');

            // Asegúrate de que no haya nulos si quieres que sea NOT NULL.
            // Si hay datos existentes con nulos, esto fallará.
            // Si la tabla se crea de cero, puedes hacerlo directamente.
            $table->unsignedBigInteger('monthly_affiliation_id')->nullable(false)->change();
        });


        // =====================
        // ÍNDICES
        // =====================

        Schema::table('monthly_affiliations', function (Blueprint $table) {
            $table->index(['month', 'year'], 'idx_affiliations_month_year');
            $table->index('client_id', 'idx_affiliations_client_id');
            $table->index(['office_id', 'user_id'], 'idx_affiliations_office_user');
            $table->index('company_id', 'idx_affiliations_company_id');
            $table->index('factura_id', 'idx_affiliations_factura_id');
        });

        Schema::table('client_phones', function (Blueprint $table) {
            $table->index('client_id', 'idx_client_phones_client_id');
        });

        Schema::table('clients_unsubscriptions', function (Blueprint $table) {
            $table->index('affiliation_id', 'idx_unsubscriptions_affiliation_id');
        });

        Schema::table('facturas', function (Blueprint $table) {
            $table->index('numero_factura', 'idx_facturas_numero_factura');
            $table->index('client_id', 'idx_facturas_client_id');
            $table->index('office_id', 'idx_facturas_office_id');
            $table->index('invoice_status', 'idx_facturas_invoice_status');
            $table->index('monthly_affiliation_id', 'idx_facturas_monthly_affiliation_id');
            $table->index('replaces_factura_id', 'idx_facturas_replaces_factura_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->dropForeign(['monthly_affiliation_id']);
        });

        Schema::dropIfExists('clients_unsubscriptions');
        Schema::dropIfExists('monthly_affiliations');
        Schema::dropIfExists('facturas');
        Schema::dropIfExists('client_phones');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('user_offices');
        Schema::dropIfExists('users');
        Schema::dropIfExists('offices');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('pension_fund_list');
        Schema::dropIfExists('ccf_list');
        Schema::dropIfExists('arl_list');
        Schema::dropIfExists('eps_list');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('invoice_statuses');
        Schema::dropIfExists('payment_statuses');
        Schema::dropIfExists('user_roles');
    }
};