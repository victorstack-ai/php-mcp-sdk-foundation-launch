<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Tests;

use RuntimeException;
use VictorStackAi\McpSdk\Transport\TransportInterface;

/**
 * A transport that throws RuntimeException for the first N calls, then
 * returns the given response.  Used by RetryLogicTest.
 */
final class FailNTimesTransport implements TransportInterface
{
    private int $failuresRemaining;

    /** @var array<string, mixed> */
    private array $successResponse;

    private int $attemptCount = 0;

    /**
     * @param int                  $failures        Number of times to fail before succeeding.
     * @param array<string, mixed> $successResponse The response to return after failures are exhausted.
     */
    public function __construct(int $failures, array $successResponse)
    {
        $this->failuresRemaining = $failures;
        $this->successResponse   = $successResponse;
    }

    public function send(array $payload): array
    {
        $this->attemptCount++;

        if ($this->failuresRemaining > 0) {
            $this->failuresRemaining--;
            throw new RuntimeException('Simulated transport failure');
        }

        return $this->successResponse;
    }

    public function attempts(): int
    {
        return $this->attemptCount;
    }
}
