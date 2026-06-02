<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Group;
use App\Models\Config;
use App\Models\Contact;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Validator;


class ConfiguracionController extends Controller
{

    public static function get()
    {
        //  Nos traemos la configuracion de la base de datos
        $configs = \DB::table('configs')->whereIn('key', [
            'horaEntrada',
            'horaSalida',
            'horaEntradaComida',
            'horaSalidaComida',
            'diaInicio',
            'diaTermino',
            'nombreEmpresa',
            'respuestaSaludo',
            'respuestaAgradecimiento',
            'nameSurvey',
            'lenguageSurvey',
            'withImagen',
            'URL_MICROSIP',
            'TOKEN_MICROSIP',
            'mercado_access_token',
            'mercado_notification_token',
            'microsip_envio_label',
            'microsip_cliente_label',
        ])->pluck('value', 'key');




        // Armamos el objeto antes de enviarlo al frontend
        // El bloque WEBHOOK (credenciales WhatsApp) se removio: ahora se
        // gestionan en "Numeros de WhatsApp" (numero Principal) via
        // WhatsAppCredentials. El .env solo queda como fallback.
        $data = [
            'PUSHER' => [
                'PUSHER_APP_ID' => env('PUSHER_APP_ID'),
                'PUSHER_APP_KEY' => env('PUSHER_APP_KEY'),
                'PUSHER_APP_SECRET' => env('PUSHER_APP_SECRET'),
            ],

            'SCHEDULES' => \DB::table('horarios')
                ->orderBy('id_dia')
                ->select('id_dia', 'nombre_dia', 'horaEntrada', 'horaSalida', 'horaEntradaComida', 'horaSalidaComida', 'cerrado')
                ->get(),

            'DEFAULT_MESSAGES' => [
                'nombreEmpresa' => $configs->get('nombreEmpresa'),
                'respuestaSaludo' => $configs->get('respuestaSaludo'),
                'respuestaAgradecimiento' => $configs->get('respuestaAgradecimiento'),
            ],

            'SURVEY' => [
                'nameSurvey' => $configs->get('nameSurvey'),
                'lenguageSurvey' => $configs->get('lenguageSurvey'),
                'withImagen' => $configs->get('withImagen'),
            ],

            'MICROSIP' => [
                'URL_MICROSIP' => env('URL_MICROSIP'),
                'TOKEN_MICROSIP' => env('TOKEN_MICROSIP'),
            ],

            'CONFIG_MICROSIP' => [
                'cliente_id' => is_numeric(env('MICROSIP_CAT_CLIENTE_ID')) ? (int) env('MICROSIP_CAT_CLIENTE_ID') : null,
                'almacen_id' => is_numeric(env('MICROSIP_CAT_ALMACEN_ID')) ? (int) env('MICROSIP_CAT_ALMACEN_ID') : null,
                'sucursal_id' => is_numeric(env('MICROSIP_CAT_SUCURSAL_ID')) ? (int) env('MICROSIP_CAT_SUCURSAL_ID') : null,
                'vendedor_id' => is_numeric(env('MICROSIP_CAT_VENDEDOR_ID')) ? (int) env('MICROSIP_CAT_VENDEDOR_ID') : null,
                'envio_id' => is_numeric(env('MICROSIP_CAT_ENVIO_ID')) ? (int) env('MICROSIP_CAT_ENVIO_ID') : null,
                'envio_label' => $configs->get('microsip_envio_label', ''),
                'cliente_label' => $configs->get('microsip_cliente_label', ''),
                'serpapi_key' => env('SERPAPI_KEY'),
                'serie_carrito' => env('MICROSIP_SERIE_CARRITO', 'PED'),
            ],

            'MERCADO_PAGO' => [
                'mercado_access_token' => $configs->get('mercado_access_token', ''),
                'mercado_notification_token' => $configs->get('mercado_notification_token', ''),
                'webhook_url' => (function () {
                    $override = trim((string) (env('MERCADOPAGO_WEBHOOK_URL', '') ?? ''));
                    return $override !== ''
                        ? rtrim($override, '/') . '/webhook/mercadopago'
                        : url('/webhook/mercadopago');
                })(),
            ],

            'licencia_configuracion' => [
                'licencia' => env('licencia'),
                'clave_producto' => env('clave_producto'),
                'hardware_id' => env('hardware_id'),
            ],

        ];

        return ApiResponse::response('success', 'OK', $data, 200);
    }
    public function savePusher(Request $request)
    {
        // Filtrar solo los parámetros permitidos
        $input = $request->only([
            'PUSHER_APP_ID',
            'PUSHER_APP_KEY',
            'PUSHER_APP_SECRET',
        ]);

        // Validar que todas las variables estén presentes
        $validated = $request->validate([
            'PUSHER_APP_ID' => 'required|string',
            'PUSHER_APP_KEY' => 'required|string',
            'PUSHER_APP_SECRET' => 'required|string',
        ]);

        // Recorre cada clave y valor para actualizar el archivo .env
        foreach ($validated as $key => $value) {
            $this->setEnvValue($key, $value);
        }

        return ApiResponse::response('success', 'Variables modificadas correctamente', [], 200);
    }

