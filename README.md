# PHP MCP SDK Foundation Launch Demo

Small PHP package that demonstrates a clean starting point for interacting with
Model Context Protocol (MCP) servers in PHP.

## What it includes

- `McpClient` for JSON-RPC calls (`tools/list` and `tools/call`)
- `TransportInterface` for swapping transport implementations
- `InMemoryTransport` for deterministic unit tests
- PHPUnit tests and PHPCS rules

## Quick start

```bash
composer install
composer lint
composer test
```
