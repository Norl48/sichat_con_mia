<?php

namespace App\Http\Controllers;

use App\Http\Helpers\Utils;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Usuarios_empresa;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class VentaController extends Controller
{
    public function post(Request $request)
    {
        try {
            // Recibe el almacen_id
            $validator = Validator::make($request->all(), [
                'TIPO_DOCTO' => 'required|string|in:VENTAS,PUNTO_VENTA',
                'FOLIO' => 'required|string',
                'ALMACEN_ID' => 'required|integer',
                'SUCURSAL_ID' => 'required|integer',
                'CLIENTE_ID' => 'required|integer',
                'ARTICULOS' => 'required|array',
                'ARTICULOS.*.ARTICULO_ID' => 'required|integer',
                'ARTICULOS.*.CLAVE_ARTICULO' => 'required|string|max:255',
                'ARTICULOS.*.CANTIDAD' => 'required|numeric|min:0.01',
                'ARTICULOS.*.PRECIO' => 'required|numeric|min:0',
            ]);
            if ($validator->fails()) {
                return ApiResponse::response('ERROR', $validator->errors()->first(), $validator->errors(), 400);
            }
            $serie = $this->siguienteFolio($request->FOLIO);
            $this->siguienteFolio($request->FOLIO, $serie);
            $folio = $this->FormatearFolio(
                $serie,
                $request->FOLIO
            );
            $DOCTO_VE_ID = $this->doctos_ve(
                $folio,
                $request->CLIENTE_ID,
                $this->dir_cli($request->CLIENTE_ID),
                $this->COND_PAGO($request->CLIENTE_ID),
                $this->lugar_expedicion()
            );
            if (!$DOCTO_VE_ID) {
                return ApiResponse::response('ERROR', 'OCURRIO UN ERROR AL INSERTAR EL DOCUMENTO', [], 400);
            }
            \Log::debug('id del documento que se genero', [$DOCTO_VE_ID]);
            foreach ($request->ARTICULOS as $indice => $articulo) {
                $this->doctos_ve_det($DOCTO_VE_ID, $articulo, $indice);
            }
            $this->calc_totales_docto_ve($DOCTO_VE_ID);
            $this->aplica_docto_ve($DOCTO_VE_ID);

            return ApiResponse::response('Success', "Se creo el documento con el folio {$folio}", [
                "DOCTO_VE_ID" => $DOCTO_VE_ID,
                "FOLIO" => $folio
            ]);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 500);
        }
    }
    public function FormatearFolio($folio, $serie)
    {
        $cantCeros = 9 - (strlen($folio) + strlen($serie));
        $folioFormateado = $serie . str_repeat('0', $cantCeros) . $folio;
        return $folioFormateado;
    }

    public function siguienteFolio($V_SERIE, $folio = 0)
    {
        if ($folio > 0) {
            $folio += 1;
        }
        $sql = "EXECUTE PROCEDURE GET_SIGFOL_VE ('VE','F','{$V_SERIE}', $folio)";

        // if ($folio > 0) {
        //     $sql = "EXECUTE PROCEDURE GET_SIGFOL_VE ('VE','P','{$V_SERIE}', 0)";
        // }
        $folio = \DB::selectOne($sql);
        // Obtener resultados
        return $folio->CONSEC;
    }

    public function dir_cli($cliente_id)
    {
        $sql = "SELECT DIR_CLI_ID FROM DIRS_CLIENTES WHERE CLIENTE_ID={$cliente_id} AND ES_DIR_PPAL='S' ";
        $DIR_CLI = \DB::selectOne($sql);
        return $DIR_CLI;
    }
    public function COND_PAGO($cliente_id)
    {
        $sql = "SELECT COND_PAGO_ID FROM CLIENTES WHERE CLIENTE_ID={$cliente_id}";
        $COND_PAGO = \DB::selectOne($sql);

        return $COND_PAGO;
    }

    public function lugar_expedicion()
    {
        $sql = "SELECT LUGAR_EXPEDICION_ID FROM LUGARES_EXPEDICION";
        $LUGARES_EXPEDICION = \DB::selectOne($sql);
        return $LUGARES_EXPEDICION->LUGAR_EXPEDICION_ID;
    }


    function aplica_docto_ve($DOCTO_VE_ID)
    {
        $sql = "EXECUTE PROCEDURE APLICA_DOCTO_VE(?)";
        $resultado = \DB::statement($sql, [$DOCTO_VE_ID]);
        return $resultado;
    }

    function calc_totales_docto_ve($docto_VE_id)
    {
        $sql = "EXECUTE PROCEDURE CALC_TOTALES_DOCTO_VE(?, 'N')";
        $resultado = \DB::select($sql, [$docto_VE_id]);
        return $resultado;
    }

    public function doctos_ve($folio, $CLIENTE_ID, $DIR_CLI_ID, $COND_PAGO_ID, $LUGAR_EXPEDICION_ID)
    {

        $params = array(
            'FOLIO' => $folio,
            'CLIENTE_ID' => (int) $CLIENTE_ID,
            'DIR_CLI_ID' => (int) $DIR_CLI_ID->DIR_CLI_ID,
            'ALMACEN_ID' => 19,
            'LUGAR_EXPEDICION_ID' => (int) $LUGAR_EXPEDICION_ID,
            'DSCTO_PCTJE' => 0,
            'DSCTO_IMPORTE' => 0,
            'descripcion' => "APLICACIONES NG SICHAT",
            'IMPORTE_NETO' => 500,
            'TOTAL_IMPUESTOS' => 0,
            'COND_PAGO_ID' => (int) $COND_PAGO_ID->COND_PAGO_ID,
            'COBRO' => 0.0
        );

        $sql = "INSERT INTO DOCTOS_VE (DOCTO_VE_ID, TIPO_DOCTO, SUBTIPO_DOCTO, SUCURSAL_ID, FOLIO, FECHA, HORA, CLIENTE_ID, DIR_CLI_ID, DIR_CONSIG_ID, ALMACEN_ID, LUGAR_EXPEDICION_ID, MONEDA_ID, TIPO_CAMBIO, TIPO_DSCTO, DSCTO_PCTJE, DSCTO_IMPORTE, ESTATUS, APLICADO, DESCRIPCION, IMPORTE_NETO, FLETES,
            OTROS_CARGOS, TOTAL_IMPUESTOS, TOTAL_RETENCIONES, TOTAL_ANTICIPOS, PESO_EMBARQUE, FORMA_EMITIDA, CONTABILIZADO, ACREDITAR_CXC, SISTEMA_ORIGEN, COND_PAGO_ID, PCTJE_DSCTO_PPAG,
            PCTJE_COMIS, IMPORTE_COBRO, ES_CFD, ENVIADO, CFD_ENVIO_ESPECIAL, FECHA_HORA_CREACION, CARGAR_SUN) VALUES (-1, 'F', 'N', (select first (1) SUCURSAL_ID
            from SUCURSALES), :FOLIO, current_date, current_time, :CLIENTE_ID, :DIR_CLI_ID, :DIR_CLI_ID, :ALMACEN_ID, :LUGAR_EXPEDICION_ID, 1, 1, 'P', :DSCTO_PCTJE, :DSCTO_IMPORTE,  'P', 'S',:descripcion, :IMPORTE_NETO, 0, 0, :TOTAL_IMPUESTOS, 0, 0, 0, 'N', 'N', 'N', 'VE', :COND_PAGO_ID, 0,  0, :COBRO, 'N', 'N', 'N', current_date, 'S') returning DOCTO_VE_ID";
        $finalQuery = $sql;
        foreach ($params as $key => $value) {
            $finalQuery = str_replace(':' . $key, "'" . addslashes($value) . "'", $finalQuery);
        }

        $result = \DB::selectOne($finalQuery);

        return $result->DOCTO_VE_ID;
    }
    public function doctos_ve_det($DOCTO_VE_ID, $ARTICULO, $POSICION)
    {
        $result = \DB::insert("INSERT INTO DOCTOS_VE_DET(
                DOCTO_VE_DET_ID,
                DOCTO_VE_ID,
                CLAVE_ARTICULO,
                ARTICULO_ID,
                UNIDADES,
                UNIDADES_COMPROM,
                UNIDADES_SURT_DEV,
                UNIDADES_A_SURTIR,
                PRECIO_UNITARIO,
                PCTJE_DSCTO,
                PCTJE_DSCTO_CLI,
                DSCTO_ART,
                DSCTO_EXTRA,
                PCTJE_DSCTO_VOL,
                PCTJE_DSCTO_PROMO,
                PRECIO_TOTAL_NETO,
                PCTJE_COMIS,
                NOTAS,
                POSICION
            )
            VALUES (
                :DOCTO_VE_DET_ID,
                :DOCTO_VE_ID,
                :CLAVE_ARTICULO,
                :ARTICULO_ID,
                :CANTIDAD,
                :UNIDADES_COMPROM,
                :UNIDADES_SURT_DEV,
                :UNIDADES_A_SURTIR,
                :PRECIO_UNITARIO,
                :PCTJE_DSCTO,
                :PCTJE_DSCTO_CLI,
                :DSCTO_ART,
                :DSCTO_EXTRA,
                :PCTJE_DSCTO_VOL,
                :PCTJE_DSCTO_PROMO,
                :PRECIO_TOTAL_NETO,
                :PCTJE_COMIS,
                :NOTAS,
                :POSICION
            )", [
            'DOCTO_VE_DET_ID' => -1,
            'DOCTO_VE_ID' => $DOCTO_VE_ID,
            'CLAVE_ARTICULO' => $ARTICULO['CLAVE_ARTICULO'] ?? NULL,
            'ARTICULO_ID' => $ARTICULO['ARTICULO_ID'],
            'CANTIDAD' => (float) $ARTICULO['CANTIDAD'],
            'UNIDADES_COMPROM' => 0,
            'UNIDADES_SURT_DEV' => 0,
            'UNIDADES_A_SURTIR' => 0,
            'PRECIO_UNITARIO' => (float) $ARTICULO['PRECIO'],
            'PCTJE_DSCTO' => 0,
            'PCTJE_DSCTO_CLI' => 0,
            'DSCTO_ART' => 0,
            'DSCTO_EXTRA' => 0,
            'PCTJE_DSCTO_VOL' => 0,
            'PCTJE_DSCTO_PROMO' => 0,
            'PRECIO_TOTAL_NETO' => round((float) $ARTICULO['PRECIO'] * (float) $ARTICULO['CANTIDAD'], 2),
            'PCTJE_COMIS' => 0,
            'NOTAS' => 'Aplicaciones NG SICHAT',
            'POSICION' => $POSICION
        ]);
    }
}
