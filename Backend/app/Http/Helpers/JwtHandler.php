<?php

namespace App\Http\Helpers;

use stdClass;
use Exception;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\BeforeValidException;


class JwtHandler
{
    public static function createToken(array $payload): string
    {
        // Obtenemos la variable para firmar los tokens
        // $jwt_secret = env('JWT_KEY', '8xd9yBPQYcutWAb');
        $jwt_secret = env('JWT_KEY', '8xd9yBPQdsfa1dsf54645437fdfs1fgq34rfewfYcutWAb');

        //se crea el token
        $jwt = JWT::encode($payload, $jwt_secret, 'HS256');

        return $jwt;
    }
    public static function decodeToken(string $jwt): stdClass
    {
        $jwt_secret = env('JWT_KEY', '8xd9yBPQdsfa1dsf54645437fdfs1fgq34rfewfYcutWAb');
        $header = new stdClass();
        try {
            $token = JWT::decode($jwt, new Key($jwt_secret, 'HS256'), $header);
        } catch (ExpiredException $expiredException) {
            // Cuando el token se intenta decodificar y este ya ha expirado
            $invalid = new stdClass();
            $invalid->expired = true;
            return $invalid;
        } catch (BeforeValidException $exception) {
            // Cuando se intenta usar el token antes de ser valido

            $invalid = new stdClass();
            $invalid->invalid = true;
            return $invalid;
        } catch (Exception $exception) {
            $invalid = new stdClass();
            $invalid->invalid = true;
            return $invalid;
        }

        return $token;
    }
    public static function createTokenUser(User $user): string
    {
        // Informacion por guardar en el jwt
        $payload = [
            'id' => $user->id,
            'rol_id' => $user->rol_id,
            'init' => time(), // tiempo donde se registro el token
            // 12 hr para que expire el token
            'exp' => time() + (60 * 60 * 12)
        ];

        $jwt = JwtHandler::createToken($payload);

        // Actualizamos la columna del token del usuario
        User::query()->where('id', $user->id)->update(['remember_token' => $jwt, 'ultimo_inicio' => now()]);

        return $jwt;
    }
}
