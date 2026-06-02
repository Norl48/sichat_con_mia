<?php
namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class ConversacionesExport implements FromView
{
    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function view(): View
    {
        return view('reportes.conversaciones_excel', [
            'consultor' => $this->data['consultor'],
            'contacto' => $this->data['contacto'],
            'conversaciones' => $this->data['conversaciones']
        ]);
    }
}
