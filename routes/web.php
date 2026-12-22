<?php

use App\Http\Controllers\AdvanceController;
use App\Http\Controllers\AdvanceReportController;
use App\Http\Controllers\AguinaldoController;
use App\Http\Controllers\AttendanceExportController;
use App\Http\Controllers\AttendanceFaceMarkController;
use App\Http\Controllers\AttendancePdfReportController;
use App\Http\Controllers\CashPaymentSheetController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractReportController;
use App\Http\Controllers\DisbursementBatchController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeFaceController;
use App\Http\Controllers\EmployeeLeaveController;
use App\Http\Controllers\EmployeeReportController;
use App\Http\Controllers\FaceEnrollmentController;
use App\Http\Controllers\LiquidacionController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MerchandiseReportController;
use App\Http\Controllers\MerchandiseWithdrawalController;
use App\Http\Controllers\MobileLinkController;
use App\Http\Controllers\OrgChartController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollGeneratorController;
use App\Http\Controllers\PayrollReceiptsController;
use App\Http\Controllers\PayrollSimulationController;
use App\Http\Controllers\SalaryReportController;
use App\Http\Controllers\ScheduleEmployeeController;
use App\Http\Controllers\ShiftPlannerController;
use App\Http\Controllers\TerminalInstallSheetController;
use App\Http\Controllers\TerminalSetupController;
use App\Http\Controllers\VacationDocumentController;
use App\Http\Controllers\VacationReportController;
use App\Http\Controllers\WarningController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas Públicas - Marcación de Asistencia
|--------------------------------------------------------------------------
|
| Rutas para el sistema de marcación facial sin autenticación.
| Estas rutas son accesibles desde kioscos/terminales públicas.
|
*/

Route::get('/marcar', [AttendanceFaceMarkController::class, 'show'])->name('mark.show');
Route::get('/marcar/manifest.json', [AttendanceFaceMarkController::class, 'markManifest'])->name('mark.manifest');

// Terminal legacy — mantener activa hasta migrar todos los dispositivos físicos
Route::get('/terminal', [AttendanceFaceMarkController::class, 'terminal'])->name('terminal.legacy');

// Terminal identificada por código — nueva arquitectura
Route::get('/terminal/{code}', [AttendanceFaceMarkController::class, 'terminalByCode'])->name('terminal.show');
Route::get('/terminal/{code}/manifest.json', [AttendanceFaceMarkController::class, 'terminalManifest'])->name('terminal.manifest');

// Provisión del terminal como PWA offline — enlace de un solo uso generado desde TerminalResource,
// emite el token Sanctum que el terminal usará contra la API de sincronización (routes/api.php).
// Prefijo explícito en el throttle: sin él, comparte bucket de rate limit (por
// IP, sin distinguir ruta — ver ThrottleRequests::resolveRequestSignature())
// con cualquier otra ruta pública que use 'throttle:X,Y' sin prefijo, como
// 'registro-facial' más abajo.
// El token viaja en el fragmento (`#`) de `/terminal/{code}/setup` y se manda por POST al
// reclamar, nunca en la ruta (quedaría en los access logs). La ruta con token en el path
// es el formato anterior y solo explica que el enlace ya no sirve.
Route::prefix('terminal/{code}/setup')->name('terminal.setup.')->middleware('throttle:10,1,terminal-setup')->group(function () {
    Route::get('/', [TerminalSetupController::class, 'show'])->name('show');
    Route::post('/claim', [TerminalSetupController::class, 'claim'])->name('claim');
    Route::get('/{setupToken}', [TerminalSetupController::class, 'legacy'])->name('legacy');
});

