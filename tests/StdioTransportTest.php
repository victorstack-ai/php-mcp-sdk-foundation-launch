<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use VictorStackAi\McpSdk\Transport\StdioTransport;

/**
 * Tests for StdioTransport.
 *
 * A tiny PHP echo script acts as a fake MCP server that reads a line
 * from stdin and writes a JSON-RPC response to stdout.
 */
final class StdioTransportTest extends TestCase
{
    private string $fakeServer = '';

    protected function setUp(): void
    {
        $this->fakeServer = sys_get_temp_dir() . '/mcp_fake_server_' . getmypid() . '.php';

        file_put_contents($this->fakeServer, <<<'SCRIPT'
<?php
// Tiny line-based JSON-RPC echo server.
while (($line = fgets(STDIN)) !== false) {
    $data   = json_decode(trim($line), true);
    $method = $data['method'] ?? '';

    if ($method === 'exit') {
        break;
    }

    $response = json_encode([
        'jsonrpc' => '2.0',
        'id'      => $data['id'] ?? 1,
        'result'  => [
            'tools' => [
                ['name' => 'stdio_tool', 'description' => 'From stdio server.'],
            ],
        ],
    ]);
    fwrite(STDOUT, $response . "\n");
    fflush(STDOUT);
}
SCRIPT
        );
    }

    protected function tearDown(): void
    {
        if (file_exists($this->fakeServer)) {
            unlink($this->fakeServer);
        }
    }

    public function testSendReturnsJsonRpcResponse(): void
    {
        $transport = new StdioTransport('php', [$this->fakeServer]);

        $response = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        self::assertArrayHasKey('result', $response);
        self::assertSame('stdio_tool', $response['result']['tools'][0]['name']);

        $transport->close();
    }

    public function testMultipleRequestsOnSameProcess(): void
    {
        $transport = new StdioTransport('php', [$this->fakeServer]);

        $r1 = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        $r2 = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 2,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        self::assertSame(1, $r1['id']);
        self::assertSame(2, $r2['id']);

        $transport->close();
    }

    public function testCloseCanBeCalledMultipleTimes(): void
    {
        $transport = new StdioTransport('php', [$this->fakeServer]);

        $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        // Should not throw.
        $transport->close();
        $transport->close();

        $this->addToAssertionCount(1);
    }

    public function testOpenIsIdempotent(): void
    {
        $transport = new StdioTransport('php', [$this->fakeServer]);

        // Calling open() twice should not spawn a second process.
        $transport->open();
        $transport->open();

        $response = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        self::assertArrayHasKey('result', $response);

        $transport->close();
    }
}
