<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Services\Flow\Contracts\ChannelDriver;
use RuntimeException;

class ChannelDriverRegistry
{
    /** @var array<string, ChannelDriver> */
    private array $drivers = [];

    public function register(ChannelDriver $driver): void
    {
        $this->drivers[$driver->name()] = $driver;
    }

    public function get(string $channel): ChannelDriver
    {
        if (!isset($this->drivers[$channel])) {
            throw new RuntimeException("No channel driver registered for: {$channel}");
        }
        return $this->drivers[$channel];
    }

    public function has(string $channel): bool
    {
        return isset($this->drivers[$channel]);
    }
}