// Vinculación del dispositivo personal para marcación offline — el propio empleado se
// identifica con CI + fecha de nacimiento (sin enlace de un solo uso generado por
// un admin, a diferencia del terminal: acá el dato personal ES la credencial).
// Emite el token Sanctum que el dispositivo usará contra la API de sincronización
// (routes/api.php, prefijo v1/mobile). El POST (intento de credencial) tiene
// throttling más estricto que el GET (solo carga la página) — CI+fecha de
// nacimiento es una credencial de baja entropía, más fácil de fuerza bruta
// que el token random de 64 caracteres del setup de terminales.
Route::prefix('vincular-dispositivo')->name('device-link.')->group(function () {
    Route::get('/', [MobileLinkController::class, 'show'])->name('show')->middleware('throttle:20,1,device-link-show');
    // Prefijos distintos en cada throttle: sin esto, ambos comparten la misma clave de
    // rate limit (dominio+IP — Laravel no distingue por maxAttempts/decayMinutes ni por
    // ruta), y cada request cuenta doble contra un único bucket compartido.
    Route::post('/', [MobileLinkController::class, 'claim'])->name('claim')->middleware([
        'throttle:5,1,device-link-minute',
        'throttle:15,1440,device-link-day',
    ]);
});

/*
|--------------------------------------------------------------------------
| Rutas Públicas - Auto-registro Facial
|--------------------------------------------------------------------------
|
| Rutas para que empleados registren su rostro sin autenticación.
| El acceso se controla mediante token único y temporal.
|
*/

// Prefijo explícito por el mismo motivo que 'terminal.setup' arriba.
Route::prefix('registro-facial')->name('face-enrollment.')->middleware('throttle:10,1,face-enrollment')->group(function () {
    Route::get('/{token}', [FaceEnrollmentController::class, 'show'])->name('show');
    Route::post('/{token}', [FaceEnrollmentController::class, 'store'])->name('store');
});

/*
|--------------------------------------------------------------------------
| Rutas Autenticadas
|--------------------------------------------------------------------------
|
| Rutas que requieren autenticación de usuario.
| Incluyen exportaciones, gestión de horarios, recibos, etc.
|
*/

