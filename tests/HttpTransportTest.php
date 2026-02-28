<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use VictorStackAi\McpSdk\Transport\HttpTransport;

/**
 * Tests for HttpTransport using a stub HTTP server (php -S) to provide
 * real cURL responses without external network access.
 */
final class HttpTransportTest extends TestCase
{
    private string $serverPidFile = '';
    private string $routerFile    = '';
    private int $port             = 0;

    /** @var int|null */
    private ?int $serverPid = null;

    /**
     * Starts a lightweight PHP built-in server that acts as an MCP endpoint.
     */
    protected function setUp(): void
    {
        $this->port          = rand(19000, 19999);
        $this->serverPidFile = sys_get_temp_dir() . '/mcp_test_server_' . $this->port . '.pid';

        // Router script: reads the raw POST body and returns a canned response.
        $this->routerFile = sys_get_temp_dir() . '/mcp_test_router_' . $this->port . '.php';

        file_put_contents($this->routerFile, <<<'ROUTER'
<?php
header('Content-Type: application/json');
$input = file_get_contents('php://input');
$data  = json_decode($input, true);

// Special behaviour based on the method in the JSON-RPC payload.
$method = $data['method'] ?? '';

if ($method === 'fail_with_500') {
    http_response_code(500);
    echo '{"error":"Internal Server Error"}';
    return;
}

if ($method === 'invalid_json') {
    echo 'NOT-JSON!!!';
    return;
}

echo json_encode([
    'jsonrpc' => '2.0',
    'id'      => $data['id'] ?? 1,
    'result'  => [
        'tools' => [
            ['name' => 'stub_tool', 'description' => 'A stub tool from the test server.'],
        ],
    ],
]);
ROUTER
        );

        // Start the built-in server in the background.
        $cmd = sprintf(
            'php -S 127.0.0.1:%d %s > /dev/null 2>&1 & echo $!',
            $this->port,
            escapeshellarg($this->routerFile),
        );
        $pid = (int) trim((string) shell_exec($cmd));
        $this->serverPid = $pid;

        // Give the server a moment to boot.
        usleep(300_000);
    }

    protected function tearDown(): void
    {
        if ($this->serverPid !== null) {
            posix_kill($this->serverPid, SIGTERM);
        }
        if (file_exists($this->routerFile)) {
            unlink($this->routerFile);
        }
        if (file_exists($this->serverPidFile)) {
            unlink($this->serverPidFile);
        }
    }

    public function testSendReturnsDecodedJsonResponse(): void
    {
        $transport = new HttpTransport('http://127.0.0.1:' . $this->port);

        $response = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        self::assertArrayHasKey('result', $response);
        self::assertSame('stub_tool', $response['result']['tools'][0]['name']);
    }

    public function testSendIncludesCustomHeaders(): void
    {
        $transport = new HttpTransport(
            'http://127.0.0.1:' . $this->port,
            ['X-Custom' => 'test-value'],
        );

        $response = $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 2,
            'method'  => 'tools/list',
            'params'  => [],
        ]);

        // The stub server does not validate headers, but reaching here without
        // error confirms that custom headers did not break the request.
        self::assertArrayHasKey('result', $response);
    }

    public function testSendThrowsOnNon2xxStatus(): void
    {
        $transport = new HttpTransport('http://127.0.0.1:' . $this->port);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/HTTP 500/');

        $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 3,
            'method'  => 'fail_with_500',
            'params'  => [],
        ]);
    }

    public function testSendThrowsOnConnectionFailure(): void
    {
        // Use a port where nothing is listening.
        $transport = new HttpTransport('http://127.0.0.1:19', [], 2);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/cURL error/');

        $transport->send([
            'jsonrpc' => '2.0',
            'id'      => 4,
            'method'  => 'tools/list',
            'params'  => [],
        ]);
    }
}
