<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Transport;

use RuntimeException;

/**
 * Sends JSON-RPC payloads to a remote MCP server over HTTP using cURL.
 */
final class HttpTransport implements TransportInterface
{
    private string $url;

    /** @var array<string, string> */
    private array $headers;

    private int $timeoutSeconds;

    /**
     * @param string               $url            The HTTP endpoint of the MCP server.
     * @param array<string, string> $headers        Extra headers to send with every request.
     * @param int                  $timeoutSeconds  cURL timeout in seconds (default 30).
     */
    public function __construct(
        string $url,
        array $headers = [],
        int $timeoutSeconds = 30,
    ) {
        $this->url            = $url;
        $this->headers        = $headers;
        $this->timeoutSeconds = $timeoutSeconds;
    }

    public function send(array $payload): array
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        $ch = curl_init($this->url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialise cURL handle.');
        }

        $curlHeaders = array_merge(
            ['Content-Type: application/json', 'Accept: application/json'],
            $this->buildHeaderLines(),
        );

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);

        if ($errno !== 0) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('cURL error (' . $errno . '): ' . $error);
        }

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($body)) {
            throw new RuntimeException('cURL returned a non-string response body.');
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException(
                'HTTP ' . $httpCode . ': ' . substr($body, 0, 500),
            );
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException('MCP server returned non-object JSON response.');
        }

        return $decoded;
    }

    /**
     * @return list<string>
     */
    private function buildHeaderLines(): array
    {
        $lines = [];
        foreach ($this->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        return $lines;
    }
}
