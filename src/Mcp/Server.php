<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;

/**
 * MCP server request boundary (roadmap R04).
 *
 * Wraps the official MCP SDK's Streamable HTTP transport and a small tool
 * registry. Authentication is performed by the caller-supplied bearer token
 * validator (League resource server) before this is invoked; this class only
 * builds the protocol response.
 */
final class Server
{
    public function __construct(
        private readonly Config $config,
    ) {
    }

    /**
     * Build and run the MCP server for a single PSR-7 request.
     *
     * @param ServerRequestInterface $request Incoming request.
     * @param string|null           $principal Authenticated principal (user id) or null.
     */
    public function handle(ServerRequestInterface $request, ?string $principal = null): ResponseInterface
    {
        if ($principal !== null && $principal !== '') {
            $request = $request->withAttribute(StreamableHttpTransport::PRINCIPAL_ATTRIBUTE, $principal);
        }

        $builder = \Mcp\Server\Server::builder()
            ->setServerInfo('roundcube-mcp', '0.1.0')
            ->addTool(
                [Tools::class, 'ping'],
                name: 'roundcube_mcp_ping',
                description: 'Harmless connectivity check. Returns server status. Requires mail.read scope.',
                inputSchema: ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
            );

        $server = $builder->build();

        $psr17 = new Psr17Factory();
        $transport = new StreamableHttpTransport(
            $request,
            $psr17,
            $psr17,
            null,
            null,
            $this->config->maxRequestBytes(),
        );

        return $server->run($transport);
    }
}
