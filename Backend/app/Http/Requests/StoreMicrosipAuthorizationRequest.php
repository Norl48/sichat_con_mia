<?php
declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMicrosipAuthorizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'usuario_windows'   => ['required', 'string', 'max:255'],
            // equipment_id (nuevo) o equipo (hostname, legacy) — uno de los dos es obligatorio.
            'equipment_id'      => ['nullable', 'integer', 'exists:microsip_equipment,id'],
            'equipo'            => ['required_without:equipment_id', 'nullable', 'string', 'max:100'],
            'comentario'        => ['nullable', 'string', 'max:1000'],
            'screenshot_base64' => ['nullable', 'string', $this->screenshotSizeRule()],
            'fecha_local'       => ['nullable', 'date', $this->fechaLocalRangeRule()],
            'origen'            => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario_windows.required'         => 'El campo usuario_windows es obligatorio.',
            'equipo.required_without'           => 'Debe enviar equipment_id o equipo.',
            'equipment_id.exists'               => 'El equipment_id no existe en el sistema.',
        ];
    }

    /**
     * Regla de cierre que valida el tamano del screenshot antes de decodificarlo.
     * Estima el tamano binario a partir de la longitud del string base64 (~75%),
     * evitando cargar la imagen completa en memoria para la validacion.
     */
    /**
     * Rechaza fechas absurdas enviadas por la app C#.
     * Acepta hasta 1 hora hacia atrás y 5 minutos hacia adelante
     * respecto al momento en que SiChat procesa la solicitud.
     */
    private function fechaLocalRangeRule(): \Closure
    {
        return function (string $_attribute, mixed $value, \Closure $fail): void {
            try {
                $fecha = new \DateTime((string) $value);
            } catch (\Throwable) {
                // La regla 'date' que viene antes ya rechazó el valor; no re-fallar.
                return;
            }

            $minimo = now()->subHour();
            $maximo = now()->addMinutes(5);

            if ($fecha < $minimo) {
                $fail('El campo fecha_local no puede ser anterior a 1 hora desde ahora.');
                return;
            }

            if ($fecha > $maximo) {
                $fail('El campo fecha_local no puede ser más de 5 minutos en el futuro.');
            }
        };
    }

    private function screenshotSizeRule(): \Closure
    {
        return function (string $_attribute, mixed $value, \Closure $fail): void {
            $maxMb    = (int) config('microsip.autorizaciones_max_screenshot_mb', 5);
            $maxBytes = $maxMb * 1024 * 1024;

            // Quitar encabezado data:image/...;base64, si viene incluido
            $raw = str_contains($value, ',') ? explode(',', $value, 2)[1] : $value;

            // Base64: cada 4 caracteres representan 3 bytes (ratio 0.75)
            $estimatedBytes = (int) (strlen($raw) * 0.75);

            if ($estimatedBytes > $maxBytes) {
                $fail("El screenshot supera el tamaño máximo permitido de {$maxMb} MB.");
            }
        };
    }
}
