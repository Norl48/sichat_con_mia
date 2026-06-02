<?php

declare(strict_types=1);

namespace App\Services\Flow\Validation;

use App\Models\Flow\FlowNode;

/**
 * Valida el payload de los nodos al guardar un flujo, antes de persistir.
 *
 * Las reglas reflejan exactamente lo que cada handler exige en tiempo de
 * ejecucion (ver Handlers\*NodeHandler). El objetivo es bloquear en el editor
 * lo que de otro modo reventaria el motor a mitad de una conversacion real.
 */
class NodePayloadValidator
{
    /**
     * Valida una lista de nodos. Devuelve un array de errores por nodo
     * (vacio si todo esta correcto).
     *
     * @param array<int, array<string, mixed>> $nodes
     * @return array<int, array<string, mixed>>
     */
    public static function validateNodes(array $nodes): array
    {
        $errors = [];

        foreach ($nodes as $i => $node) {
            $type = is_string($node['type'] ?? null) ? $node['type'] : null;
            $payload = is_array($node['payload'] ?? null) ? $node['payload'] : [];
            $label = $node['label'] ?? $node['client_id'] ?? "Nodo #{$i}";

            $messages = self::validateByType($type, $payload, $node);
            if ($messages !== []) {
                $errors[] = [
                    'node_id' => $node['client_id'] ?? $node['id'] ?? "index:{$i}",
                    'label' => $label,
                    'type' => $type,
                    'messages' => $messages,
                ];
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $node
     * @return array<int, string>
     */
    private static function validateByType(?string $type, array $payload, array $node): array
    {
        return match ($type) {
            FlowNode::TYPE_MESSAGE => self::validateText($payload),
            FlowNode::TYPE_INTERACTIVE_BUTTONS => self::validateButtons($payload),
            FlowNode::TYPE_INTERACTIVE_LIST => self::validateList($payload),
            FlowNode::TYPE_IMAGE,
            FlowNode::TYPE_VIDEO,
            FlowNode::TYPE_AUDIO,
            FlowNode::TYPE_DOCUMENT => self::validateMedia($type, $payload, $node),
            FlowNode::TYPE_SEND_PAYMENT_LINK => self::validatePaymentLink($payload),
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, string>
     */
    private static function validateText(array $payload): array
    {
        if (!self::filledString($payload['text'] ?? null)) {
            return ['El nodo de texto requiere un mensaje.'];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, string>
     */
    private static function validateButtons(array $payload): array
    {
        $errors = [];

        if (!self::filledString($payload['text'] ?? null)) {
            $errors[] = 'Los botones interactivos requieren texto del mensaje.';
        }

        $buttons = $payload['buttons'] ?? [];
        if (!is_array($buttons) || $buttons === []) {
            $errors[] = 'Los botones interactivos requieren al menos 1 boton.';

            return $errors;
        }

        foreach ($buttons as $j => $btn) {
            if (!is_array($btn) || !self::filledString($btn['id'] ?? null) || !self::filledString($btn['title'] ?? null)) {
                $errors[] = 'Boton #' . ($j + 1) . ': ID y titulo son obligatorios.';
            }
        }

        $ids = array_filter(array_column($buttons, 'id'), 'is_string');
        if (count($ids) !== count(array_unique($ids))) {
            $errors[] = 'Los IDs de botones deben ser unicos.';
        }

        if (count($buttons) > 3) {
            $errors[] = 'WhatsApp permite maximo 3 botones (tienes ' . count($buttons) . ').';
        }

        return $errors;
    }

    /**
     * Espeja InteractiveListNodeHandler: requiere text y sections; el boton de
     * lista es opcional (el handler lo trata como nullable).
     *
     * @param array<string, mixed> $payload
     * @return array<int, string>
     */
    private static function validateList(array $payload): array
    {
        $errors = [];

        if (!self::filledString($payload['text'] ?? null)) {
            $errors[] = 'La lista interactiva requiere texto del mensaje.';
        }

        $sections = $payload['sections'] ?? [];
        if (!is_array($sections) || $sections === []) {
            $errors[] = 'La lista requiere al menos 1 seccion.';

            return $errors;
        }

        $rowIds = [];
        foreach ($sections as $sIdx => $section) {
            $rows = is_array($section) ? ($section['rows'] ?? []) : [];
            if (!is_array($rows) || $rows === []) {
                $errors[] = 'La seccion ' . ($sIdx + 1) . ' no tiene filas.';
                continue;
            }

            foreach ($rows as $rIdx => $row) {
                if (!is_array($row) || !self::filledString($row['id'] ?? null) || !self::filledString($row['title'] ?? null)) {
                    $errors[] = 'Fila en seccion ' . ($sIdx + 1) . ' #' . ($rIdx + 1) . ': ID y titulo son obligatorios.';
                    continue;
                }

                if (in_array($row['id'], $rowIds, true)) {
                    $errors[] = "ID '{$row['id']}' duplicado en la lista.";
                } else {
                    $rowIds[] = $row['id'];
                }
            }
        }

        return $errors;
    }

    /**
     * Espeja los media handlers: aceptan payload.media_url o el media_url del
     * propio nodo (columna), por eso se revisan ambos.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $node
     * @return array<int, string>
     */
    private static function validateMedia(string $type, array $payload, array $node): array
    {
        if (self::filledString($payload['media_url'] ?? null) || self::filledString($node['media_url'] ?? null)) {
            return [];
        }

        return ["El nodo {$type} requiere una URL de archivo (media)."];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<int, string>
     */
    private static function validatePaymentLink(array $payload): array
    {
        $errors = [];
        if (!self::filledString($payload['description'] ?? null)) {
            $errors[] = 'El link de pago requiere una descripcion.';
        }
        $pause = $payload['pause_minutes'] ?? 30;
        if (!is_numeric($pause) || (int) $pause < 1) {
            $errors[] = 'El tiempo de espera (pause_minutes) debe ser >= 1.';
        }
        return $errors;
    }

    private static function filledString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
