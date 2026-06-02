<?php

declare(strict_types=1);

namespace App\Services\Microsip\Live;

use App\Models\BotContactMicrosipCliente;
use App\Models\Contact;
use App\Services\Microsip\MicrosipBotClient;

/**
 * Identificacion de clientes Microsip a partir de contactos del bot.
 * Siempre en vivo: la busqueda por telefono/RFC consulta Firebird.
 */
class MicrosipClienteService
{
    public function __construct(
        private MicrosipBotClient $client,
    ) {}

    /**
     * Busca clientes Microsip por telefono. Devuelve 0, 1 o N matches.
     */
    public function findByPhone(string $telefono): array
    {
        $dataset = $this->client->clientesBuscarPorTelefono($telefono);
        return $dataset['data'] ?? [];
    }

    /**
     * Busca por RFC (para desambiguar cuando hay varios matches por telefono).
     */
    public function findByRfc(string $rfc): array
    {
        $dataset = $this->client->clientesBuscarPorRfc($rfc);
        return $dataset['data'] ?? [];
    }

    /**
     * Liga el contacto a un cliente Microsip en bot_contact_microsip_clientes.
     * Si ya estaba ligado, devuelve el link existente (no re-liga).
     */
    public function linkContactToCliente(
        Contact $contact,
        int $clienteId,
        string $method,
        ?int $linkedByUserId = null,
        array $metadata = [],
    ): BotContactMicrosipCliente {
        $existing = BotContactMicrosipCliente::where('contact_id', $contact->id)->first();
        if ($existing) {
            return $existing;
        }

        return BotContactMicrosipCliente::create([
            'contact_id' => $contact->id,
            'cliente_id' => $clienteId,
            'linked_method' => $method,
            'linked_by_user_id' => $linkedByUserId,
            'match_metadata' => $metadata,
            'linked_at' => now(),
        ]);
    }

    /**
     * cliente_id de Microsip ligado a este contacto, si existe.
     */
    public function getLinkedClienteId(Contact $contact): ?int
    {
        return $contact->microsipCliente?->cliente_id;
    }

    /**
     * Flujo completo: identifica por telefono. Si hay match unico, liga
     * automaticamente.
     *
     * @return array{matches: array, auto_linked: bool, already_linked?: bool, link: ?BotContactMicrosipCliente}
     */
    public function identifyAndLinkByPhone(Contact $contact): array
    {
        if ($contact->microsipCliente) {
            return [
                'matches' => [],
                'auto_linked' => false,
                'already_linked' => true,
                'link' => $contact->microsipCliente,
            ];
        }

        $matches = $this->findByPhone($contact->phone);

        if (count($matches) === 1) {
            $link = $this->linkContactToCliente(
                $contact,
                $matches[0]['cliente_id'],
                BotContactMicrosipCliente::METHOD_PHONE_MATCH,
                null,
                ['matched_phone' => $contact->phone, 'match_count' => 1]
            );

            return [
                'matches' => $matches,
                'auto_linked' => true,
                'link' => $link,
            ];
        }

        return [
            'matches' => $matches,
            'auto_linked' => false,
            'link' => null,
        ];
    }
}