Route::middleware(['auth'])->group(function () {

    // Captura de rostro de empleados
    Route::prefix('employees/{employee}')->name('face.')->middleware('can:update,employee')->group(function () {
        Route::get('/capture-face', [EmployeeFaceController::class, 'show'])->name('capture');
        Route::post('/capture-face', [EmployeeFaceController::class, 'store'])->name('capture.store');
    });

    // Foto de un registro facial (disco privado, sin URL pública)
    Route::get('/registros-faciales/{faceEnrollment}/foto', [FaceEnrollmentController::class, 'snapshot'])
        ->middleware('can:view,faceEnrollment')
        ->name('face-enrollments.snapshot');

    // Exportación de asistencias
    Route::get('/asistencias/{attendance_day}/export', [AttendanceExportController::class, 'export'])
        ->middleware('can:view,attendance_day')
        ->name('attendance-days.export');

    // Recibos de pago (nómina)
    Route::prefix('recibos/{payroll}')->name('payrolls.')->middleware('can:view,payroll')->group(function () {
        Route::get('/download', [PayrollController::class, 'download'])->name('download');
        Route::get('/view', [PayrollController::class, 'view'])->name('view');
    });
    Route::get('/recibos/temp/{filename}', [PayrollController::class, 'downloadTemp'])
        ->middleware('can:viewAny,App\\Models\\Payroll')
        ->name('payrolls.download.temp')
        ->where('filename', '.+');

    // Recibos de aguinaldo (13° salario)
    Route::get('/aguinaldos/{aguinaldo}/download', [AguinaldoController::class, 'download'])->middleware('can:view,aguinaldo')->name('aguinaldos.download');

    // Liquidaciones (finiquitos)
    Route::prefix('liquidaciones/{liquidacion}')->name('liquidaciones.')->middleware('can:view,liquidacion')->group(function () {
        Route::get('/download', [LiquidacionController::class, 'download'])->name('download');
        Route::get('/firmado', [LiquidacionController::class, 'signed'])->name('signed');
        Route::get('/view', [LiquidacionController::class, 'view'])->name('view');
    });

    // Hoja de instalación de terminales (PDF, sin secretos)
    Route::middleware('can:viewAny,App\\Models\\DisbursementBatch')->prefix('/planillas-efectivo/{sheet}')->group(function () {
        Route::get('/planilla', [CashPaymentSheetController::class, 'sheet'])->name('cash-sheets.sheet');
        Route::get('/constancias', [CashPaymentSheetController::class, 'receipts'])->name('cash-sheets.receipts');
        Route::get('/firmada', [CashPaymentSheetController::class, 'signed'])->name('cash-sheets.signed');
    });
    Route::get('/terminales/{terminal}/hoja-instalacion', [TerminalInstallSheetController::class, 'show'])->name('terminals.install-sheet');

    // Documentos del legajo (los privados no tienen URL pública)
    Route::get('/documentos/{document}/descargar', [DocumentController::class, 'download'])->middleware('can:view,document')->name('documents.download');

    // Amonestaciones
    Route::get('/amonestaciones/{warning}/pdf', [WarningController::class, 'show'])->middleware('can:view,warning')->name('warnings.pdf');
    Route::get('/amonestaciones/{warning}/firmado', [WarningController::class, 'signed'])->middleware('can:view,warning')->name('warnings.signed');

    // Préstamos y adelantos (rutas estáticas deben ir ANTES de las dinámicas con {advance})
    Route::get('/prestamos/{loan}/pdf', [LoanController::class, 'show'])->middleware('can:view,loan')->name('loans.pdf');
    Route::get('/prestamos/{loan}/comprobante', [LoanController::class, 'receipt'])->middleware('can:view,loan')->name('loans.receipt');
    Route::get('/retiros-mercaderia/reporte/pdf', [MerchandiseReportController::class, 'pdf'])->middleware('can:viewAny,App\\Models\\MerchandiseWithdrawal')->name('merchandise.report.pdf');
    Route::get('/retiros-mercaderia/{merchandiseWithdrawal}/pdf', [MerchandiseWithdrawalController::class, 'show'])->middleware('can:view,merchandiseWithdrawal')->name('merchandise-withdrawals.pdf');
    Route::get('/retiros-mercaderia/{merchandiseWithdrawal}/firmado', [MerchandiseWithdrawalController::class, 'signed'])->middleware('can:view,merchandiseWithdrawal')->name('merchandise-withdrawals.signed');
    Route::get('/adelantos/pdf/masivo', [AdvanceController::class, 'bulkPdf'])->middleware('can:viewAny,App\\Models\\Advance')->name('advances.pdf.bulk');
    Route::get('/adelantos/reporte/pdf', [AdvanceReportController::class, 'pdf'])->middleware('can:viewAny,App\\Models\\Advance')->name('advances.report.pdf');
    Route::get('/nominas/generador/{period}/verificacion', [PayrollGeneratorController::class, 'verification'])->middleware('can:view,period')->name('payroll-generator.verification');
    Route::get('/lotes-bancarios/{disbursementBatch}/txt', [DisbursementBatchController::class, 'txt'])->middleware('can:view,disbursementBatch')->name('disbursement-batches.txt');
    Route::get('/lotes-bancarios/{disbursementBatch}/archivo', [DisbursementBatchController::class, 'file'])->middleware('can:view,disbursementBatch')->name('disbursement-batches.file');
    Route::get('/lotes-bancarios/{disbursementBatch}/comprobante', [DisbursementBatchController::class, 'confirmation'])->middleware('can:view,disbursementBatch')->name('disbursement-batches.confirmation');
    Route::get('/nominas/{period}/recibos/zip', [PayrollReceiptsController::class, 'zip'])->middleware('can:view,period')->name('payroll-receipts.zip');
    Route::get('/nominas/{period}/recibos/pdf', [PayrollReceiptsController::class, 'pdf'])->middleware('can:view,period')->name('payroll-receipts.pdf');
    Route::get('/nominas/simulacion/excel', [PayrollSimulationController::class, 'excel'])->middleware('can:viewAny,App\\Models\\PayrollPeriod')->name('payroll-simulation.excel');
    Route::get('/nominas/reporte/salarios/pdf', [SalaryReportController::class, 'pdf'])->middleware('can:viewAny,App\\Models\\Payroll')->name('salary-report.pdf');
    Route::get('/asistencia/reporte/asistencias/pdf', [AttendancePdfReportController::class, 'attendance'])->middleware('can:viewAny,App\\Models\\AttendanceDay')->name('attendance.report.attendance.pdf');
    Route::get('/asistencia/reporte/ausencias/pdf', [AttendancePdfReportController::class, 'absence'])->middleware('can:viewAny,App\\Models\\AttendanceDay')->name('attendance.report.absence.pdf');
    Route::get('/asistencia/reporte/overtime/pdf', [AttendancePdfReportController::class, 'overtime'])->middleware('can:viewAny,App\\Models\\AttendanceDay')->name('attendance.report.overtime.pdf');
    Route::get('/empleados/reporte/pdf', [EmployeeReportController::class, 'pdf'])->middleware('can:viewAny,App\\Models\\Employee')->name('employees.report.pdf');
    Route::get('/licencias/{leave}/documento', [EmployeeLeaveController::class, 'document'])->middleware('can:view,leave')->name('employee-leaves.document');
    Route::get('/adelantos/{advance}/comprobante', [AdvanceController::class, 'receipt'])->middleware('can:view,advance')->name('advances.receipt');
    Route::get('/adelantos/{advance}/pdf', [AdvanceController::class, 'show'])->middleware('can:view,advance')->name('advances.pdf');

    // Reportes de contratos (rutas estáticas deben ir ANTES de /contratos/{contract}/pdf)
    Route::get('/contratos/reporte/pdf', [ContractReportController::class, 'pdf'])
        ->middleware('can:viewAny,App\\Models\\Contract')
        ->name('contracts.report.pdf');

    // Contratos laborales
    Route::get('/contratos/{contract}/pdf', [ContractController::class, 'show'])->middleware('can:view,contract')->name('contracts.pdf');
    Route::get('/preview/plantilla-contrato/{contractTemplate}', [ContractController::class, 'previewTemplate'])->middleware('can:view,contractTemplate')->name('contract-templates.preview');

    // Legajo del empleado
    Route::get('/empleados/{employee}/legajo', [EmployeeController::class, 'legajo'])->middleware('can:view,employee')->name('employees.legajo');

    // Administración de horarios
    Route::post('/admin/schedules/{schedule}/remove-employee/{employee}', [ScheduleEmployeeController::class, 'removeEmployee'])
        ->middleware('can:update,schedule')
        ->name('schedules.remove-employee');

    // Documentos y reportes de vacaciones
    Route::get('/vacaciones/documentos/{filename}', [VacationDocumentController::class, 'download'])
        ->middleware('can:viewAny,App\\Models\\Vacation')
        ->name('vacation.documents.download');
    Route::get('/vacaciones/reporte/pdf', [VacationReportController::class, 'pdf'])
        ->middleware('can:viewAny,App\\Models\\Vacation')
        ->name('vacation.report.pdf');

    // Descarga de archivos de log
    Route::get('/logs/download', [LogController::class, 'download'])->middleware('can:super-admin')->name('logs.download');

    // Organigrama de empresas
    Route::prefix('empresas/{company}')->name('org-chart.')->middleware('can:view,company')->group(function () {
        Route::get('/organigrama', [OrgChartController::class, 'show'])->name('show');
        Route::get('/organigrama/pdf', [OrgChartController::class, 'exportPdf'])->name('pdf');
    });

    // Planificador visual de turnos rotativos
    Route::prefix('admin/shift-planner')->name('shift-planner.')->middleware('can:viewAny,App\\Models\\Schedule')->group(function () {
        Route::get('/data', [ShiftPlannerController::class, 'data'])->name('data');
        Route::get('/shifts', [ShiftPlannerController::class, 'shifts'])->name('shifts');
        Route::get('/export', [ShiftPlannerController::class, 'export'])->name('export');
        Route::post('/copy-week', [ShiftPlannerController::class, 'copyWeek'])->middleware('can:update_schedule')->name('copy-week');
        Route::post('/override', [ShiftPlannerController::class, 'storeOverride'])->middleware('can:update_schedule')->name('override.store');
        Route::delete('/override', [ShiftPlannerController::class, 'destroyOverride'])->middleware('can:update_schedule')->name('override.destroy');
    });
});
