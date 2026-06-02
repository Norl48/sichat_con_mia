<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/*
 * Endpoints read-only que alimentan al FlowMaker/bot del lado Sichat.
 *
 * Principios:
 * - Solo lectura. Ningun INSERT/UPDATE/DELETE contra Firebird/Microsip.
 * - Los endpoints de sync devuelven incluso registros ocultos/suspendidos
 *   (cuando llega modified_since) para que el cache de Sichat sepa que se
 *   oculto. El filtrado de visibilidad lo hace el Backend de Sichat.
 * - Se reusa el helper ApiResponse del proyecto como envoltura estandar.
 *   El payload especifico del bot ({data, count, took_ms, modified_since})
 *   viaja dentro de "dataset" para no romper la convencion del proyecto.
 */
class BotCatalogoController extends Controller
{
    private const FIREBIRD_CONN = 'firebird';
    private const SLOW_QUERY_MS = 500;

    public function gruposLineas(Request $request)
    {
        $modifiedSince = $request->input('modified_since');

        $sql = "SELECT
                  GRUPO_LINEA_ID,
                  TRIM(NOMBRE) AS NOMBRE,
                  ES_PREDET,
                  OCULTO,
                  FECHA_HORA_ULT_MODIF
                FROM GRUPOS_LINEAS
                WHERE (CAST(? AS TIMESTAMP) IS NULL OR FECHA_HORA_ULT_MODIF > CAST(? AS TIMESTAMP))
                ORDER BY COALESCE(FECHA_HORA_ULT_MODIF, FECHA_HORA_CREACION), GRUPO_LINEA_ID";

        return $this->runListQuery($sql, [$modifiedSince, $modifiedSince], $modifiedSince);
    }

    public function lineasArticulos(Request $request)
    {
        $grupoId = $request->filled('grupo_id') ? (int) $request->input('grupo_id') : null;
        $modifiedSince = $request->input('modified_since');

        $sql = "SELECT
                  LINEA_ARTICULO_ID,
                  TRIM(NOMBRE) AS NOMBRE,
                  GRUPO_LINEA_ID,
                  ES_PREDET,
                  OCULTO,
                  FECHA_HORA_ULT_MODIF
                FROM LINEAS_ARTICULOS
                WHERE (CAST(? AS INTEGER) IS NULL OR GRUPO_LINEA_ID = CAST(? AS INTEGER))
                  AND (CAST(? AS TIMESTAMP) IS NULL OR FECHA_HORA_ULT_MODIF > CAST(? AS TIMESTAMP))
                ORDER BY COALESCE(FECHA_HORA_ULT_MODIF, FECHA_HORA_CREACION), LINEA_ARTICULO_ID";

        return $this->runListQuery(
            $sql,
            [$grupoId, $grupoId, $modifiedSince, $modifiedSince],
            $modifiedSince
        );
    }

    public function articulosSync(Request $request)
    {
        $lineaId = $request->filled('linea_id') ? (int) $request->input('linea_id') : null;
        $estatus = $request->filled('estatus') ? substr((string) $request->input('estatus'), 0, 1) : null;
        $modifiedSince = $request->input('modified_since');

        // Firebird usa FIRST/SKIP (no es ANSI). El binding de estos valores es
        // problematico en el driver, por eso se interpolan ya validados como int.
        $limit = max(1, (int) $request->input('limit', 1000));
        $offset = max(0, (int) $request->input('offset', 0));

        $sql = "SELECT FIRST {$limit} SKIP {$offset}
                  ARTICULO_ID,
                  TRIM(NOMBRE) AS NOMBRE,
                  LINEA_ARTICULO_ID,
                  UNIDAD_VENTA,
                  ESTATUS,
                  NOTAS_VENTAS,
                  IMPRIMIR_NOTAS_VENTAS,
                  ES_PRECIO_VARIABLE,
                  ES_ALMACENABLE,
                  ES_JUEGO,
                  SEGUIMIENTO,
                  FECHA_HORA_ULT_MODIF
                FROM ARTICULOS
                WHERE (CAST(? AS INTEGER) IS NULL OR LINEA_ARTICULO_ID = CAST(? AS INTEGER))
                  AND (CAST(? AS CHAR(1)) IS NULL OR ESTATUS = CAST(? AS CHAR(1)))
                  AND (CAST(? AS TIMESTAMP) IS NULL OR FECHA_HORA_ULT_MODIF > CAST(? AS TIMESTAMP))
                ORDER BY COALESCE(FECHA_HORA_ULT_MODIF, FECHA_HORA_CREACION), ARTICULO_ID";

        return $this->runListQuery(
            $sql,
            [$lineaId, $lineaId, $estatus, $estatus, $modifiedSince, $modifiedSince],
            $modifiedSince
        );
    }

