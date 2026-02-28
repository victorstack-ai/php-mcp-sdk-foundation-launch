<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk;

use Closure;
use RuntimeException;
use VictorStackAi\McpSdk\Exception\McpException;
use VictorStackAi\McpSdk\Transport\TransportInterface;

final class McpClient
{
    private int $requestId = 1;

    private readonly TransportInterface $transport;
    private readonly int $maxRetries;
    private readonly int $retryDelay;
    private readonly float $retryMultiplier;

    /** @var Closure(int): void */
    private readonly Closure $sleeper;

    /**
     * @param TransportInterface  $transport       The transport used to send JSON-RPC requests.
     * @param int                 $maxRetries      Maximum number of retry attempts (0 = no retries).
     * @param int                 $retryDelay      Base delay in milliseconds before the first retry.
     * @param float               $retryMultiplier Multiplier applied to the delay after each retry.
     * @param (Closure(int): void)|null $sleeper   Optional sleep function for testing (receives ms).
     */
    public function __construct(
        TransportInterface $transport,
        int $maxRetries = 3,
        int $retryDelay = 500,
        float $retryMultiplier = 2.0,
        ?Closure $sleeper = null,
    ) {
        $this->transport       = $transport;
        $this->maxRetries      = $maxRetries;
        $this->retryDelay      = $retryDelay;
        $this->retryMultiplier = $retryMultiplier;
        $this->sleeper         = $sleeper ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTools(): array
    {
        $result = $this->request('tools/list');

        if (!isset($result['tools']) || !is_array($result['tools'])) {
            throw new McpException('tools/list response does not contain a tools list.');
        }

        /** @var list<array<string, mixed>> $tools */
        $tools = $result['tools'];
        return $tools;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public function callTool(string $name, array $arguments = []): array
    {
        $result = $this->request('tools/call', [
            'name' => $name,
            'arguments' => $arguments,
        ]);

        if (!is_array($result)) {
            throw new McpException('tools/call result is invalid.');
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function request(string $method, array $params = []): array
    {
        $payload = [
            'jsonrpc' => '2.0',
            'id' => $this->requestId++,
            'method' => $method,
            'params' => $params,
        ];

        $response = $this->sendWithRetry($payload);

        if (isset($response['error'])) {
            $message = 'Unknown MCP error';
            if (is_array($response['error'])) {
                $message = (string) ($response['error']['message'] ?? $message);
            }
            throw new McpException((string) $message);
        }

        if (!isset($response['result']) || !is_array($response['result'])) {
            throw new McpException('MCP response is missing a result object.');
        }

        /** @var array<string, mixed> $result */
        $result = $response['result'];
        return $result;
    }

    /**
     * Sends the payload through the transport, retrying on transient
     * RuntimeException failures with exponential backoff.
     *
     * Protocol-level errors (JSON-RPC error responses) are **not** retried
     * because the server deliberately returned an error.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function sendWithRetry(array $payload): array
    {
        $attempts = 0;
        $delay    = $this->retryDelay;

        while (true) {
            try {
                return $this->transport->send($payload);
            } catch (RuntimeException $e) {
                $attempts++;

                if ($attempts > $this->maxRetries) {
                    throw $e;
                }

                ($this->sleeper)($delay);
                $delay = (int) round($delay * $this->retryMultiplier);
            }
        }
    }
}
