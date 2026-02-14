<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk;

use VictorStackAi\McpSdk\Exception\McpException;
use VictorStackAi\McpSdk\Transport\TransportInterface;

final class McpClient
{
    private int $requestId = 1;

    public function __construct(private readonly TransportInterface $transport)
    {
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

        $response = $this->transport->send($payload);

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
}
