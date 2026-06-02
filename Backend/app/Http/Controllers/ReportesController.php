<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Helpers\ApiResponse;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\RespuestaEncuesta;
use App\Models\SurveyTemplate;
use App\Models\User;
use App\Models\RegistroConversacion;
use Illuminate\Http\Request;
use App\Http\Controllers\HelpersReportesController;
use Illuminate\Support\Facades\Validator;
use stdClass;


class ReportesController extends Controller
{
    public function exportarConversaciones(Request $request, $formato)
    {
        $validator = Validator::make($request->all(), [
            'usuario_id' => 'required|int|exists:users,id',
            'contacto_id' => 'required|int|exists:contacts,id',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
        ]);
        if ($validator->fails()) {
            return ApiResponse::response('Error', $validator->errors()->first(), $validator->errors(), 400);
        }
        $consultor = User::find($request->usuario_id);
        $contacto = Contact::find($request->contacto_id);
        $fecha_inicio = date('Y-m-d 00:00:00', strtotime($request->fecha_inicio));
        $fecha_fin = date('Y-m-d 23:59:59', strtotime($request->fecha_fin));

        // Obtener todas las conversaciones del consultor con el contacto en el rango de fechas
        $conversaciones = RegistroConversacion::where('id_user', $request->usuario_id)
            ->where('id_contacto', $request->contacto_id)
            ->where(function ($query) use ($fecha_inicio, $fecha_fin) {
                $query->whereBetween('create_at', [$fecha_inicio, $fecha_fin])
                    ->orWhereBetween('finish_at', [$fecha_inicio, $fecha_fin])
                    ->orWhere(function ($query) use ($fecha_inicio, $fecha_fin) {
                        $query->where('create_at', '<=', $fecha_inicio)
                            ->where('finish_at', '>=', $fecha_fin);
                    });
            })
            ->get();

        // Filtrar mensajes dentro del rango de fechas especificado para cada conversación
        foreach ($conversaciones as $conversacion) {
            $conversacion->messages = $conversacion->messages()
                ->whereBetween('created_at', [$conversacion->create_at, $conversacion->finish_at])
                ->get();
        }

        if ($formato === 'excel') {
            return HelpersReportesController::exportarConversacionesExcel($consultor, $contacto, $conversaciones);
        } elseif ($formato === 'pdf') {
            return HelpersReportesController::exportarConversacionesPDF($consultor, $contacto, $conversaciones);
        }
    }

    public function NO_JALA_exportarEncuestas(Request $request, $formato)
    {
        $consultor = $request->usuario_id ? User::find($request->usuario_id) : null;
        $fechaInicio = $request->fecha_inicio;
        $fechaFin = $request->fecha_fin;

        // Obtener encuestas según el consultor o rango de fechas
        if (!$consultor) {
            $encuestas = RespuestaEncuesta::whereDate('created_at', '>=', $fechaInicio)
                ->whereDate('created_at', '<=', $fechaFin)
                ->whereNull('id_campaing')
                ->whereNotNull('respuesta_encuesta')
                ->get();
        } else {
            $encuestas = RespuestaEncuesta::whereDate('created_at', '>=', $fechaInicio)
                ->whereDate('created_at', '<=', $fechaFin)
                ->where('id_usuario', $request->usuario_id)
                ->whereNotNull('respuesta_encuesta')
                ->get();
        }

        $questionResponsesCount = [];

        // Mapeo de las preguntas para asociarlas con las respuestas
        $questions = [
            'screen_0_RadioButtonsGroup_0' => 'Resolviste tu problema',
            'screen_1_question2RadioButtons_0' => 'El tiempo de respuesta fue adecuado',
            'screen_2_RadioButtonsGroup_0' => 'Califica la atención brindada por el consultor que te atendió'
        ];

        // Procesamiento de las encuestas
        foreach ($encuestas as $encuesta) {
            // Decodificar el JSON de la respuesta
            $decodedResponse = json_decode(json_decode($encuesta->respuesta_encuesta), true);

            // Validar que se haya decodificado correctamente
            if (is_array($decodedResponse)) {
                foreach ($decodedResponse as $key => $value) {
                    // Verificar si la clave contiene 'RadioButtons' (u otra clave que corresponda a una pregunta)
                    if (strpos($key, 'RadioButtons') !== false) {
                        // Verificar si la clave está en el mapeo de preguntas
                        if (isset($questions[$key])) {
                            $question = $questions[$key];

                            // Inicializar el contador de respuestas si no existe
                            if (!isset($questionResponsesCount[$question][$value])) {
                                $questionResponsesCount[$question][$value] = 0;
                            }

                            // Incrementar el contador de respuestas
                            $questionResponsesCount[$question][$value]++;
                        }
                    }
                }
            }
        }

        // Exportar los resultados según el formato solicitado
        if ($formato === 'excel') {
            return HelpersReportesController::exportarEncuestasExcel($consultor, $encuestas, $fechaInicio, $fechaFin, $questionResponsesCount);
        } elseif ($formato === 'pdf') {
            return HelpersReportesController::exportarEncuestasPDF($consultor, $encuestas, $fechaInicio, $fechaFin, $questionResponsesCount);
        }
    }

