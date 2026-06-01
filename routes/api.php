<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Importa todos tus controladores necesarios.
// Es una buena práctica usar la sintaxis de grupo si tienes muchos controladores en el mismo namespace.
use App\Http\Controllers\{
    FacturaController,
    ReportsController,
    ClientAffiliationDataController,
    AffiliationCopyController,
    ListsController,
    AuthController,
    CompanyController,
    OfficeController,
    EpsController,
    ArlController,
    BulkAffiliationController,
    CcfController,
    PensionFundController,
    UserController,
    UserOfficeController,
    ClientController,
    ClientPhoneController,
    MonthlyAffiliationController, // Ya manejamos aquí eliminar y actualizar estado de pago
    ClientsUnsubscriptionController, // Pendiente de crear, pero ya importado, // Pendiente de crear, pero ya importado
    PasswordController
};


// --- Rutas Públicas (NO requieren autenticación JWT) ---

// Ruta de utilidad para generar hashes (útil para desarrollo y seeding)
Route::post('/generate-hash', function (Request $request) {
    $request->validate([
        'password' => 'required|string|min:4',
    ]);

    return response()->json([
        'original' => $request->password,
        'hash' => Hash::make($request->password),
    ]);
});

// Ruta de Login JWT (por naturaleza, el login no requiere un token previo)
Route::post('auth/login', [AuthController::class, 'login']);


// Rutas para Listas de Catálogo (asumimos que son públicas, si necesitan auth, mover al grupo de abajo)
Route::get('/lists', [ListsController::class, 'getCatalogLists']);
Route::get('/password', [PasswordController::class, 'hash']);

Route::get('/facturas/{id}/download', [FacturaController::class, 'downloadPdf']);

Route::post('/bulk-affiliations/upload', [BulkAffiliationController::class, 'upload']);





// --- Rutas Protegidas (Requieren autenticación JWT) ---
// Todas las rutas dentro de este grupo requerirán un token JWT válido en el encabezado Authorization.
Route::middleware('auth:api')->group(function () {
    
    Route::get('/reports/monthly-affiliations', [ReportsController::class, 'getMonthlyAffiliationsReport']);
    
    Route::get('/reports/daily-old-paid-affiliations', [ReportsController::class, 'getDailyOldAffiliationsPaidReport']);

    Route::get('/reports/daily-new-users', [ReportsController::class, 'getNewDailyAffiliationsReport']);

    Route::post('/facturas/generate-from-affiliation', [FacturaController::class, 'generateFromMonthlyAffiliation']);

    // Rutas de Autenticación protegidas
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Afiliaciones Mensuales - Operaciones específicas (No son API Resources estándar)
    // El frontend envía POST a /monthly_affiliations para COPIAR afiliaciones
    Route::post('/monthly-affiliations-copy', [AffiliationCopyController::class, 'copyAffiliations']);

    Route::put('/affiliations', [MonthlyAffiliationController::class, 'updateAffiliationAndClient']);

    // El frontend envía POST a /affiliations para OBTENER los datos de afiliaciones para la tabla
    Route::post('/affiliations', [ClientAffiliationDataController::class, 'index']);

    // El frontend envía DELETE a /affiliations para ELIMINAR (lógicamente) una afiliación
    Route::delete('/affiliations', [MonthlyAffiliationController::class, 'destroy']);


    // // Afiliaciones mensuales (CRUD por ID - aparte de las operaciones específicas de arriba)
    Route::apiResource('monthly-affiliations', MonthlyAffiliationController::class);
    // Route::post('monthly-affiliations', MonthlyAffiliationController::class, 'store');

    // El frontend envía PUT a /affiliations/paid para ACTUALIZAR el estado de pago
    Route::put('/affiliations/paid', [MonthlyAffiliationController::class, 'updatePaidStatus']);

    Route::get('/reports/total-earnings', [ReportsController::class, 'getTotalEarnings']);

    Route::get('/affiliations/history/inactive', [ClientsUnsubscriptionController::class, 'index']);

    Route::put('/affiliations/unsubscriptions/update', [ClientsUnsubscriptionController::class, 'update']);

    Route::put('/unsubscriptions/update-paid-status', [ClientsUnsubscriptionController::class, 'updateUnsubscriptionPaidStatus']);




    // --- Rutas de Recursos API (CRUD estándar por ID) ---
    // Todas estas rutas de apiResource ahora están protegidas por JWT.

    // // Empresas
    // Route::apiResource('companies', CompanyController::class);

    // // Oficinas
    // Route::apiResource('offices', OfficeController::class);

    // // EPS
    // Route::apiResource('eps', EpsController::class);

    // // ARL
    // Route::apiResource('arl', ArlController::class);

    // // CCF
    // Route::apiResource('ccf', CcfController::class);

    // // Fondos de Pensiones
    // Route::apiResource('pension-funds', PensionFundController::class);

    // // Usuarios
    // Route::apiResource('users', UserController::class);

    // // Usuarios por oficina (relación many-to-many, tabla pivote)
    // // Route::apiResource('user-offices', UserOfficeController::class);

    // // Clientes
    // Route::apiResource('clients', ClientController::class);

    // // Teléfonos de clientes
    // Route::apiResource('client-phones', ClientPhoneController::class);



    // // Retiros de clientes (Desafiliaciones)
    // Route::apiResource('clients-unsubscriptions', ClientsUnsubscriptionController::class);
});