    public function saveSchedules(Request $request)
    {
        $dias = [
            'Domingo',
            'Lunes',
            'Martes',
            'Miércoles',
            'Jueves',
            'Viernes',
            'Sábado',
        ];

        $validated = $request->validate([
            'horarios' => 'required|array|size:7',
            'horarios.*.horaEntrada' => 'nullable|date_format:H:i',
            'horarios.*.horaSalida' => 'nullable|date_format:H:i',
            'horarios.*.horaEntradaComida' => 'nullable|date_format:H:i',
            'horarios.*.horaSalidaComida' => 'nullable|date_format:H:i',
            'horarios.*.cerrado' => 'required|in:S,N',
        ]);

        foreach ($dias as $index => $dia) {
            $horario = $request->horarios[$index];

            \DB::table('horarios')->updateOrInsert(
                ['id_dia' => $index],
                [
                    'nombre_dia' => $dia,
                    'horaEntrada' => $horario['horaEntrada'] ?? '',
                    'horaSalida' => $horario['horaSalida'] ?? '',
                    'horaEntradaComida' => $horario['horaEntradaComida'] ?? '',
                    'horaSalidaComida' => $horario['horaSalidaComida'] ?? '',
                    'cerrado' => $horario['cerrado'],
                ]
            );
        }

        return ApiResponse::response('success', 'Horarios guardados correctamente', [], 200);
    }


