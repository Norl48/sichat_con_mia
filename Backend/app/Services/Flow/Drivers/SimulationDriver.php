<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
use Illuminate\Support\Str;

class SimulationDriver implements ChannelDriver
{
    public function name(): string
    {
        return 'simulation';
    }

    public function supports(string $envelopeType): bool
    {
        return true;
    }

    public function send(Contact $contact, MessageEnvelope $envelope, ?FlowExecution $execution = null): string
    {
        return 'sim_' . Str::uuid()->toString();
    }

    public function getSentMessages(int $executionId): array
    {
        $execution = FlowExecution::find($executionId);
        if (!$execution) {
            return [];
        }

        return $execution->steps()
            ->where('action', 'sent')
            ->orderBy('created_at')
            ->get()
            ->map(fn ($step) => $step->data['envelope'] ?? null)
            ->filter()
            ->values()
            ->all();
    }
}
