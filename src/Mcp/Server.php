<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Config;
use RoundcubeMcp\Exception\PluginException;

/**
 * MCP server request boundary (roadmap R04; tool dispatch R07-R11).
 *
 * Wraps the official MCP SDK's Streamable HTTP transport. Authentication is
 * performed by the caller before this is invoked. When a ToolExecutor and
 * authorized ToolContext are supplied, all 26 tool definitions are exposed
 * and dispatched through the central policy boundary.
 */
final class Server
{
    public function __construct(
        private readonly Config $config,
        private readonly ?ToolExecutor $executor = null,
        private readonly ?ToolContext $context = null,
    ) {
    }

    /**
     * Build and run the MCP server for a single PSR-7 request.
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
                description: 'Harmless connectivity check. Returns server status.',
                inputSchema: ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
            );

        foreach (Tools::allDefinitions() as $definition) {
            $builder->addTool(
                $this->handlerFor($definition['name']),
                name: $definition['name'],
                description: $definition['description'],
                inputSchema: $definition['inputSchema']
            );
        }

        $server = $builder->build();

        $psr17 = new Psr17Factory();

        // Configure the SDK's edge middleware with the plugin's configured
        // public host/origin instead of relying on its localhost-only default.
        // Strict validation is retained: no wildcard ('*') exemptions are used.
        $allowedHosts = [];
        $allowedOrigins = [];
        $base = $this->config->publicBaseUrl();
        if ($base !== '') {
            $parts = parse_url($base);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($host !== '') {
                if (str_contains($host, ':') && !str_starts_with($host, '[')) {
                    $host = '[' . $host . ']';
                }
                $allowedHosts[] = $host;
                $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
                $port = isset($parts['port']) ? ':' . $parts['port'] : '';
                $allowedOrigins[] = $scheme . '://' . $host . $port;
            }
        }

        if ($allowedHosts === []) {
            // No configured public host: retain the SDK's localhost defaults.
            $middleware = null;
        } else {
            $middleware = [
                new CorsMiddleware(),
                new DnsRebindingProtectionMiddleware($allowedHosts, $allowedOrigins),
            ];
        }

        $transport = new StreamableHttpTransport(
            $request,
            $psr17,
            $psr17,
            null,
            $middleware,
            $this->config->maxRequestBytes(),
        );

        return $server->run($transport);
    }

    /**
     * @return \Closure(\Mcp\Server\RequestContext): array<string, mixed>
     */
    private function handlerFor(string $name): \Closure
    {
        return function (\Mcp\Server\RequestContext $requestContext) use ($name): array {
            if ($this->executor === null || $this->context === null) {
                throw new PluginException("Tool backend is not configured (roadmap R07): {$name}");
            }

            $rpcRequest = $requestContext->getRequest();
            $args = $rpcRequest instanceof \Mcp\Schema\Request\CallToolRequest ? $rpcRequest->arguments : [];
            $clean = array_filter(
                $args,
                static fn (string $key): bool => !str_starts_with($key, '_'),
                ARRAY_FILTER_USE_KEY
            );

            return $this->executor->execute($name, $clean, $this->context);
        };
    }
}
