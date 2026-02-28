<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use VictorStackAi\McpSdk\Exception\McpException;
use VictorStackAi\McpSdk\McpClient;
use VictorStackAi\McpSdk\Transport\TransportInterface;

/**
 * Tests for the retry-with-exponential-backoff logic in McpClient.
 *
 * A FailNTimesTransport is used to simulate transient failures.
 */
final class RetryLogicTest extends TestCase
{
    /**
     * A no-op sleeper so tests run instantly.
     *
     * @return \Closure(int): void
     */
    private function noopSleeper(): \Closure
    {
        return static function (int $ms): void {
            // intentionally empty -- skip real sleeping in tests
        };
    }

    public function testSucceedsAfterTransientFailures(): void
    {
        $transport = new FailNTimesTransport(2, [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'result'  => [
                'tools' => [
                    ['name' => 'retried_tool', 'description' => 'Arrived after retries.'],
                ],
            ],
        ]);

        $client = new McpClient(
            transport: $transport,
            maxRetries: 3,
            retryDelay: 100,
            retryMultiplier: 2.0,
            sleeper: $this->noopSleeper(),
        );

        $tools = $client->listTools();

        self::assertCount(1, $tools);
        self::assertSame('retried_tool', $tools[0]['name']);
        self::assertSame(3, $transport->attempts());
    }

    public function testThrowsAfterExhaustingRetries(): void
    {
        $transport = new FailNTimesTransport(5, [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'result'  => ['tools' => []],
        ]);

        $client = new McpClient(
            transport: $transport,
            maxRetries: 2,
            retryDelay: 100,
            retryMultiplier: 2.0,
            sleeper: $this->noopSleeper(),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Simulated transport failure');

        $client->listTools();
    }

    public function testNoRetriesWhenMaxRetriesIsZero(): void
    {
        $transport = new FailNTimesTransport(1, [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'result'  => ['tools' => []],
        ]);

        $client = new McpClient(
            transport: $transport,
            maxRetries: 0,
            sleeper: $this->noopSleeper(),
        );

        $this->expectException(RuntimeException::class);
        $client->listTools();

        // Should have attempted exactly once (no retries).
        self::assertSame(1, $transport->attempts());
    }

    public function testProtocolErrorsAreNotRetried(): void
    {
        // A transport that always succeeds at the transport level but
        // returns a JSON-RPC error. This should NOT be retried.
        $transport = new class implements TransportInterface {
            public int $callCount = 0;

            public function send(array $payload): array
            {
                $this->callCount++;
                return [
                    'jsonrpc' => '2.0',
                    'id'      => $payload['id'],
                    'error'   => [
                        'code'    => -32601,
                        'message' => 'Method not found',
                    ],
                ];
            }
        };

        $client = new McpClient(
            transport: $transport,
            maxRetries: 3,
            sleeper: $this->noopSleeper(),
        );

        try {
            $client->listTools();
            self::fail('Expected McpException');
        } catch (McpException $e) {
            self::assertSame('Method not found', $e->getMessage());
        }

        // Only 1 call -- the error was NOT retried.
        self::assertSame(1, $transport->callCount);
    }

    public function testExponentialBackoffDelays(): void
    {
        $transport = new FailNTimesTransport(3, [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'result'  => ['tools' => []],
        ]);

        /** @var list<int> $delays */
        $delays = [];
        $sleeper = static function (int $ms) use (&$delays): void {
            $delays[] = $ms;
        };

        $client = new McpClient(
            transport: $transport,
            maxRetries: 5,
            retryDelay: 100,
            retryMultiplier: 2.0,
            sleeper: $sleeper,
        );

        $client->listTools();

        // 3 failures => 3 sleeps with exponential backoff: 100, 200, 400
        self::assertSame([100, 200, 400], $delays);
    }
}