    /*
    * Nueva función para el reporte en pdf pq el wey de chuy no hizo bien su trabajo alv, y luego lo tengo que arreglar yo
    * y tengo que estresarme días antes de mis vacaciones porque un vato no le echó los que habían que echar.
    * HUEVOS
    * y hecha sin chatgpt.
    */
    public function exportarEncuestas(Request $request, $formato)
    {
        $consultor   = $request->usuario_id ? User::find($request->usuario_id) : null;
        $fechaInicio = $request->fecha_inicio;
        $fechaFin    = $request->fecha_fin;

        $query = RespuestaEncuesta::with(['surveyTemplate', 'contacto'])
            ->whereDate('created_at', '>=', $fechaInicio)
            ->whereDate('created_at', '<=', $fechaFin)
            ->whereNotNull('respuesta_encuesta');

        if (!$consultor) {
            $query->whereNull('id_campaing');
        } else {
            $query->where('id_usuario', $request->usuario_id);
        }

        $encuestas = $query->get();

        // Por cada encuesta, mapeamos su response_json contra el questions_schema
        // de SU survey_template. Reemplaza el array $preguntas hardcodeado.
        $respuestas = [];
        foreach ($encuestas as $encuesta) {
            $respuesta = json_decode(json_decode($encuesta->respuesta_encuesta), true);
            if (!is_array($respuesta)) {
                continue;
            }

            $schema = $encuesta->surveyTemplate?->questions_schema
                ?? SurveyTemplate::find(1)?->questions_schema
                ?? [];

            $schemaByKey = [];
            foreach ($schema as $q) {
                $schemaByKey[$q['key'] ?? ''] = $q;
            }

            $encuesta_data = new stdClass;
            $encuesta_data->nombre    = $encuesta->contacto->name ?? '(sin nombre)';
            $encuesta_data->fecha     = $encuesta->created_at;
            $encuesta_data->respuestas = [];

            foreach ($respuesta as $clave => $valor) {
                if ($clave === 'flow_token') {
                    continue;
                }
                if (!isset($schemaByKey[$clave])) {
                    continue;
                }
                $pregunta = $schemaByKey[$clave];
                $type     = $pregunta['type'] ?? 'text';

                $value          = new stdClass;
                $value->pregunta = $pregunta['text'] ?? $clave;

                if (in_array($type, ['radio', 'rating', 'text', 'number'], true)) {
                    $value->respuesta = self::limpiarValor(is_array($valor) ? ($valor[0] ?? '') : $valor);
                } elseif ($type === 'check') {
                    $value->respuesta = self::limpiarValor(is_array($valor) ? ($valor[0] ?? '') : $valor);
                } else {
                    continue;
                }

                $encuesta_data->respuestas[] = $value;
            }

            $respuestas[] = $encuesta_data;
        }

        if ($formato === 'excel') {
            return HelpersReportesController::exportarEncuestasExcel($consultor, $encuestas, $fechaInicio, $fechaFin);
        } elseif ($formato === 'pdf') {
            return HelpersReportesController::exportarEncuestasPDF($consultor, $respuestas, $fechaInicio, $fechaFin);
        }
    }

    private static function limpiarValor($valor)
    {
        return \App\Services\Surveys\SurveyValueCleaner::clean($valor);
    }

    public function reportCampaing(Campaign $campaign, $format)
    {
        try {
            if ($format == 'pdf') {
                return HelpersReportesController::exportToPdfCampaign($campaign);
            } else {
                return HelpersReportesController::exportToExcelCampaign($campaign);
            }
        } catch (\Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            \Log::debug(json_encode($e->getTrace()));
            return ApiResponse::response('Error', $e->getMessage(), $e, 500);
        }
    }
}