    public function clavesArticulos(Request $request)
    {
        $articuloId = $request->filled('articulo_id') ? (int) $request->input('articulo_id') : null;
        $clave = $request->filled('clave') ? (string) $request->input('clave') : null;

        $sql = "SELECT
                  CLAVE_ARTICULO_ID,
                  TRIM(CLAVE_ARTICULO) AS CLAVE_ARTICULO,
                  ARTICULO_ID,
                  ROL_CLAVE_ART_ID,
                  CONTENIDO_EMPAQUE
                FROM CLAVES_ARTICULOS
                WHERE (CAST(? AS INTEGER) IS NULL OR ARTICULO_ID = CAST(? AS INTEGER))
                  AND (CAST(? AS VARCHAR(60)) IS NULL OR CLAVE_ARTICULO = CAST(? AS VARCHAR(60)))";

        $bindings = [$articuloId, $articuloId, $clave, $clave];

        if ($request->filled('articulo_ids')) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $request->input('articulo_ids')))));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $sql .= " AND ARTICULO_ID IN ({$placeholders})";
                $bindings = array_merge($bindings, $ids);
            }
        }

        return $this->runListQuery($sql, $bindings, null);
    }

    public function preciosEmpresa(Request $request)
    {
        $sql = "SELECT
                  PRECIO_EMPRESA_ID,
                  TRIM(NOMBRE) AS NOMBRE,
                  ID_INTERNO,
                  POSICION,
                  FECHA_HORA_ULT_MODIF
                FROM PRECIOS_EMPRESA
                ORDER BY POSICION, PRECIO_EMPRESA_ID";

        return $this->runListQuery($sql, [], null);
    }

    public function precioArticuloCliente(Request $request)
    {
        [$validated, $error] = $this->validateOrFail($request, [
            'cliente_id' => 'required|integer|min:1',
            'articulo_id' => 'required|integer|min:1',
            'fecha_venta' => 'nullable|date_format:Y-m-d',
            'sucursal_id' => 'nullable|integer|min:0',
        ]);
        if ($error) {
            return $error;
        }

        $fechaVenta = $validated['fecha_venta'] ?? now()->format('Y-m-d');
        $sucursalId = (int) ($validated['sucursal_id'] ?? 0);

        // GET_PRECIO_ARTCLI no es selectable (no tiene SUSPEND): se invoca
        // con EXECUTE PROCEDURE y devuelve sus output params como una fila.
        $sql = "EXECUTE PROCEDURE GET_PRECIO_ARTCLI(?, ?, ?, ?)";

        $bindings = [
            (int) $validated['cliente_id'],
            (int) $validated['articulo_id'],
            $fechaVenta,
            $sucursalId,
        ];

        try {
            $result = $this->executeQuery($sql, $bindings);
            $row = $result['rows'][0] ?? null;

            if ($row === null) {
                return ApiResponse::response('Success', 'OK', [
                    'data' => null,
                    'took_ms' => $result['took_ms'],
                    'warning' => 'sin_precio_configurado',
                ]);
            }

            if (isset($row['nombre_precio']) && is_string($row['nombre_precio'])) {
                $row['nombre_precio'] = trim($row['nombre_precio']);
            }

            $payload = [
                'data' => $row,
                'took_ms' => $result['took_ms'],
            ];

            if ((float) ($row['precio_unitario'] ?? 0) === 0.0) {
                $payload['warning'] = 'sin_precio_configurado';
            }

            return ApiResponse::response('Success', 'OK', $payload);
        } catch (\Throwable $e) {
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }

    public function precioConImpuestos(Request $request)
    {
        [$validated, $error] = $this->validateOrFail($request, [
            'articulo_id' => 'required|integer|min:1',
            'precio' => 'required|numeric',
            'operacion' => 'nullable|string|max:1',
            'cargar_sun' => 'nullable|string|max:1',
            'impto_sustituido_id' => 'nullable|integer|min:0',
            'impto_sustituto_id' => 'nullable|integer|min:0',
            'equiv_imptos_id' => 'nullable|integer|min:0',
            'prioridad_reemplazos' => 'nullable|string|max:1',
            'redondear' => 'nullable|string|max:1',
            'sucursal_id' => 'nullable|integer|min:0',
            'ret_isr_resico_id' => 'nullable|integer|min:0',
        ]);
        if ($error) {
            return $error;
        }

        // PRECIO_CON_IMPTO_SI no es selectable (no tiene SUSPEND): se invoca
        // con EXECUTE PROCEDURE y devuelve su output param PRECIO como una fila.
        $sql = "EXECUTE PROCEDURE PRECIO_CON_IMPTO_SI(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        // Orden REAL de parametros verificado en RDB$PROCEDURE_PARAMETERS:
        // V_ARTICULO_ID, V_PRECIO, V_CARGAR_SUN, V_OPERACION, V_IMPTO_SUSTITUIDO_ID,
        // V_IMPTO_SUSTITUTO_ID, V_EQUIV_IMPTOS_ID, V_PRIORIDAD_REEMPLAZOS,
        // V_REDONDEAR, V_SUCURSAL_ID, V_RET_ISR_RESICO_ID
        // (el prompt 4a tenia operacion/cargar_sun invertidos).
        $bindings = [
            (int) $validated['articulo_id'],
            (float) $validated['precio'],
            $validated['cargar_sun'] ?? 'S',
            $validated['operacion'] ?? 'P',
            (int) ($validated['impto_sustituido_id'] ?? 0),
            (int) ($validated['impto_sustituto_id'] ?? 0),
            (int) ($validated['equiv_imptos_id'] ?? 0),
            $validated['prioridad_reemplazos'] ?? 'N',
            $validated['redondear'] ?? 'N',
            (int) ($validated['sucursal_id'] ?? 0),
            (int) ($validated['ret_isr_resico_id'] ?? 0),
        ];

        try {
            $result = $this->executeQuery($sql, $bindings);

            return ApiResponse::response('Success', 'OK', [
                'data' => $result['rows'][0] ?? null,
                'took_ms' => $result['took_ms'],
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }

    public function precioLista(Request $request)
    {
        $articuloId = $request->filled('articulo_id') ? (int) $request->input('articulo_id') : null;
        $articuloIds = null;

        if ($request->filled('articulo_ids')) {
            $articuloIds = array_values(array_filter(array_map('intval', explode(',', $request->input('articulo_ids')))));
            $articuloIds = array_slice($articuloIds, 0, 200);
        }

        if ($articuloId === null && empty($articuloIds)) {
            return ApiResponse::response('Fallo', 'Se requiere articulo_id o articulo_ids', [], 422);
        }

        $baseSql = "SELECT
                      pa.ARTICULO_ID,
                      pa.PRECIO,
                      pa.MONEDA_ID,
                      pa.PRECIO_EMPRESA_ID,
                      pa.FECHA_HORA_ULT_MODIF,
                      TRIM(pe.NOMBRE) AS NOMBRE_LISTA
                    FROM PRECIOS_ARTICULOS pa
                    JOIN PRECIOS_EMPRESA pe ON pa.PRECIO_EMPRESA_ID = pe.PRECIO_EMPRESA_ID
                    WHERE pe.ID_INTERNO = 'L'";

        if (!empty($articuloIds)) {
            $placeholders = implode(',', array_fill(0, count($articuloIds), '?'));
            $sql = $baseSql . " AND pa.ARTICULO_ID IN ({$placeholders})";
            $bindings = $articuloIds;
        } else {
            $sql = $baseSql . " AND pa.ARTICULO_ID = ?";
            $bindings = [$articuloId];
        }

        return $this->runListQuery($sql, $bindings, null);
    }

    public function clientesBuscar(Request $request)
    {
        [, $error] = $this->validateOrFail($request, [
            'telefono' => 'required_without:rfc|nullable|string',
            'rfc' => 'required_without:telefono|nullable|string',
        ]);
        if ($error) {
            return $error;
        }

        if ($request->filled('telefono')) {
            return $this->buscarClientePorTelefono((string) $request->input('telefono'));
        }

        return $this->buscarClientePorRfc((string) $request->input('rfc'));
    }

    /*
     * Esquema real Microsip (verificado por introspeccion en Fase 1):
     * CLIENTES no tiene telefono/RFC. Viven en:
     *   - DIRS_CLIENTES: TELEFONO1, TELEFONO2, EMAIL, RFC_CURP, ES_DIR_PPAL
     *   - CONTACTOS_CLIENTES: TELEFONO_MOVIL, TELEFONO_TRABAJO, EMAIL
     * Se devuelve ESTATUS para que el Backend de Sichat decida la politica;
     * no se filtra por estatus aqui para no perder identificaciones validas.
     */
    private function buscarClientePorTelefono(string $telefono)
    {
        $telNormalizado = preg_replace('/\D+/', '', $telefono);

        if ($telNormalizado === '') {
            return ApiResponse::response('Fallo', 'Telefono invalido', [], 422);
        }

        $variantes = [$telNormalizado];
        if (strlen($telNormalizado) === 10) {
            $variantes[] = '52' . $telNormalizado;
        }
        if (strlen($telNormalizado) === 12 && str_starts_with($telNormalizado, '52')) {
            $variantes[] = substr($telNormalizado, 2);
        }
        // El IN espera 2 placeholders; si solo hay 1 variante se repite.
        $v1 = $variantes[0];
        $v2 = $variantes[1] ?? $variantes[0];

        $stripExpr = fn(string $col) => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col},''), '-', ''), ' ', ''), '(', ''), ')', ''), '+', '')";

        $sql = "SELECT
                  c.CLIENTE_ID,
                  TRIM(c.NOMBRE) AS NOMBRE,
                  TRIM(d.RFC_CURP) AS RFC,
                  TRIM(d.TELEFONO1) AS TELEFONO1,
                  TRIM(d.TELEFONO2) AS TELEFONO2,
                  TRIM(d.EMAIL) AS EMAIL,
                  c.ESTATUS
                FROM CLIENTES c
                LEFT JOIN DIRS_CLIENTES d
                  ON d.CLIENTE_ID = c.CLIENTE_ID AND d.ES_DIR_PPAL = 'S'
                WHERE EXISTS (
                  SELECT 1 FROM DIRS_CLIENTES dd
                  WHERE dd.CLIENTE_ID = c.CLIENTE_ID
                    AND ( " . $stripExpr('dd.TELEFONO1') . " IN (?, ?)
                       OR " . $stripExpr('dd.TELEFONO2') . " IN (?, ?) )
                )
                OR EXISTS (
                  SELECT 1 FROM CONTACTOS_CLIENTES cc
                  WHERE cc.CLIENTE_ID = c.CLIENTE_ID
                    AND ( " . $stripExpr('cc.TELEFONO_MOVIL') . " IN (?, ?)
                       OR " . $stripExpr('cc.TELEFONO_TRABAJO') . " IN (?, ?) )
                )";

        $bindings = [$v1, $v2, $v1, $v2, $v1, $v2, $v1, $v2];

        try {
            $result = $this->executeQuery($sql, $bindings);

            return ApiResponse::response('Success', 'OK', [
                'data' => $result['rows'],
                'count' => count($result['rows']),
                'took_ms' => $result['took_ms'],
                'match_type' => 'telefono',
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }

    private function buscarClientePorRfc(string $rfc)
    {
        $sql = "SELECT
                  c.CLIENTE_ID,
                  TRIM(c.NOMBRE) AS NOMBRE,
                  TRIM(d.RFC_CURP) AS RFC,
                  TRIM(d.TELEFONO1) AS TELEFONO1,
                  TRIM(d.TELEFONO2) AS TELEFONO2,
                  TRIM(d.EMAIL) AS EMAIL,
                  c.ESTATUS
                FROM CLIENTES c
                JOIN DIRS_CLIENTES d ON d.CLIENTE_ID = c.CLIENTE_ID
                WHERE UPPER(TRIM(d.RFC_CURP)) = UPPER(?)";

        try {
            $result = $this->executeQuery($sql, [trim($rfc)]);

            return ApiResponse::response('Success', 'OK', [
                'data' => $result['rows'],
                'count' => count($result['rows']),
                'took_ms' => $result['took_ms'],
                'match_type' => 'rfc',
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }

    /*
     * Ejecuta una query de lista y la envuelve en el formato estandar del bot
     * dentro del envelope ApiResponse del proyecto.
     */
    private function runListQuery(string $sql, array $bindings, ?string $modifiedSince)
    {
        try {
            $result = $this->executeQuery($sql, $bindings);

            $payload = [
                'data' => $result['rows'],
                'count' => count($result['rows']),
                'took_ms' => $result['took_ms'],
            ];

            if ($modifiedSince !== null) {
                $payload['modified_since'] = $modifiedSince;
            }

            return ApiResponse::response('Success', 'OK', $payload);
        } catch (\Throwable $e) {
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }

    /*
     * Valida siguiendo el patron del proyecto (Validator::make + ApiResponse).
     * Devuelve [datos, null] si pasa, o [null, JsonResponse 422] si falla.
     * Se usa 422 (contrato del prompt 4a) en vez del 400 de LoginController, y
     * Validator en vez de $request->validate() para garantizar JSON 422 aun
     * sin header Accept (estos endpoints son API backend-a-backend).
     */
    private function validateOrFail(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return [null, ApiResponse::response('Fallo', $validator->errors()->first(), $validator->errors(), 422)];
        }

        return [$validator->validated(), null];
    }

    private function executeQuery(string $sql, array $bindings = []): array
    {
        $start = microtime(true);
        try {
            $rows = DB::connection(self::FIREBIRD_CONN)->select($sql, $bindings);
            $tookMs = round((microtime(true) - $start) * 1000, 2);

            if ($tookMs > self::SLOW_QUERY_MS) {
                Log::warning('Bot Microsip slow query', [
                    'sql' => $sql,
                    'took_ms' => $tookMs,
                    'bindings_count' => count($bindings),
                ]);
            }

            return [
                'rows' => array_map([$this, 'normalizeRow'], $rows),
                'took_ms' => $tookMs,
            ];
        } catch (\Throwable $e) {
            Log::error('Bot Microsip query failed', [
                'sql' => $sql,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /*
     * Normaliza un row de Firebird:
     * - BLOB/MEMO (resource) -> string
     * - encoding ISO-8859-1 -> UTF-8 reusando Utils::sanitize (patron del proyecto)
     * - keys a lowercase (Firebird devuelve MAYUSCULAS; el cliente Sichat espera
     *   lowercase y estos endpoints son nuevos, sin consumidores en mayusculas)
     */
    private function normalizeRow($row): array
    {
        $arr = (array) $row;

        foreach ($arr as $key => $value) {
            if (is_resource($value)) {
                $arr[$key] = stream_get_contents($value);
            }
        }

        $arr = Utils::sanitize($arr);

        return array_change_key_case($arr, CASE_LOWER);
    }
}
