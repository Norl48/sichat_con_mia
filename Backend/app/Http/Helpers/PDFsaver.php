<?php

namespace App\Http\Helpers;
use Illuminate\Support\Facades\File;

final class PDFsaver
{
    /*
     * Guarda el pdf en el path especificado, en caso de no existir la carpeta la crea
     */
    public static function save_pdf(string $path = '', string $pdf_name = '', $pdf_data = '')
    {
        if (!is_dir($path)) {
            mkdir($path, recursive: true);
        }

        file_put_contents($path . '/' . $pdf_name, $pdf_data);
    }

    public static function delete_pdf(string $path = '') : bool
    {
        $path = env('PRODUCTION_PATH', public_path()) . $path;
        if (File::exists($path)) {
            File::delete($path);
            return true;
        }

        return false;
    }

    /*
     * Guarda el pdf en la carpeta indicada, devuelve el nombre del archivo
     */
    public static function create_pdf(string $pdf, string $folder) : string | null
    {
        if(!$pdf){
            return null;
        }
        $pdf_data = base64_decode($pdf);
        $path = env('PRODUCTION_PATH', public_path()) . $folder;
        $pdf_name = hash('sha256', uniqid()) . '.pdf';

        pdfSaver::save_pdf($path, $pdf_name, $pdf_data);
        return $pdf_name;
    }
}
