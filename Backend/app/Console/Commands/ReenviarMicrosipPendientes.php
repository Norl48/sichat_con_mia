<?php

namespace App\Console\Commands;

use App\Models\Microsip\MicrosipDocumento;
use App\Services\Microsip\MicrosipDocumentoService;
use Illuminate\Console\Command;

class ReenviarMicrosipPendientes extends Command
{
    protected $signature = 'microsip:reenviar-pendientes';

    protected $description = 'Reintenta enviar a Microsip los documentos pendientes o con error (no excede el limite de intentos)';

    public function handle(MicrosipDocumentoService $service): int
    {
        $max = (int) config('microsip.retry.max_intentos', 8);
        $batch = (int) config('microsip.retry.batch', 25);

        $docs = MicrosipDocumento::reintentables()
            ->where('intentos', '<', $max)
            ->orderBy('id')
            ->limit($batch)
            ->get();

        if ($docs->isEmpty()) {
            $this->info('No hay documentos pendientes por reintentar.');

            return self::SUCCESS;
        }

        $ok = 0;
        $fail = 0;
        foreach ($docs as $doc) {
            $doc = $service->reenviar($doc);
            if ($doc->estatus === MicrosipDocumento::ESTATUS_ENVIADO) {
                $ok++;
                $this->line("#{$doc->id} ({$doc->tipo}) -> enviado, folio {$doc->folio}");
            } else {
                $fail++;
                $this->line("#{$doc->id} ({$doc->tipo}) -> sigue {$doc->estatus}: " . ($doc->error_mensaje ?? ''));
            }
        }

        $this->info("Reintento terminado. Enviados: {$ok}, siguen pendientes: {$fail}.");

        return self::SUCCESS;
    }
}
