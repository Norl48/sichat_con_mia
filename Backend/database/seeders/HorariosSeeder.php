<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HorariosSeeder extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('horarios')) {
            $this->command->warn('Tabla "horarios" no existe — se omite el seeder (esquema legacy).');
            return;
        }

        $dias = [
            0 => 'Domingo',
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
        ];

        foreach ($dias as $idDia => $nombre) {
            DB::table('horarios')->updateOrInsert(
                ['id_dia' => $idDia],
                [
                    'nombre_dia' => $nombre,
                    'horaEntrada' => '',
                    'horaSalida' => '',
                    'horaEntradaComida' => '',
                    'horaSalidaComida' => '',
                    'cerrado' => 'S',
                ]
            );
        }

        $this->command->info('Horarios sembrados (7 días, todos cerrados por default — configurar desde el admin).');
    }
}
