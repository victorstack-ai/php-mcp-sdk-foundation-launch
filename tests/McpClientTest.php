<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Tests;

use PHPUnit\Framework\TestCase;
use VictorStackAi\McpSdk\Exception\McpException;
use VictorStackAi\McpSdk\McpClient;
use VictorStackAi\McpSdk\Transport\InMemoryTransport;

final class McpClientTest extends TestCase
{
    public function testListToolsReturnsToolDefinitions(): void
    {
        $transport = new InMemoryTransport([
            [
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'tools' => [
                        [
                            'name' => 'search_docs',
                            'description' => 'Searches documentation.',
                        ],
                    ],
                ],
            ],
        ]);

        $client = new McpClient($transport);
        $tools = $client->listTools();

        self::assertCount(1, $tools);
        self::assertSame('search_docs', $tools[0]['name']);
    }

    public function testCallToolReturnsResultPayload(): void
    {
        $transport = new InMemoryTransport([
            [
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'content' => [
                        ['type' => 'text', 'text' => '42'],
                    ],
                ],
            ],
        ]);

        $client = new McpClient($transport);
        $result = $client->callTool('calculate', ['expression' => '6*7']);

        self::assertSame('text', $result['content'][0]['type']);
        self::assertSame('42', $result['content'][0]['text']);
    }

    public function testProtocolErrorsThrowMcpException(): void
    {
        $transport = new InMemoryTransport([
            [
                'jsonrpc' => '2.0',
                'id' => 1,
                'error' => [
                    'code' => -32601,
                    'message' => 'Method not found',
                ],
            ],
        ]);

        $client = new McpClient($transport);

        $this->expectException(McpException::class);
        $this->expectExceptionMessage('Method not found');
        $client->listTools();
    }
}
