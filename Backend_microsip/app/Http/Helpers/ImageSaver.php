<?php

namespace App\Http\Helpers;

use Illuminate\Support\Facades\File;

final class ImageSaver
{
    /*
     * Guarda la imagen en el path especificado, en caso de no existir la carpeta la crea
     */
    public static function save_image(string $path = '', string $image_name = '', $image_data = '')
    {
        if (!is_dir($path)) {
            mkdir($path, recursive: true);
        }

        file_put_contents($path . '/' . $image_name, $image_data);
    }

    public static function delete_image(string $path = ''): bool
    {
        $path = env('PRODUCTION_PATH', public_path()) . $path;
        if (File::exists($path)) {
            File::delete($path);
            return true;
        }

        return false;
    }

    /*
     * Guarda la imagen en la carpeta indicada, devuelve el nombre del archivo
     */
    public static function create_image(string $imagen, string $folder): string|null
    {
        $image_data = base64_decode($imagen);
        $path = env('PRODUCTION_PATH', public_path()) . $folder;
        $image_name = hash('sha256', uniqid()) . '.png';

        ImageSaver::save_image($path, $image_name, $image_data);
        return $image_name;
    }
}
