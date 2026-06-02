<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('Api_Sichat');
});

require __DIR__ . '/Admin/RoutesMicrosipAuthorizersWeb.php';

use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\WhatsappWebhookController;
use App\Http\Controllers\PaymentWebhookController;

Route::post('/webhook', [WhatsappWebhookController::class, 'handle']);
Route::get('/webhook', [WhatsappWebhookController::class, 'verify']);

Route::post('/webhook/mercadopago', [PaymentWebhookController::class, 'handle'])
    ->middleware('mp.webhook');

// Patron compatible con el usado en otras plataformas (wpbox): el token
// secreto va en la ruta. GET = verificacion de Meta, POST = mensajes entrantes.
Route::post('/webhook/wpbox/receive/{token}', [WhatsappWebhookController::class, 'handle']);
Route::get('/webhook/wpbox/receive/{token}', [WhatsappWebhookController::class, 'verify']);

Route::get('/campaigns-pending', function () {
    // $command = 'php ' . base_path('artisan') . ' campaigns:send-pending';
    // $descriptorspec = [
    //     0 => ['pipe', 'r'],  // stdin
    //     1 => ['pipe', 'w'],  // stdout
    //     2 => ['pipe', 'w']   // stderr
    // ];

    // // Ejecutar el comando en segundo plano sin bloquear la respuesta
    // $process = proc_open($command, $descriptorspec, $pipes);

    // if (is_resource($process)) {
    //     proc_close($process);
    // }
    $command = 'nohup php ' . base_path('artisan') . ' campaigns:send-pending > /dev/null 2>&1 &';

    exec($command);

    return response()->json(['status' => 'success', 'message' => 'Campañas pendientes enviándose en segundo plano']);
});


Route::get('/check_admin_chat_inactivity', function () {
    Artisan::call('check:admin_chat_inactivity');
    return response()->json(['status' => 'success', 'message' => 'Todo correcto']);
});

Route::get('/queue-restart', function () {
    exec('php artisan queue:restart');
    return response()->json(['status' => 'success', 'message' => 'Queue worker restarted successfully']);
});
