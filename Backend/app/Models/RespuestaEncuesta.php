<?php

namespace App\Models;

use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Model;

class RespuestaEncuesta extends Model
{
    // Especifica la tabla asociada a este modelo
    protected $table = 'respuestas_encuestas';

    protected $fillable = [
        'id_contacto',
        'id_usuario',
        'id_campaing',
        'survey_template_id',
        'bot_phone_id',
        'flow_token',
        'status',
        'fb_message_id_encuesta',
        'respuesta_encuesta',
        'answered_at',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'answered_at' => 'datetime',
    ];

    public const STATUS_PENDING   = 'pending';
    public const STATUS_COMPLETED = 'completed';

    // Laravel manejará automáticamente las columnas created_at y updated_at
    public $timestamps = true;

    /**
     * Relación con el contacto
     * Un `RespuestaEncuesta` pertenece a un `Contact`
     */
    public function contacto()
    {
        return $this->belongsTo(Contact::class, 'id_contacto');
    }

    /**
     * Relación con el usuario
     * Un `RespuestaEncuesta` pertenece a un `User`
     */
    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    /**
     * Relación con la campaña
     * Un `RespuestaEncuesta` puede estar relacionada con una campaña (campaing)
     */
    public function campaña()
    {
        return $this->belongsTo(Campaign::class, 'id_campaing');
    }

    public function surveyTemplate()
    {
        return $this->belongsTo(SurveyTemplate::class, 'survey_template_id');
    }

    public function botPhone()
    {
        return $this->belongsTo(\App\Models\BotPhoneNumber::class, 'bot_phone_id');
    }

    /**
     * Devuelve el ID del mensaje de la encuesta de Facebook
     */
    public function getFbMessageId()
    {
        return $this->fb_message_id_encuesta;
    }

    /**
     * Devuelve la respuesta de la encuesta
     */
    public function getRespuestaEncuesta()
    {
        return $this->respuesta_encuesta;
    }

    public static function guardarRespuestaEncuesta($id_contacto, $json_response)
    {
        try {
            $responseJson = $json_response['interactive']['nfm_reply']['response_json'] ?? null;
            if ($responseJson === null) {
                Log::info('respuesta_encuesta.sin_response_json', ['contacto' => $id_contacto]);
                return null;
            }

            // Meta lo manda como string JSON anidado en algunos casos.
            $decoded   = is_array($responseJson) ? $responseJson : (json_decode((string) $responseJson, true) ?? []);
            $flowToken = $decoded['flow_token'] ?? null;

            // Estrategia 1: resolver por flow_token unico generado al enviar (1:1 envio<->respuesta).
            if (is_string($flowToken) && $flowToken !== '' && $flowToken !== 'FLOW_TOKEN') {
                $pending = self::where('flow_token', $flowToken)->first();
                if ($pending) {
                    $pending->respuesta_encuesta = json_encode($responseJson);
                    $pending->status             = self::STATUS_COMPLETED;
                    $pending->answered_at        = now();
                    $pending->save();
                    return $pending;
                }
                Log::warning('respuesta_encuesta.flow_token_sin_match', ['flow_token' => $flowToken]);
            }

            // Estrategia 2 (fallback legacy): resolver por context.id del mensaje original.
            // Cubre encuestas viejas mandadas con el literal 'FLOW_TOKEN'.
            $contextId = $json_response['context']['id'] ?? null;
            if ($contextId) {
                $messageContext = Message::where('fb_message_id', $contextId)->first();
                if ($messageContext) {
                    if ($messageContext->is_campign_messages) {
                        $row = self::firstOrNew(
                            ['fb_message_id_encuesta' => $messageContext->fb_message_id],
                            [
                                'id_contacto'        => $id_contacto,
                                'id_campaing'        => $messageContext->campaign_id,
                                'survey_template_id' => 1,
                                'status'             => self::STATUS_PENDING,
                            ]
                        );
                        $row->respuesta_encuesta = json_encode($responseJson);
                        $row->status             = self::STATUS_COMPLETED;
                        $row->answered_at        = now();
                        $row->save();
                        return $row;
                    }

                    $row = self::where('fb_message_id_encuesta', $messageContext->fb_message_id)->first();
                    if ($row) {
                        $row->respuesta_encuesta = json_encode($responseJson);
                        $row->status             = self::STATUS_COMPLETED;
                        $row->answered_at        = now();
                        $row->save();
                        return $row;
                    }
                }
            }

            // Respuesta huerfana: persiste para no perder el dato.
            Log::warning('respuesta_encuesta.huerfana', [
                'contacto'   => $id_contacto,
                'flow_token' => $flowToken,
                'context_id' => $contextId,
            ]);
            return self::create([
                'id_contacto'        => $id_contacto,
                'survey_template_id' => null,
                'flow_token'         => null,
                'status'             => self::STATUS_COMPLETED,
                'respuesta_encuesta' => json_encode($responseJson),
                'answered_at'        => now(),
            ]);
        } catch (\Exception $e) {
            \Log::error('================Guardar Encuesta Error====================');
            \Log::error($e);
            \Log::error('================Fin Guardar Encuesta Error====================');
            return null;
        }
    }
}
