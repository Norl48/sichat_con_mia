<?php

namespace App\Models\Flow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlowNode extends Model
{
    protected $fillable = [
        'flow_id',
        'type',
        'label',
        'payload',
        'position_x',
        'position_y',
        'media_url',
    ];

    protected $casts = [
        'payload' => 'array',
        'position_x' => 'integer',
        'position_y' => 'integer',
    ];

    public const TYPE_START = 'start';
    public const TYPE_END = 'end';
    public const TYPE_MESSAGE = 'message';
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_AUDIO = 'audio';
    public const TYPE_DOCUMENT = 'document';
    public const TYPE_LOCATION_REQUEST = 'location_request';
    public const TYPE_INTERACTIVE_BUTTONS = 'interactive_buttons';
    public const TYPE_INTERACTIVE_LIST = 'interactive_list';
    public const TYPE_CONDITION = 'condition';
    public const TYPE_WAIT_INPUT = 'wait_input';
    public const TYPE_DELAY = 'delay';
    public const TYPE_AI_MESSAGE = 'ai_message';
    public const TYPE_AI_COLLECT = 'ai_collect';
    public const TYPE_AI_CLASSIFY = 'ai_classify';
    public const TYPE_AI_AGENT = 'ai_agent';
    public const TYPE_MIA_AGENT = 'mia_agent';
    public const TYPE_HANDOFF_HUMAN = 'handoff_human';
    public const TYPE_CANCEL_PROCESS = 'cancel_process';
    public const TYPE_SEND_PAYMENT_LINK = 'send_payment_link';
    public const TYPE_SURVEY = 'survey';

    public const TYPE_MICROSIP_ARTICULO_PICKER = 'microsip_articulo_picker';
    public const TYPE_MICROSIP_BUSCAR_ARTICULO = 'microsip_buscar_articulo';
    public const TYPE_MICROSIP_MOSTRAR_ARTICULO = 'microsip_mostrar_articulo';
    public const TYPE_MICROSIP_AGREGAR_CARRITO = 'microsip_agregar_carrito';
    public const TYPE_MICROSIP_SHOW_CART = 'microsip_show_cart';
    public const TYPE_MICROSIP_QUITAR_CARRITO = 'microsip_quitar_carrito';
    public const TYPE_MICROSIP_VACIAR_CARRITO = 'microsip_vaciar_carrito';
    public const TYPE_MICROSIP_IDENTIFICAR_CLIENTE = 'microsip_identificar_cliente';
    public const TYPE_MICROSIP_CONSULTA_SALDO = 'microsip_consulta_saldo';
    public const TYPE_MICROSIP_CHECK_STOCK = 'microsip_check_stock';
    public const TYPE_MICROSIP_CREAR_PEDIDO = 'microsip_crear_pedido';
    public const TYPE_MICROSIP_CREAR_REMISION = 'microsip_crear_remision';
    public const TYPE_MICROSIP_CREAR_FACTURA = 'microsip_crear_factura';
    public const TYPE_MICROSIP_VENTA_MOSTRADOR = 'microsip_venta_mostrador';

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    public function outgoingEdges(): HasMany
    {
        return $this->hasMany(FlowEdge::class, 'source_node_id');
    }

    public function incomingEdges(): HasMany
    {
        return $this->hasMany(FlowEdge::class, 'target_node_id');
    }

    public static function getAllTypes(): array
    {
        return [
            self::TYPE_START,
            self::TYPE_END,
            self::TYPE_MESSAGE,
            self::TYPE_IMAGE,
            self::TYPE_VIDEO,
            self::TYPE_AUDIO,
            self::TYPE_DOCUMENT,
            self::TYPE_LOCATION_REQUEST,
            self::TYPE_INTERACTIVE_BUTTONS,
            self::TYPE_INTERACTIVE_LIST,
            self::TYPE_CONDITION,
            self::TYPE_WAIT_INPUT,
            self::TYPE_DELAY,
            self::TYPE_AI_MESSAGE,
            self::TYPE_AI_COLLECT,
            self::TYPE_AI_CLASSIFY,
            self::TYPE_AI_AGENT,
            self::TYPE_MIA_AGENT,
            self::TYPE_HANDOFF_HUMAN,
            self::TYPE_CANCEL_PROCESS,
            self::TYPE_SEND_PAYMENT_LINK,
            self::TYPE_SURVEY,
            self::TYPE_MICROSIP_ARTICULO_PICKER,
            self::TYPE_MICROSIP_BUSCAR_ARTICULO,
            self::TYPE_MICROSIP_MOSTRAR_ARTICULO,
            self::TYPE_MICROSIP_AGREGAR_CARRITO,
            self::TYPE_MICROSIP_SHOW_CART,
            self::TYPE_MICROSIP_QUITAR_CARRITO,
            self::TYPE_MICROSIP_VACIAR_CARRITO,
            self::TYPE_MICROSIP_IDENTIFICAR_CLIENTE,
            self::TYPE_MICROSIP_CONSULTA_SALDO,
            self::TYPE_MICROSIP_CHECK_STOCK,
            self::TYPE_MICROSIP_CREAR_PEDIDO,
            self::TYPE_MICROSIP_CREAR_REMISION,
            self::TYPE_MICROSIP_CREAR_FACTURA,
            self::TYPE_MICROSIP_VENTA_MOSTRADOR,
        ];
    }
}
