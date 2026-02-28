# PHP MCP SDK

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.1-8892BF.svg)](https://www.php.net/)
[![PHPUnit](https://img.shields.io/badge/tests-PHPUnit%2010-brightgreen.svg)](https://phpunit.de/)
[![PSR-12](https://img.shields.io/badge/code%20style-PSR--12-blue.svg)](https://www.php-fig.org/psr/psr-12/)

A lightweight, production-ready PHP SDK for communicating with
[Model Context Protocol (MCP)](https://modelcontextprotocol.io/) servers using
JSON-RPC 2.0. The package ships with multiple transport backends and built-in
retry logic with exponential backoff so you can integrate MCP tool calls into
any PHP application with minimal effort.

---

## Features

- **JSON-RPC 2.0 client** -- `listTools()` and `callTool()` map directly to MCP
  protocol methods.
- **Transport abstraction** -- swap HTTP, stdio, or in-memory transports without
  changing client code.
- **HTTP transport** -- connect to remote MCP servers over HTTP/HTTPS using cURL.
- **Stdio transport** -- launch and communicate with local MCP server processes
  via stdin/stdout.
- **In-memory transport** -- deterministic, queue-based transport for unit tests.
- **Retry with exponential backoff** -- configurable max retries, base delay, and
  backoff multiplier for transient failures.
- **Strict typing** -- `declare(strict_types=1)` everywhere, full PHPDoc coverage.

---

## Installation

```bash
composer require victorstack-ai/php-mcp-sdk-foundation-launch
```

> **Requirements:** PHP 8.1 or later, ext-curl (for `HttpTransport`).

---

## Usage

### HTTP Transport (remote MCP server)

```php
use VictorStackAi\McpSdk\McpClient;
use VictorStackAi\McpSdk\Transport\HttpTransport;

$transport = new HttpTransport('https://mcp.example.com/rpc');
$client    = new McpClient($transport);

// List available tools
$tools = $client->listTools();
foreach ($tools as $tool) {
    echo $tool['name'] . ': ' . $tool['description'] . PHP_EOL;
}

// Call a tool
$result = $client->callTool('search_docs', ['query' => 'installation']);
print_r($result);
```

### Stdio Transport (local MCP server process)

```php
use VictorStackAi\McpSdk\McpClient;
use VictorStackAi\McpSdk\Transport\StdioTransport;

// Launch a local MCP server and communicate over stdin/stdout
$transport = new StdioTransport('node', ['./mcp-server.js']);
$client    = new McpClient($transport);

$tools  = $client->listTools();
$result = $client->callTool($tools[0]['name'], ['key' => 'value']);

// Close the process when done
$transport->close();
```

### In-Memory Transport (testing)

```php
use VictorStackAi\McpSdk\McpClient;
use VictorStackAi\McpSdk\Transport\InMemoryTransport;

$transport = new InMemoryTransport([
    [
        'jsonrpc' => '2.0',
        'id'      => 1,
        'result'  => [
            'tools' => [
                ['name' => 'ping', 'description' => 'Pings the server.'],
            ],
        ],
    ],
]);

$client = new McpClient($transport);
$tools  = $client->listTools();
assert($tools[0]['name'] === 'ping');
```

### Retry Logic

By default `McpClient` retries failed requests up to **3 times** with
exponential backoff (base delay 500 ms, multiplier 2x). You can customise this:

```php
$client = new McpClient(
    transport:  $transport,
    maxRetries: 5,      // retry up to 5 times
    retryDelay: 1000,   // start with 1 000 ms delay
    retryMultiplier: 1.5,
);
```

Set `maxRetries` to `0` to disable retry logic entirely.

---

## Architecture

```
+---------------------+
|     McpClient       |  JSON-RPC 2.0 client with retry logic
+----------+----------+
           |
           | send(payload): array
           v
+---------------------+
| TransportInterface  |  Contract for all transports
+---------------------+
     ^    ^    ^
     |    |    |
+----+  +-+-+  +----+
| Http| |Stdio| |InMem|
| Trnsp| |Trnsp| |Trnsp|
+------+ +-----+ +-----+
  cURL   proc_open  queue
```

---

## Extending with Custom Transports

Implement `TransportInterface` and inject your transport into `McpClient`:

```php
use VictorStackAi\McpSdk\Transport\TransportInterface;

final class RedisTransport implements TransportInterface
{
    public function send(array $payload): array
    {
        // Publish the JSON-RPC payload to a Redis channel,
        // wait for the response, and return it as an array.
    }
}

$client = new McpClient(new RedisTransport());
```

---

## Development

```bash
# Install dependencies
composer install

# Run linter (PSR-12)
composer lint

# Run tests
composer test
```

---

## License

This project is licensed under the [MIT License](LICENSE).

Copyright (c) 2025 Victor Jimenez.
