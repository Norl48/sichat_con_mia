<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Panel para ver articulos de Microsip y asignarles imagen.
 *
 * La imagen se guarda como public/imagenesArticulos/{clave}.png, la misma
 * convencion que ya usa el chat y el envio por WhatsApp; por eso no hace
 * falta tabla: que el archivo exista ES la asignacion.
 */
class MicrosipArticulosController extends Controller
{
    private const DIR = 'imagenesArticulos';
    private const META = 'imagenesArticulos/_meta.json';

    public function buscar(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('search', ''));
        // Termino vacio o '%' solo → buscar sin filtro de nombre (catalogo completo).
        if ($term === '%') {
            $term = '';
        }

        $defaults = $this->catalogoDefaults();
        $body = array_merge([
            'search' => $term,
            'campoBusqueda' => $request->input('campoBusqueda', 'NOMBRE'),
            'page' => 1,
            'pageSize' => 30,
            'fecha' => now()->toDateString(),
            // soloConPrecio=true exige clienteId. Sin cliente default -> catalogo
            // sin precio (no 400); con cliente -> trae precio.
            'soloConPrecio' => isset($defaults['clienteId']),
        ], $defaults);

        try {
            $data = app(MicrosipConnectorClient::class)->buscarArticulos($body);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudieron obtener articulos: ' . $e->getMessage()], 502);
        }

        $items = array_map(function ($a) {
            $clave = (string) ($a['clave'] ?? '');
            $archivo = $this->nombreArchivo($clave);
            $existe = $archivo !== '' && file_exists(public_path(self::DIR . '/' . $archivo));

            return [
                'articuloId' => $a['articuloId'] ?? null,
                'clave' => $clave,
                'nombre' => $a['nombre'] ?? '',
                'unidad' => $a['unidad'] ?? '',
                'precio' => $a['precioConImpuestos'] ?? $a['precio'] ?? 0,
                'tiene_imagen' => $existe,
                'imagen_url' => $existe ? $this->urlImagen($archivo) : null,
            ];
        }, $data['items'] ?? []);

