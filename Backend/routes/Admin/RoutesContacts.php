<?php

use App\Http\Controllers\ContactController;

Route::get('/contacts', [ContactController::class, 'index']);
Route::get('/contacts/chat/', [ContactController::class, 'indexChat']);
Route::get('/contacts/reportes', [ContactController::class, 'indexReportes']);
Route::get('/contacts/{id}', [ContactController::class, 'show']);
Route::post('/contacts', [ContactController::class, 'store']);
Route::put('/contacts/{id}', [ContactController::class, 'update']);
Route::delete('/contacts/{id}', [ContactController::class, 'destroy']);
Route::get('/mensajes-no-leidos', [ContactController::class, 'mensajesPendientes']);
Route::get('/contacts-columns', [ContactController::class, 'getContactTableColumns']);


Route::post('/contacts/import', [ContactController::class, 'import']);

Route::post('/download-errors-pdf', [ContactController::class, 'downloadExcelWithErrors']);

Route::get('/download-excel-example', function () {
    $filePath = public_path('filesSystem/excelEjemplo.xls');

    if (file_exists($filePath)) {
        return response()->download($filePath);
    }

    return response()->json(['error' => 'El archivo de ejemplo no se encuentra disponible.'], 404);
});




