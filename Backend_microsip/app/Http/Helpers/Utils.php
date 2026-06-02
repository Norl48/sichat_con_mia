<?php

namespace App\Http\Helpers;

use Exception;

class Utils
{
    /*
     * Función para sanitizar los datos a utf-8
     */
    public static function sanitize($dat)
    {
        try {
            if (is_string($dat)) {
                return mb_convert_encoding($dat, 'UTF-8', 'ISO-8859-1');
            } elseif (is_array($dat)) {
                $ret = [];
                foreach ($dat as $i => $d)
                    $ret[$i] = self::sanitize($d);
                return $ret;
            } elseif (is_object($dat)) {
                foreach ($dat as $i => $d)
                    $dat->$i = self::sanitize($d);
                return $dat;
            } else {
                return $dat;
            }
        } catch (Exception $ex) {
            return $ex;
        }
    }

    /*
    * Función para establecer una conexión de manera dinámica en firebird
     */
    public static function setDatabaseConfig($server, $username, $password, $db)
    {
        config([
            'database.connections.firebird' => [
                'driver' => 'firebird',
                'host' => $server,
                'database' => $db,
                'username' => $username,
                'password' => $password,
                'charset' => 'ISO8859_1',
                'role' => 'USUARIO_MICROSIP'
            ],
        ]);
    }

    /*
     * Función para formatear los errores de los parametros
     */
    public static function formatParameterErrors($errors)
    {
        $str = '';

        foreach ($errors as $e) {
            $str .= implode(' | ', $e) . ', ';
        }

        return $str;
    }
}
