<?php

namespace App\Http\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\PasaporteVencimientoMailable;

class PasaporteVencimiento
{
    /*
     * Método utilizado para el envío de correos recurrente cuando el pasaporte está cerca de su fecha de vencimiento
     * o ya está vencido, es necesario configurar el servidor smtp desde los .env o manualmente.
     * La consulta realiza todo el cálculo necesario para obtener los empleados cuya fecha de vencimiento del pasaporte
     * está cerca o ya está vencido.
     * El punto de ejecución de esta función se encuentra en el console.php
     */
    public static function call()
    {
        $empleados = DB::select("select a.EMPLEADO_ID, a.USUARIO_ID, a.NOMBRE, a.EMAIL, b.FECHA_CADUCIDAD_PASAPORTE, c.status,
        TIMESTAMPDIFF(MONTH, now(), b.FECHA_CADUCIDAD_PASAPORTE) AS meses_dif, d.fecha_envio
        from
        empleados a
        join empleados_datos_adicionales b on(a.EMPLEADO_ID = b.EMPLEADO_ID)
        join users c on (c.id = a.USUARIO_ID)
        left join envio_correos_pasaportes d on(d.usuario_id = a.USUARIO_ID)
        where c.status = 1 and TIMESTAMPDIFF(MONTH, now(), b.FECHA_CADUCIDAD_PASAPORTE) <= 7
        and (d.fecha_envio is null or month(d.fecha_envio) != month(now()))");

        foreach ($empleados as $empleado) {
            $usuario_id = $empleado->USUARIO_ID;
            $nombre = $empleado->NOMBRE;
            $email = $empleado->EMAIL;
            $meses_dif = $empleado->meses_dif;
            $legend = '';

            if ($meses_dif > 0) {
                $legend = 'la fecha de expiración de su pasaporte será en ' . $meses_dif . (($meses_dif === 1) ? ' mes' : ' meses');
            } else if ($meses_dif === 0) {
                $legend = 'su pasaporte caduca este mes';
            } else {
                $legend = 'su pasaporte ha caducado hace ' . abs($meses_dif) . ((abs($meses_dif) === 1) ? ' mes' : ' meses');
            }

            Mail::to($email)->send(new PasaporteVencimientoMailable($nombre, $legend));

            $current_date = DB::selectOne("SELECT NOW() as now")->now;
            $date_exists = DB::selectOne("SELECT * FROM envio_correos_pasaportes WHERE usuario_id = ?", [$usuario_id]);

            if ($date_exists) {
                DB::update("UPDATE envio_correos_pasaportes SET fecha_envio = ? WHERE usuario_id = ?", [$current_date, $usuario_id]);
            } else {
                DB::insert("INSERT INTO envio_correos_pasaportes VALUES(?, ?)", [$usuario_id, $current_date]);
            }
        }
    }
}
