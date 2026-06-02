<?php
declare(strict_types=1);

namespace App\Services\Whatsapp\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando la API de WhatsApp Cloud rechaza un envío
 * (token expirado, número bloqueado, payload inválido) o cuando
 * la respuesta no contiene un message id utilizable.
 */
class WhatsAppSendException extends RuntimeException
{
}
