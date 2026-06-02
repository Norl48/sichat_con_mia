<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Microsip\MicrosipDocumento;
use App\Services\Microsip\MicrosipDocumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MicrosipDocumentosController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = MicrosipDocumento::query()->latest('id');

        if ($tipo = $request->query('tipo')) {
            $query->where('tipo', $tipo);
        }
        if ($estatus = $request->query('estatus')) {
            $query->where('estatus', $estatus);
        }
        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('folio', 'like', "%{$q}%")
                    ->orWhere('cliente_id', 'like', "%{$q}%")
                    ->orWhere('error_mensaje', 'like', "%{$q}%");
            });
        }
        if ($desde = $request->query('desde')) {
            $query->whereDate('created_at', '>=', $desde);
        }
        if ($hasta = $request->query('hasta')) {
            $query->whereDate('created_at', '<=', $hasta);
        }

        $page = $query->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $doc = MicrosipDocumento::findOrFail($id);

        return response()->json(['data' => $doc]);
    }

    public function retry(int $id): JsonResponse
    {
        $doc = MicrosipDocumento::findOrFail($id);

        if ($doc->estatus === MicrosipDocumento::ESTATUS_ENVIADO) {
            return response()->json([
                'message' => 'El documento ya esta enviado.',
                'data' => $doc,
            ], 422);
        }

        $doc = app(MicrosipDocumentoService::class)->reenviar($doc);

        return response()->json([
            'message' => $doc->estatus === MicrosipDocumento::ESTATUS_ENVIADO
                ? 'Documento enviado correctamente.'
                : 'No se pudo enviar: ' . ($doc->error_mensaje ?? 'error desconocido'),
            'data' => $doc,
        ], $doc->estatus === MicrosipDocumento::ESTATUS_ENVIADO ? 200 : 502);
    }

    public function destroy(int $id): JsonResponse
    {
        $doc = MicrosipDocumento::findOrFail($id);
        $doc->delete();

        return response()->json(['message' => 'Documento descartado.']);
    }
}