        return response()->json(['data' => $items]);
    }

    public function subirImagen(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'clave' => 'required|string|max:60',
            'imagen' => 'required|string', // data URL o base64 de PNG/JPG
            'nombre' => 'nullable|string',
            'precio' => 'nullable|numeric',
        ]);

        $archivo = $this->nombreArchivo($validated['clave']);
        if ($archivo === '') {
            return response()->json(['message' => 'Clave de articulo invalida.'], 422);
        }

        $base64 = $validated['imagen'];
        if (str_contains($base64, ',')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }
        $binario = base64_decode($base64, true);
        if ($binario === false) {
            return response()->json(['message' => 'Imagen invalida.'], 422);
        }

        if (!$this->guardarComoPng($binario, $archivo)) {
            return response()->json(['message' => 'No se pudo procesar la imagen (formato no soportado).'], 422);
        }

        $this->guardarMeta($archivo, $validated['nombre'] ?? null, $validated['precio'] ?? null);

        return response()->json([
            'message' => 'Imagen asignada al articulo.',
            'imagen_url' => $this->urlImagen($archivo) . '?t=' . time(),
        ]);
    }

    public function eliminarImagen(Request $request): JsonResponse
    {
        $validated = $request->validate(['clave' => 'required|string|max:60']);
        $archivo = $this->nombreArchivo($validated['clave']);
        $path = public_path(self::DIR . '/' . $archivo);

        if ($archivo !== '' && file_exists($path)) {
            unlink($path);
        }

        return response()->json(['message' => 'Imagen eliminada.']);
    }

    /**
     * Busca imagenes candidatas en la web (Google Images via SerpAPI) por la
     * clave o el nombre del articulo. Devuelve URLs para que el usuario elija.
     */
    public function buscarImagenesWeb(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('query', ''));
        if ($query === '') {
            return response()->json(['message' => 'Indica el termino de busqueda.'], 422);
        }

        $key = trim((string) config('microsip.imagenes.serpapi_key'));
        if ($key === '') {
            return response()->json([
                'message' => 'Busqueda de imagenes no configurada: falta SERPAPI_KEY en el servidor.',
            ], 422);
        }

        try {
            $resp = Http::timeout(15)->get('https://serpapi.com/search.json', [
                'engine' => 'google_images',
                'q' => $query,
                'api_key' => $key,
                'num' => 12,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo buscar imagenes: ' . $e->getMessage()], 502);
        }

        if ($resp->failed()) {
            return response()->json([
                'message' => 'Error del buscador de imagenes: ' . mb_substr((string) $resp->body(), 0, 200),
            ], 502);
        }

        $imagenes = [];
        foreach (($resp->json('images_results') ?? []) as $img) {
            $url = $img['original'] ?? $img['thumbnail'] ?? null;
            if ($url) {
                $imagenes[] = [
                    'thumbnail' => $img['thumbnail'] ?? $url,
                    'url' => $url,
                    'titulo' => $img['title'] ?? '',
                ];
            }
            if (count($imagenes) >= 12) {
                break;
            }
        }

        return response()->json(['data' => $imagenes]);
    }

    /**
     * Descarga una imagen desde una URL (la elegida en la busqueda o pegada a
     * mano) y la asigna al articulo como {clave}.png.
     */
    public function asignarDesdeUrl(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'clave' => 'required|string|max:60',
            'url' => 'required|url',
            'nombre' => 'nullable|string',
            'precio' => 'nullable|numeric',
        ]);

        $archivo = $this->nombreArchivo($validated['clave']);
        if ($archivo === '') {
            return response()->json(['message' => 'Clave de articulo invalida.'], 422);
        }

        try {
            $resp = Http::timeout(20)->get($validated['url']);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo descargar la imagen: ' . $e->getMessage()], 502);
        }

        if ($resp->failed()) {
            return response()->json(['message' => 'No se pudo descargar la imagen (status ' . $resp->status() . ').'], 502);
        }

        $binario = $resp->body();
        if (strlen($binario) < 100) {
            return response()->json(['message' => 'La URL no devolvio una imagen valida.'], 422);
        }

        if (!$this->guardarComoPng($binario, $archivo)) {
            return response()->json(['message' => 'La imagen no se pudo procesar (formato no soportado).'], 422);
        }

        $this->guardarMeta($archivo, $validated['nombre'] ?? null, $validated['precio'] ?? null);

        return response()->json([
            'message' => 'Imagen asignada al articulo.',
            'imagen_url' => $this->urlImagen($archivo) . '?t=' . time(),
        ]);
    }

    /**
     * Lista los articulos que YA tienen imagen (archivos en imagenesArticulos),
     * sin depender del connector. Filtro opcional por clave.
     */
    public function asignadas(Request $request): JsonResponse
    {
        $dir = public_path(self::DIR);
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $meta = $this->leerMeta();
        $items = [];

        foreach (glob($dir . '/*.png') ?: [] as $path) {
            $archivo = basename($path);
            $clave = (string) preg_replace('/\.png$/i', '', $archivo);
            if ($q !== '' && !str_contains(mb_strtolower($clave), $q)) {
                continue;
            }
            $info = $meta[$clave] ?? [];
            $items[] = [
                'articuloId' => null,
                'clave' => $clave,
                'nombre' => $info['nombre'] ?? '',
                'precio' => $info['precio'] ?? 0,
                'tiene_imagen' => true,
                'imagen_url' => $this->urlImagen($archivo),
            ];
        }

        return response()->json(['data' => $items]);
    }

    /**
     * Consulta el nombre/precio en el connector (por clave) y lo guarda en el
     * meta. Sirve para rellenar los que se asignaron sin nombre. Acepta una o
     * varias claves (boton por fila o "todos").
     */
    public function actualizarNombres(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'claves' => 'required|array|min:1|max:300',
            'claves.*' => 'string',
        ]);

        $client = app(MicrosipConnectorClient::class);
        $defaults = $this->catalogoDefaults();
        $ok = 0;
        $noEncontrado = 0;
        $errores = 0;
        $primerError = null;

        foreach (array_values(array_unique($validated['claves'])) as $clave) {
            $clave = trim((string) $clave);
            if ($clave === '') {
                continue;
            }

            $nombre = null;
            $precio = null;
            $errMsg = null;

            // 1) articulo_por_clave: nombre exacto (sin precio). Recomendada.
            try {
                $rows = $client->queryExecute('articulo_por_clave', ['clave' => $clave])['rows'] ?? [];
                if (!empty($rows)) {
                    $r = $rows[0];
                    $rClave = (string) ($r['CLAVE'] ?? $r['clave'] ?? '');
                    if ($rClave === '' || mb_strtolower($rClave) === mb_strtolower($clave)) {
                        $nombre = $r['NOMBRE'] ?? $r['nombre'] ?? null;
                    }
                }
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
            }

            // 2) catalogo por CLAVE: precio (y nombre como respaldo).
            try {
                $items = $client->buscarArticulos(array_merge([
                    'search' => $clave,
                    'campoBusqueda' => 'CLAVE',
                    'page' => 1,
                    'pageSize' => 10,
                    'fecha' => now()->toDateString(),
                    'soloConPrecio' => isset($defaults['clienteId']),
                ], $defaults))['items'] ?? [];

                $match = null;
                foreach ($items as $it) {
                    if (mb_strtolower((string) ($it['clave'] ?? '')) === mb_strtolower($clave)) {
                        $match = $it;
                        break;
                    }
                }
                if ($match === null && !empty($items)) {
                    $match = $items[0];
                }
                if ($match !== null) {
                    $nombre = $nombre ?? ($match['nombre'] ?? null);
                    $precio = $match['precioConImpuestos'] ?? $match['precio'] ?? null;
                }
            } catch (\Throwable $e) {
                $errMsg = $errMsg ?? $e->getMessage();
            }

            if ($nombre !== null && trim((string) $nombre) !== '') {
                $this->guardarMeta($this->nombreArchivo($clave), (string) $nombre, $precio);
                $ok++;
            } elseif ($errMsg !== null) {
                $errores++;
                $primerError = $primerError ?? $errMsg;
            } else {
                $noEncontrado++;
            }
        }

        $msg = "Actualizados: {$ok}, no encontrados: {$noEncontrado}, con error: {$errores}";
        if ($primerError !== null) {
            $msg .= ' | Detalle: ' . mb_substr($primerError, 0, 200);
        }

        return response()->json([
            'message' => $msg,
            'ok' => $ok,
            'no_encontrado' => $noEncontrado,
            'error' => $errores,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function catalogoDefaults(): array
    {
        $out = [];
        $cliente = config('microsip.catalogo.cliente_id');
        $almacen = config('microsip.catalogo.almacen_id');
        $sucursal = config('microsip.catalogo.sucursal_id');
        if (is_numeric($cliente)) {
            $out['clienteId'] = (int) $cliente;
        }
        if (is_numeric($almacen)) {
            $out['almacenId'] = (int) $almacen;
        }
        if (is_numeric($sucursal)) {
            $out['sucursalId'] = (int) $sucursal;
        }

        return $out;
    }

    /**
     * Guarda la imagen SIEMPRE como PNG real (convierte webp/jpeg/gif con GD).
     * WhatsApp solo acepta JPEG/PNG, no webp; por eso se normaliza.
     */
    private function guardarComoPng(string $binario, string $archivo): bool
    {
        $dir = public_path(self::DIR);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $destino = $dir . '/' . $archivo;

        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($binario);
            if ($img !== false) {
                @imagepalettetotruecolor($img);
                @imagealphablending($img, false);
                @imagesavealpha($img, true);
                $ok = @imagepng($img, $destino);
                imagedestroy($img);
                if ($ok) {
                    return true;
                }
            }
        }

        // Fallback sin GD: solo si ya es PNG o JPEG (no webp).
        if (str_starts_with($binario, "\x89PNG\r\n\x1a\n") || str_starts_with($binario, "\xFF\xD8\xFF")) {
            return file_put_contents($destino, $binario) !== false;
        }

        return false;
    }

    /**
     * @return array<string, array{nombre?: string, precio?: float}>
     */
    private function leerMeta(): array
    {
        $path = public_path(self::META);
        if (!file_exists($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Guarda nombre/precio del articulo junto a su imagen (clave = archivo sin
     * .png). Solo sobreescribe si llega un valor (no borra lo previo).
     */
    private function guardarMeta(string $archivo, ?string $nombre, $precio): void
    {
        $clave = (string) preg_replace('/\.png$/i', '', $archivo);
        if ($clave === '') {
            return;
        }

        $meta = $this->leerMeta();
        $actual = $meta[$clave] ?? [];

        if ($nombre !== null && trim($nombre) !== '') {
            $actual['nombre'] = trim($nombre);
        }
        if ($precio !== null && is_numeric($precio)) {
            $actual['precio'] = (float) $precio;
        }

        $meta[$clave] = $actual;
        file_put_contents(
            public_path(self::META),
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );
    }

    private function nombreArchivo(string $clave): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', trim($clave));

        return $safe === '' ? '' : $safe . '.png';
    }

    private function urlImagen(string $archivo): string
    {
        return rtrim((string) config('app.url'), '/') . '/' . self::DIR . '/' . $archivo;
    }
}
