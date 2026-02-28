<?php

declare(strict_types=1);

namespace VictorStackAi\McpSdk\Transport;

use RuntimeException;

/**
 * Communicates with a local MCP server process via stdin/stdout.
 *
 * The transport spawns the server process on first {@see send()} call (or
 * eagerly via {@see open()}) and writes newline-delimited JSON to the
 * process's stdin, reading one line of JSON from its stdout for each request.
 */
final class StdioTransport implements TransportInterface
{
    private string $command;

    /** @var list<string> */
    private array $args;

    /** @var resource|null */
    private $process = null;

    /** @var array<int, resource>|null */
    private ?array $pipes = null;

    /**
     * @param string       $command  The executable to launch (e.g. "node", "python3").
     * @param list<string> $args     Arguments to pass to the command.
     */
    public function __construct(string $command, array $args = [])
    {
        $this->command = $command;
        $this->args    = $args;
    }

    /**
     * Opens the subprocess eagerly. Called automatically on first send() if
     * the process has not been started yet.
     */
    public function open(): void
    {
        if ($this->process !== null) {
            return;
        }

        $cmd = escapeshellcmd($this->command);
        foreach ($this->args as $arg) {
            $cmd .= ' ' . escapeshellarg($arg);
        }

        $descriptors = [
            0 => ['pipe', 'r'], // stdin  -- parent writes, child reads
            1 => ['pipe', 'w'], // stdout -- child writes, parent reads
            2 => ['pipe', 'w'], // stderr -- child writes (discarded)
        ];

        /** @var array<int, resource> $pipes */
        $pipes = [];

        $process = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start MCP server process: ' . $cmd);
        }

        // Set stdout to non-blocking so we can detect EOF without hanging
        stream_set_blocking($pipes[1], true);

        $this->process = $process;
        $this->pipes   = $pipes;
    }

    public function send(array $payload): array
    {
        $this->open();

        assert($this->pipes !== null);

        $json = json_encode($payload, JSON_THROW_ON_ERROR) . "\n";

        $written = fwrite($this->pipes[0], $json);
        if ($written === false) {
            throw new RuntimeException('Failed to write to MCP server stdin.');
        }
        fflush($this->pipes[0]);

        $line = fgets($this->pipes[1]);
        if ($line === false || $line === '') {
            throw new RuntimeException('MCP server closed stdout unexpectedly.');
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode(trim($line), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException('MCP server returned non-object JSON response.');
        }

        return $decoded;
    }

    /**
     * Closes stdin, stdout, stderr and terminates the process.
     */
    public function close(): void
    {
        if ($this->pipes !== null) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $this->pipes = null;
        }

        if ($this->process !== null && is_resource($this->process)) {
            proc_close($this->process);
            $this->process = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
