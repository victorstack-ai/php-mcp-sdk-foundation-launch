<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Transport;

use RuntimeException;

final class InMemoryTransport implements TransportInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $queue = [];

    /**
     * @param list<array<string, mixed>> $responses
     */
    public function __construct(array $responses = [])
    {
        $this->queue = $responses;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function queuedResponses(): array
    {
        return $this->queue;
    }

    public function send(array $payload): array
    {
        if ($this->queue === []) {
            throw new RuntimeException('No response queued for payload method: ' . ($payload['method'] ?? 'unknown'));
        }

        return array_shift($this->queue);
    }
}
