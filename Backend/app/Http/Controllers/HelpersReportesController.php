<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\EncuestasExport;
use App\Models\RespuestaEncuesta;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ConversacionesExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class HelpersReportesController extends Controller
{

    public static function exportarConversacionesExcel($consultor, $contacto, $conversaciones)
    {
        $data = [
            'consultor' => $consultor,
            'contacto' => $contacto,
            'conversaciones' => $conversaciones
        ];

        return Excel::download(new ConversacionesExport($data), 'conversaciones.xlsx');
    }

    public static function exportarConversacionesPDF($consultor, $contacto, $conversaciones)
    {
        $data = [
            'consultor' => $consultor,
            'contacto' => $contacto,
            'conversaciones' => $conversaciones
        ];

        $pdf = Pdf::loadView('reportes.conversaciones_pdf', $data);
        $pdf->setOption([
            "defaultPaperSize" => "letter",
            'isHtml5ParserEnabled' => true,
            "defaultFont" => "tahoma"
        ]);
        return $pdf->download('conversaciones.pdf');
    }

    public static function exportToExcelCampaign(Campaign $campaign)
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $row = 1;

    $totalMessages = $campaign->messages->count();

    $radioResponsesCount = [];

    foreach ($campaign->messages as $message) {
        $respuesta = RespuestaEncuesta::where('id_campaing', $campaign->id)
            ->where('id_contacto', $message->contact->id)
            ->first();

        if ($respuesta) {
            $decodedResponse = json_decode(json_decode($respuesta->respuesta_encuesta), true);
            if (is_array($decodedResponse)) {
                foreach ($decodedResponse as $key => $value) {
                    if (strpos($key, 'RadioButtonsGroup') !== false) {
                        if (!isset($radioResponsesCount[$value])) {
                            $radioResponsesCount[$value] = 0;
                        }
                        $radioResponsesCount[$value]++;
                    }
                }
            }
        }
    }

    // Escribir el encabezado y la cantidad de mensajes
    $sheet->setCellValue('A'.$row, 'Total Messages');
    $sheet->setCellValue('B'.$row, $totalMessages);
    $row += 2; // Saltar una línea

    // Escribir los resultados de las respuestas de tipo botón de radio
    foreach ($radioResponsesCount as $response => $count) {
        $sheet->setCellValue('A'.$row, 'Respuesta');
        $sheet->setCellValue('B'.$row, $response);
        $sheet->setCellValue('C'.$row, 'Conteo');
        $sheet->setCellValue('D'.$row, $count);
        $row++;
    }

    $row += 2; // Saltar dos líneas

    // Encabezado de la tabla principal
    $sheet->setCellValue('A'.$row, 'Nombre');
    $sheet->setCellValue('B'.$row, 'Telefono'); // Número de teléfono
    $sheet->setCellValue('C'.$row, 'Estatus');
    $sheet->setCellValue('D'.$row, 'Enviado');
    $sheet->setCellValue('E'.$row, 'Respuesta');
    $row++;

    foreach ($campaign->messages as $message) {

        $status = static::getStatus($message->status);


        $respuesta = RespuestaEncuesta::where('id_campaing', $campaign->id)
            ->where('id_contacto', $message->contact->id)
            ->first();
        $respuestaTexto = $respuesta ? static::formatSurveyResponse($respuesta->respuesta_encuesta) : '';

        $sheet->getStyle('B'.$row)->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);

        $sheet->setCellValue('A'.$row, $message->contact->name);
        $sheet->setCellValue('B'.$row, "'" . $message->contact->phone."'");
        $sheet->setCellValue('C'.$row, $status);
        $sheet->setCellValue('D'.$row, $message->scchuduled_at ? $message->scchuduled_at : $message->created_at);
        $sheet->setCellValue('E'.$row, $respuestaTexto);




        $row++;
    }


    $filename = 'report_campaign_' . $campaign->name . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
    $filepath = storage_path('app/' . $filename);

    $writer = new Xlsx($spreadsheet);
    $writer->save($filepath);


    return response()->download($filepath)->deleteFileAfterSend(true);
}




    public static function exportToPdfCampaign(Campaign $campaign)
    {
        // Contar el total de mensajes
        $totalMessages = $campaign->messages->count();

        // Contar las respuestas de tipo botón de radio
        $radioResponsesCount = [];

        foreach ($campaign->messages as $message) {
            $respuesta = RespuestaEncuesta::where('id_campaing', $campaign->id)
                ->where('id_contacto', optional($message->contact)->id)
                ->first();

            Log::info($respuesta);

            if ($respuesta) {
                if (!$respuesta->respuesta_encuesta) {
                    Log::warning('La respuesta de la encuesta está vacía o es nula.', ['respuesta' => $respuesta]);
                }

                $decodedResponse = json_decode($respuesta->respuesta_encuesta);

                Log::info('Respuesta encontrada:', ['respuesta_encuesta' => $respuesta->respuesta_encuesta]);

                $decodedResponse = json_decode($respuesta->respuesta_encuesta);

                if (is_string($decodedResponse)) {
                    Log::info('Respuesta doblemente codificada, intentando segunda decodificación.');
                    $decodedResponse = json_decode($decodedResponse);
                }

                if ($decodedResponse === null) {
                    Log::error('Error al decodificar JSON después de dos intentos:', ['respuesta_encuesta' => $respuesta->respuesta_encuesta]);
                } else {
                    Log::info('JSON decodificado correctamente después de dos intentos:', ['decodedResponse' => $decodedResponse]);
                }


                if (is_object($decodedResponse)) {
                    Log::info('DecodedResponse es un objeto válido.');

                    foreach ($decodedResponse as $key => $value) {
                        Log::info('Iterando sobre clave:', ['key' => $key, 'value' => $value]);

                        if (strpos($key, 'RadioButtonsGroup') !== false) {
                            Log::info('Clave coincide con RadioButtonsGroup:', ['key' => $key]);

                            if (!isset($radioResponsesCount[$value])) {
                                $radioResponsesCount[$value] = 0;
                                Log::info('Inicializando contador para opción:', ['value' => $value]);
                            }

                            $radioResponsesCount[$value]++;
                            Log::info('Incrementando contador para opción:', [
                                'value' => $value,
                                'count' => $radioResponsesCount[$value]
                            ]);
                        }
                    }
                } else {
                    Log::warning('DecodedResponse no es un objeto:', ['decodedResponse' => $decodedResponse]);
                }
            } else {
                Log::warning('No se encontró ninguna respuesta.');
            }

        }

        // Datos para la vista del PDF
        $data = [
            'campaign' => $campaign,
            'totalMessages' => $totalMessages,
            'radioResponsesCount' => $radioResponsesCount,
            'messages' => $campaign->messages->map(function ($message) use ($campaign) {
                $respuesta = RespuestaEncuesta::where('id_campaing', $campaign->id)
                    ->where('id_contacto', optional($message->contact)->id)
                    ->first();
                $respuestaTexto = $respuesta ? static::formatSurveyResponse($respuesta->respuesta_encuesta) : '';

                return [
                    'name' => optional($message->contact)->name,
                    'phone' => optional($message->contact)->phone,
                    'status' => static::getStatus($message->status),
                    'sent_at' => $message->scheduled_at ? $message->scheduled_at : $message->created_at,
                    'respuesta' => $respuestaTexto,
                ];
            })
        ];
        Log::info('Datos enviados a la vista:', [
            'campaign' => $campaign,
            'totalMessages' => $totalMessages,
            'radioResponsesCount' => $radioResponsesCount,
            'messages' => $data['messages'],
        ]);


        // Generar el PDF
        $pdf = Pdf::loadView('reportes.campaign_pdf', $data);
        $pdf->setOption([
            "defaultPaperSize" => "letter",
            'isHtml5ParserEnabled' => true,
            "defaultFont" => "DejaVu Sans"
        ]);
        return $pdf->download('campaign.pdf');
    }



    public static function getStatus($status)
    {
        switch ($status) {
            case 0:
                return "PENDING_SENT";
            case 1:
                return "SENT_ERROR";
            case 2:
                return "SENT";
            case 3:
                return "DELIVERED";
            case 4:
                return "READ";
            case 5:
                return "FAILED";
            default:
                return "UNKNOWN";
        }
    }
    public static function formatSurveyResponse($jsonResponse)
    {
        // Decodificar la respuesta JSON a un array asociativo
        $data = json_decode($jsonResponse);
        $data = json_decode($data);

        $formattedResponse = [];

        // Mapeo de claves a nombres más descriptivos
        $keyMapping = [
            "RadioButtonsGroup" => "Calificación",
            "TextArea" => "Comentario"
        ];

        // Iterar sobre cada elemento del array
        if (gettype($data) == 'object') {
            foreach ($data as $key => $value) {
                if ($key === "flow_token") {
                    continue; // Omitir el flow_token
                }

                foreach ($keyMapping as $partialKey => $descriptiveName) {
                    if (strpos($key, $partialKey) !== false) {
                        // Procesar el valor para hacerlo más legible
                        $formattedValue = static::processSurveyValue($partialKey, $value);
                        $formattedResponse[$descriptiveName] = $formattedValue;
                        break;
                    }
                }
            }
        }

        $responseString = "";
        foreach ($formattedResponse as $key => $value) {
            $responseString .= "$key: $value\n";
        }

        return $responseString;
    }

    private static function processSurveyValue($key, $value)
    {
        if ($key === "RadioButtonsGroup") {
            // Ejemplo de procesamiento para RadioButtonsGroup
            $parts = explode('_', $value);
            if (count($parts) > 1) {
                // Tomar la parte que tiene la calificación y la descripción
                return end($parts);
            }
        }
        // Otros posibles procesamientos para otros tipos de entrada
        return $value;
    }

    public static function exportarEncuestasExcel($consultor, $encuestas, $fechaInicio, $fechaFin)
    {
        $data = [
            'consultor' => $consultor,
            'encuestas' => $encuestas,
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin
        ];

        return Excel::download(new EncuestasExport($data), 'encuestas.xlsx');
    }

    public static function exportarEncuestasPDF($consultor, $encuestas, $fechaInicio, $fechaFin)
    {
        $data = [
            'consultor' => $consultor,
            'encuestas' => $encuestas,
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
        ];

        $pdf = Pdf::loadView('reportes.encuestas_pdf', $data);
        $pdf->setOption([
            "defaultPaperSize" => "letter",
            'isHtml5ParserEnabled' => true,
            "defaultFont" => "tahoma"
        ]);
        return $pdf->download('encuestas.pdf');
    }
}
