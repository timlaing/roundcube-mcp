<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mcp;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Config;
use RoundcubeMcp\Mcp\Server;
use RoundcubeMcp\Mcp\ToolContext;
use RoundcubeMcp\Mcp\Tools;

final class ServerTest extends TestCase
{
    public function testInitializeAndFailClosedToolHandler(): void
    {
        $server = new Server(Config::fromArray([]));
        $request = new ServerRequest('POST', 'http://127.0.0.1/mcp.php?route=mcp', [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ], json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => [],
                'clientInfo' => ['name' => 'unit', 'version' => '0.1'],
            ],
        ]));

        $response = $server->handle($request, '1');
        self::assertContains($response->getStatusCode(), [200, 202]);

        $context = new ToolContext('1', ['mail.read'], ['INBOX'], []);
        self::assertSame('1', $context->userId);
        self::assertSame(['mail.read'], $context->scopes);
        self::assertCount(36, Tools::allDefinitions());
        self::assertSame(['status' => 'ok', 'server' => 'roundcube-mcp'], Tools::ping());
    }

    public function testConfiguredPublicHostInitializes(): void
    {
        $server = new Server(Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mcp.example.test',
        ]));
        $request = new ServerRequest('POST', 'http://mcp.example.test/mcp.php?route=mcp', [
            'Host' => 'mcp.example.test',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ], json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => [],
                'clientInfo' => ['name' => 'unit', 'version' => '0.1'],
            ],
        ]));

        $response = $server->handle($request, '1');
        self::assertContains($response->getStatusCode(), [200, 202]);
    }

    public function testValidateCallRequiresArguments(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Tools::validateCall('get_message', []);
    }
}
