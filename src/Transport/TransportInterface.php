<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Transport;

interface TransportInterface
{
    /**
     * Sends a JSON-RPC payload and returns a JSON-RPC response payload.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function send(array $payload): array;
}
