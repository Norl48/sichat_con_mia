<?php

namespace App\Http\Controllers;

use PDO;
use Exception;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

class VentaMostradorController extends Controller
{
    public function post(Request $request)
    {

        // $validator = Validator::make($request->all(), [
        //     'CLAVE_CLIENTE' => 'required',
        //     'DSCTO_PCTJE' => 'required',
        //     'DSCTO_IMPORTE' => 'required',
        //     'IMPORTE_NETO' => 'required',
        //     'TOTAL_IMPUESTOS' => 'required',
        //     'CLAVE_ARTICULO' => 'required',
        //     'PRECIO_UNITARIO' => 'required',
        //     'PRECIO_UNITARIO_IMPTO' => 'required',
        //     'PRECIO_TOTAL_NETO' => 'required',
        // ]);

        // if ($validator->fails())
        //     return ApiResponse::response(status: 'error', message: $validator->errors());


        try {

            $FOLIO = self::getFolio($request->CAJA_ID);
            $params = [
                ":FOLIO" => $FOLIO,
                ":CLIENTE_ID" => $request->CLIENTE_ID,
                ":DSCTO_PCTJE" => 0.0,
                ":DSCTO_IMPORTE" => 0.0,
                ":IMPORTE_NETO" => 0.0,
                ":TOTAL_IMPUESTOS" => 0.0,
                ":almacen_id" => $request->ALMACEN_ID,
            ];

            $sql = "insert into DOCTOS_PV
            (DOCTO_PV_ID, CAJA_ID, TIPO_DOCTO, SUCURSAL_ID, FOLIO, FECHA, HORA, CLIENTE_ID, MONEDA_ID,
            IMPUESTO_INCLUIDO, TIPO_CAMBIO, TIPO_DSCTO, DSCTO_PCTJE, DSCTO_IMPORTE, ESTATUS, APLICADO,
            IMPORTE_NETO, TOTAL_IMPUESTOS, TOTAL_RETENCIONES, IMPORTE_DONATIVO, TOTAL_FPGC, TICKET_EMITIDO,
            FORMA_GLOBAL_EMITIDA, FORMA_EMITIDA, CONTABILIZADO, SISTEMA_ORIGEN, CARGAR_SUN, ES_FAC_GLOBAL,
            INCL_FACTURADOS_FAC_GLOBAL, UNID_COMPROM, DESCRIPCION, ES_CFD, ENVIADO, CFDI_CERTIFICADO,
            PRECIO_ORIG_PARTIDA_AJUSTE, almacen_id)
            values (-1, (select first (1) CAJA_ID
            from CAJAS), 'V', (select first (1) SUCURSAL_ID
            from SUCURSALES), :FOLIO, current_date, current_time, :CLIENTE_ID,
            1, 'S', 1, 'P', :DSCTO_PCTJE, :DSCTO_IMPORTE, 'N', 'S', :IMPORTE_NETO, :TOTAL_IMPUESTOS, 0, 0, 0, 'N', 'N',
            'N', 'N', 'PV', 'S', 'N', 'N', 'N', 'Aplicaciones NG Sichat', 'N', 'N', 'N', 0, :almacen_id) RETURNING DOCTO_PV_ID;";

            $DOCTO_PV_ID = \DB::selectOne($sql, $params);
            if (!$DOCTO_PV_ID) {
                return ApiResponse::response('ERROR', 'OCURRIO UN ERROR AL INSERTAR EL DOCUMENTO', [], 400);
            }

            foreach ($request->ARTICULOS as $indice => $articulo) {
                $sql = "insert into DOCTOS_PV_DET (DOCTO_PV_DET_ID, DOCTO_PV_ID, CLAVE_ARTICULO, ARTICULO_ID, UNIDADES, UNIDADES_DEV,
                PRECIO_UNITARIO, PRECIO_UNITARIO_IMPTO, IMPUESTO_POR_UNIDAD, PCTJE_DSCTO, PRECIO_TOTAL_NETO,
                PRECIO_MODIFICADO, PCTJE_COMIS, ROL, ES_TRAN_ELECT, POSICION, DSCTO_ART, DSCTO_EXTRA)
                values (-1, :DOCTO_PV_ID, :CLAVE_ARTICULO, :ARTICULO_ID, 1.0, 0.0,
                :PRECIO_UNITARIO, :PRECIO_UNITARIO_IMPTO, 0.0, :PCTJE_DSCTO, :PRECIO_TOTAL_NETO, 'N', 0.0, 'N', 'N', :POSICION,
                0.0, 0.0)";

                $params = [
                    ":DOCTO_PV_ID" => $DOCTO_PV_ID->DOCTO_PV_ID,
                    ":CLAVE_ARTICULO" => $articulo['CLAVE_ARTICULO'] ?? null,
                    ":ARTICULO_ID" => $articulo['ARTICULO_ID'] ?? null,
                    ":PRECIO_UNITARIO" => (float) $articulo['PRECIO'],
                    ":PRECIO_UNITARIO_IMPTO" => 0.0,
                    ":PCTJE_DSCTO" => 0,
                    ":PRECIO_TOTAL_NETO" => round((float) $articulo['PRECIO'] * (float) $articulo['CANTIDAD'], 2),
                    ":POSICION" => $indice,
                ];
                \DB::select($sql, $params);
            }

            $IMPUESTO_INCLUIDO = \DB::selectOne("select VALOR from registry r where r.nombre = 'IMPUESTO_INCLUIDO'")->VALOR;

            \DB::selectOne("EXECUTE PROCEDURE CALC_TOTALES_DOCTO_PV(?, 'N', ? ,0)",[$DOCTO_PV_ID->DOCTO_PV_ID,$IMPUESTO_INCLUIDO]);

            \DB::selectOne("EXECUTE PROCEDURE APLICA_DOCTO_PV( ? )",[$DOCTO_PV_ID->DOCTO_PV_ID]);


            return ApiResponse::response('Success', "Se creo correctamente la venta de mostrador con el folio {$FOLIO}", [
                "DOCTO_PV_ID" => $DOCTO_PV_ID->DOCTO_PV_ID,
                "FOLIO" => $FOLIO
            ]);

        } catch (Exception $e) {
            return ApiResponse::response(status: 'error', message: $e->getMessage());
        }
    }

    private static function getFolio($CAJA_ID)
    {
        $folio_data = \DB::selectOne("select first(1) a.serie, a.consecutivo, a.caja_id
        from folios_cajas a
        join cajas b on(b.caja_id = a.caja_id)
        where a.tipo_docto = 'V' and a.CAJA_ID = ?", [$CAJA_ID]);

        $serie = $folio_data->SERIE;
        $consecutivo = $folio_data->CONSECUTIVO;
        $caja_id = $folio_data->CAJA_ID;

        if ($serie == "@") {
            $folio = str_pad($consecutivo, 9, '0', STR_PAD_LEFT);
        } else {
            $total = 9 - strlen($serie);
            $folio = str_pad($consecutivo, $total, '0', STR_PAD_LEFT);
            $folio = $serie . $folio;
        }

        $consecutivo++;
        \DB::update("update folios_cajas a set a.consecutivo = ?
        where a.tipo_docto = 'V' and a.caja_id = ? and a.serie = ?", [$consecutivo, $caja_id, $serie]);

        return $folio;
    }
}