    public function saveDefaultMessages(Request $request)
    {
        // Filtrar solo los parámetros permitidos
        $input = $request->only([
            'nombreEmpresa',
            'respuestaSaludo',
            'respuestaAgradecimiento',
        ]);

        $validated = $request->validate([
            'nombreEmpresa' => 'required|string',
            'respuestaSaludo' => 'required|string',
            'respuestaAgradecimiento' => 'required|string'
        ]);

        // Actualizar los valores en la tabla de configuración
        foreach ($validated as $key => $value) {
            // Verifica si existe el registro con el `key`, de lo contrario, lo crea
            \DB::table('configs')->updateOrInsert(
                ['key' => $key], // Criterio para identificar el registro
                ['value' => $value] // Valor que será actualizado
            );
        }

        return ApiResponse::response('success', 'Variables modificadas correctamente', [], 200);
    }
    public function saveSurveySettings(Request $request)
    {
        // Filtrar solo los parámetros permitidos

        $validated = $request->validate([
            'nameSurvey' => 'required|string',
            'lenguageSurvey' => 'required|string',
            'withImagen' => 'required|string'
        ]);

        // Actualizar los valores en la tabla de configuración
        foreach (['nameSurvey', 'lenguageSurvey', 'withImagen'] as $key) {
            \DB::table('configs')->updateOrInsert(
                ['key' => $key],
                ['value' => $validated[$key]]
            );
        }

        if ($request->hasFile('imagenEncuesta')) {
            $file = $request->file('imagenEncuesta');
            $nombreArchivo = uniqid('encuesta_') . '.' . $file->getClientOriginalExtension();

            // Ruta absoluta a /public/imagenes
            $rutaDestino = public_path('imagenes');

            // Crea la carpeta si no existe
            if (!file_exists($rutaDestino)) {
                mkdir($rutaDestino, 0755, true);
            }

            // Mueve el archivo a /public/imagenes
            $file->move($rutaDestino, $nombreArchivo);

            // Guarda el nombre del archivo en la tabla configs
            \DB::table('configs')->updateOrInsert(
                ['key' => 'imagenEncuesta'],
                ['value' => $nombreArchivo]
            );
        }


        return ApiResponse::response('success', 'Configuracion de encucesta guardado correctamente', [], 200);
    }
    public function saveApiMicrosipSettings(Request $request)
    {
        // Filtrar solo los parámetros permitidos
        $input = $request->only([
            'URL_MICROSIP',
            'TOKEN_MICROSIP',
        ]);

        $validated = $request->validate([
            'URL_MICROSIP' => 'required|string',
            'TOKEN_MICROSIP' => 'required|string'
        ]);

        // Actualizar los valores en la tabla de configuración
        foreach ($validated as $key => $value) {
            // Verifica si existe el registro con el `key`, de lo contrario, lo crea
            foreach ($validated as $key => $value) {
                $this->setEnvValue($key, $value);
            }
        }

        return ApiResponse::response('success', 'Configuracion de MICROSIP guardado correctamente', [], 200);
    }
    public function saveConfigMicrosip(Request $request)
    {
        $validated = $request->validate([
            'cliente_id' => 'nullable',
            'almacen_id' => 'nullable',
            'sucursal_id' => 'nullable',
            'vendedor_id' => 'nullable',
            'envio_id' => 'nullable',
            'envio_label' => 'nullable|string',
            'cliente_label' => 'nullable|string',
            'serpapi_key' => 'nullable|string',
            'serie_carrito' => 'nullable|string|max:10|regex:/^[A-Za-z0-9]+$/',
        ]);

        $map = [
            'cliente_id' => 'MICROSIP_CAT_CLIENTE_ID',
            'almacen_id' => 'MICROSIP_CAT_ALMACEN_ID',
            'sucursal_id' => 'MICROSIP_CAT_SUCURSAL_ID',
            'vendedor_id' => 'MICROSIP_CAT_VENDEDOR_ID',
            'envio_id' => 'MICROSIP_CAT_ENVIO_ID',
            'serpapi_key' => 'SERPAPI_KEY',
            'serie_carrito' => 'MICROSIP_SERIE_CARRITO',
        ];

        foreach ($map as $campo => $envKey) {
            $this->setEnvValue($envKey, (string) ($validated[$campo] ?? ''));
        }

        // El nombre del articulo de envio va a la BD (configs), no al .env: puede
        // tener espacios y romperia el parseo del .env. Solo es para mostrarlo en
        // el selector al recargar; el pedido usa MICROSIP_CAT_ENVIO_ID.
        \DB::table('configs')->updateOrInsert(
            ['key' => 'microsip_envio_label'],
            ['value' => (string) ($validated['envio_label'] ?? '')],
        );

        // Idem cliente_label: el nombre del cliente puede traer comas/acentos.
        \DB::table('configs')->updateOrInsert(
            ['key' => 'microsip_cliente_label'],
            ['value' => (string) ($validated['cliente_label'] ?? '')],
        );

        return ApiResponse::response('success', 'Parametros del agente Microsip guardados correctamente', [], 200);
    }
    public function saveMercadoPagoSettings(Request $request)
    {
        $validated = $request->validate([
            'mercado_access_token' => 'required|string',
            'mercado_notification_token' => 'required|string',
        ]);

        foreach ($validated as $key => $value) {
            \DB::table('configs')->updateOrInsert(
                ['key' => $key],
                ['value' => $value],
            );
        }

        return ApiResponse::response('success', 'Configuracion de Mercado Pago guardada correctamente', [], 200);
    }
    public function saveLicenciaConfiguracion(Request $request)
    {
        // Filtrar solo los parámetros permitidos
        $input = $request->only([
            'licencia',
            'clave_producto',
            'hardware_id',
        ]);

        $validated = $request->validate([
            'licencia' => 'required|string',
            'clave_producto' => 'required|string',
            'hardware_id' => 'required|string'
        ]);

        // Actualizar los valores en la tabla de configuración
        foreach ($validated as $key => $value) {
            // Verifica si existe el registro con el `key`, de lo contrario, lo crea
            foreach ($validated as $key => $value) {
                $this->setEnvValue($key, $value);
            }
        }

        return ApiResponse::response('success', 'Configuracion de la licencia guardado correctamente', [], 200);
    }

    // Método para actualizar o agregar las variables en el archivo .env
    private function setEnvValue($key, $value)
    {
        $path = base_path('.env');

        if (file_exists($path)) {
            // Obtener el contenido actual del archivo .env
            $envContent = file_get_contents($path);

            // Reemplazar la variable existente por la nueva
            $envKeyValue = "{$key}={$value}";

            // Si la variable ya existe, reemplazarla
            if (strpos($envContent, "{$key}=") !== false) {
                $envContent = preg_replace(
                    "/{$key}=[^\n]*/",
                    $envKeyValue,
                    $envContent
                );
            } else {
                // Si la variable no existe, agregarla al final
                $envContent .= "\n{$envKeyValue}";
            }

            // Escribir los nuevos datos en el archivo .env
            file_put_contents($path, $envContent);
        }
    }

}
