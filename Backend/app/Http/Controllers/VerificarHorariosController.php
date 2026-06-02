<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VerificarHorariosController extends Controller
{
    public static function checkSchedule($mensajeSeAsigno)
    {
        $fechaActual = Carbon::now();
        $diaActual = $fechaActual->dayOfWeek; // 0 = Domingo, 6 = Sábado

        $horario = DB::table('horarios')->where('id_dia', $diaActual)->first();

        if (!$horario || $horario->cerrado === 'S') {
            return self::mensajeFueraDeHorario($horario?->nombre_dia ?? 'hoy');
        }

        // Modo 24/7: horaEntrada 00:00 y horaSalida 23:59 → siempre disponible.
        if ($horario->horaEntrada === '00:00' && $horario->horaSalida === '23:59') {
            return '';
        }

        // Convertir las horas del día actual a Carbon
        $horaEntrada = Carbon::createFromFormat('Y-m-d H:i', $fechaActual->toDateString() . " {$horario->horaEntrada}");
        $horaEntradaComida = Carbon::createFromFormat('Y-m-d H:i', $fechaActual->toDateString() . " {$horario->horaEntradaComida}");
        $horaSalidaComida = Carbon::createFromFormat('Y-m-d H:i', $fechaActual->toDateString() . " {$horario->horaSalidaComida}");
        $horaSalida = Carbon::createFromFormat('Y-m-d H:i', $fechaActual->toDateString() . " {$horario->horaSalida}");
        $horaActual = Carbon::now();

        // Formatos amigables
        $horaEntradaFormatted = $horaEntrada->format('g:i A');
        $horaEntradaComidaFormatted = $horaEntradaComida->format('g:i A');
        $horaSalidaComidaFormatted = $horaSalidaComida->format('g:i A');
        $horaSalidaFormatted = $horaSalida->format('g:i A');
        $nombreDia = $horario->nombre_dia;

        // Dentro del horario del día
        if ($horaActual->between($horaEntrada, $horaSalida)) {
            if ($horaActual->between($horaEntradaComida, $horaSalidaComida)) {
                return $mensajeSeAsigno
                    ? "🍽️ *¡Hola!* 👋\n\nSe asignó tu soporte, pero actualmente estamos en nuestro *horario de comida*.\n\n🕒 *Te atenderemos después de las $horaSalidaComidaFormatted.*\n\n¡Gracias por tu comprensión! 😊"
                    : "🍽️ *¡Hola!* 👋\n\nEstamos en nuestro *horario de comida* y no podemos atenderte en este momento.\n\n🕒 *Por favor, espera hasta después de las $horaSalidaComidaFormatted.*\n\n¡Gracias por tu comprensión! 😊";
            }

            // Horario válido fuera de comida
            return '';
        }

        // Está fuera del horario laboral
        return self::mensajeFueraDeHorario($nombreDia, $horaEntradaFormatted, $horaEntradaComidaFormatted, $horaSalidaComidaFormatted, $horaSalidaFormatted, $mensajeSeAsigno);
    }

    private static function mensajeFueraDeHorario($nombreDia = 'hoy', $e = null, $ec = null, $sc = null, $s = null, $soporteAsignado = false)
    {
        $horarios = DB::table('horarios')->orderBy('id_dia')->get();

        $lv = $horarios->whereBetween('id_dia', [1, 5])->first(); // Lunes a Viernes
        $sabado = $horarios->where('id_dia', 6)->first();

        // Lunes a Viernes
        $lvEntrada = Carbon::createFromFormat('H:i', $lv->horaEntrada)->format('g:i A');
        $lvEntradaComida = Carbon::createFromFormat('H:i', $lv->horaEntradaComida)->format('g:i A');
        $lvSalidaComida = Carbon::createFromFormat('H:i', $lv->horaSalidaComida)->format('g:i A');
        $lvSalida = Carbon::createFromFormat('H:i', $lv->horaSalida)->format('g:i A');

        // Sábado
        $mensajeSabado = "❌ *Sabado:* Cerrado";
        if ($sabado && $sabado->cerrado !== 'S') {
            $sEntrada = Carbon::createFromFormat('H:i', $sabado->horaEntrada)->format('g:i A');
            $sEntradaComida = Carbon::createFromFormat('H:i', $sabado->horaEntradaComida)->format('g:i A');
            $sSalidaComida = Carbon::createFromFormat('H:i', $sabado->horaSalidaComida)->format('g:i A');
            $sSalida = Carbon::createFromFormat('H:i', $sabado->horaSalida)->format('g:i A');

            $mensajeSabado = "✅ *Sabado:*\n   🕗 $sEntrada a $sEntradaComida\n   🍽️ $sSalidaComida a $sSalida";
        }

        $mensaje = "🕒 *¡Hola!* 👋\n\n";

        if ($soporteAsignado) {
            $mensaje .= "Se asignó tu soporte, pero estamos fuera de nuestro horario de atención para *$nombreDia*.\n\n";
        } else {
            $mensaje .= "Actualmente estamos fuera de nuestro horario de atención para *$nombreDia*.\n\n";
        }

        if ($e && $ec && $sc && $s) {
            $mensaje .= "⏰ *Hoy atendemos de $e a $ec* y *de $sc a $s.*\n\n";
        }

        $domingo = $horarios->where('id_dia', 0)->first();
        $mensajeDomingo = "❌ *Domingo:* Cerrado";
        if ($domingo && $domingo->cerrado !== 'S' && $domingo->horaEntrada !== '') {
            $dEntrada       = Carbon::createFromFormat('H:i', $domingo->horaEntrada)->format('g:i A');
            $dEntradaComida = Carbon::createFromFormat('H:i', $domingo->horaEntradaComida)->format('g:i A');
            $dSalidaComida  = Carbon::createFromFormat('H:i', $domingo->horaSalidaComida)->format('g:i A');
            $dSalida        = Carbon::createFromFormat('H:i', $domingo->horaSalida)->format('g:i A');
            $mensajeDomingo = "✅ *Domingo:*\n   🕗 $dEntrada a $dEntradaComida\n   🍽️ $dSalidaComida a $dSalida";
        }

        $mensaje .= "*📅 Horarios de atención generales:*\n\n";
        $mensaje .= "✅ *Lunes a Viernes:*\n   🕗 $lvEntrada a $lvEntradaComida\n   🍽️ $lvSalidaComida a $lvSalida\n\n";
        $mensaje .= "$mensajeSabado\n\n";
        $mensaje .= "$mensajeDomingo\n\n";
        $mensaje .= "📞 *¡Gracias por tu comprensión!* 😊";

        return $mensaje;
    }

    public static function enviarDisponibilidad($id_contact, $user_id)
    {
        $flag = ($user_id > 0 || $user_id !== null);
        $mensaje = static::checkSchedule($flag);

        if (!empty($mensaje)) {
            HelpersChatController::enviarMensajeRandom($id_contact, $mensaje);
            return true;
        }

        return false;
    }
}
