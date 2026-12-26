<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Config;
use RoundcubeMcp\Mcp\Server as McpServer;
use RoundcubeMcp\Storage\Repository;

define('INSTALL_PATH', dirname(__DIR__, 2) . '/');
require_once INSTALL_PATH . 'program/include/iniset.php';

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

/** @var rcmail $rcmail */
$rcmail = rcmail::get_instance();

header_remove('X-Powered-By');

$psr17 = new Psr17Factory();
$request = $psr17->createServerRequest(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . ($_SERVER['REQUEST_URI'] ?? '/')
);

// Read request body.
$body = file_get_contents('php://input');
if (is_string($body) && $body !== '') {
    $stream = $psr17->createStream($body);
    $request = $request->withBody($stream);
}

foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $header = str_replace('_', '-', substr($key, 5));
        $header = implode('-', array_map('ucfirst', explode('-', strtolower($header))));
        $request = $request->withHeader($header, (string) $value);
    }
}

$config = new Config(static fn (string $key): mixed => $rcmail->config->get($key));

if (!$config->enabled()) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

$repository = new Repository();
(new \RoundcubeMcp\Storage\Migrations(dirname(__DIR__) . '/SQL'))->ensureSchema();
$authorization = new Authorization($repository, $config);

$route = $_GET['route'] ?? ($_SERVER['PATH_INFO'] ?? '/');
$route = is_string($route) ? trim($route, '/') : '';
if ($route === '') {
    $route = 'mcp';
}

$base = $config->publicBaseUrl();
if ($base === '') {
    // Derive from request as a fallback (not trusted for production).
    $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
        . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

$respond = static function (Response $response): void {
    http_response_code($response->getStatusCode());
    foreach ($response->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header($name . ': ' . $value, false);
        }
    }
    echo $response->getBody()->getContents();
    exit;
};

try {
    switch ($route) {
        case 'authorize':
        case 'oauth/authorize':
            // Require authenticated Roundcube session.
            $userId = null;
            if (isset($rcmail->user) && is_object($rcmail->user) && property_exists($rcmail->user, 'ID')) {
                $userId = (string) $rcmail->user->ID;
            }

            if ($userId === null || $userId === '') {
                // Redirect to Roundcube login.
                $loginUrl = INSTALL_PATH . '?_task=login';
                header('Location: ' . $loginUrl, true, 302);
                exit;
            }

            $server = $authorization->authorizationServer();
            $authRequest = $server->validateAuthorizationRequest($request);

            // Auto-approve (consent UI arrives in R06); bind to authenticated user.
            $user = new \RoundcubeMcp\Auth\Entities\User();
            $user->setIdentifier($userId);
            $authRequest->setUser($user);
            $authRequest->setAuthorizationApproved(true);

            $response = $server->completeAuthorizationRequest($authRequest, new Response());
            $respond($response);
            break;

        case 'token':
        case 'oauth/token':
            $server = $authorization->authorizationServer();
            $response = $server->respondToAccessTokenRequest($request, new Response());
            $respond($response);
            break;

        case 'revoke':
        case 'oauth/revoke':
            $params = [];
            parse_str((string) $request->getBody()->getContents(), $params);
            $token = isset($params['token']) && is_string($params['token']) ? $params['token'] : '';
            if ($token !== '') {
                $repository->revokeAccessToken($token);
                $repository->revokeRefreshToken($token);
            }
            $respond(new Response(200, ['Content-Type' => 'application/json'], json_encode(['revoked' => true])));
            break;

        case '.well-known/oauth-authorization-server':
        case 'oauth-authorization-server':
            $meta = [
                'issuer' => $base,
                'authorization_endpoint' => $base . '/mcp.php?route=authorize',
                'token_endpoint' => $base . '/mcp.php?route=token',
                'revocation_endpoint' => $base . '/mcp.php?route=revoke',
                'response_types_supported' => ['code'],
                'grant_types_supported' => ['authorization_code', 'refresh_token'],
                'code_challenge_methods_supported' => ['S256'],
                'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic'],
                'scopes_supported' => [
                    'mail.read', 'folders.read', 'mail.write', 'mail.send',
                    'folders.write', 'contacts.read', 'contacts.write',
                ],
            ];
            $respond(new Response(200, ['Content-Type' => 'application/json'], json_encode($meta)));
            break;

        case '.well-known/oauth-protected-resource':
        case 'oauth-protected-resource':
            $meta = [
                'resource' => $base . '/mcp.php?route=mcp',
                'authorization_servers' => [$base],
                'scopes_supported' => [
                    'mail.read', 'folders.read', 'mail.write', 'mail.send',
                    'folders.write', 'contacts.read', 'contacts.write',
                ],
                'bearer_methods_supported' => ['header'],
            ];
            $respond(new Response(200, ['Content-Type' => 'application/json'], json_encode($meta)));
            break;

        case 'mcp':
        default:
            // Validate bearer token.
            $resourceServer = $authorization->resourceServer();
            $validated = null;
            try {
                $validatedRequest = $resourceServer->validateAuthenticatedRequest($request);
                $userId = $validatedRequest->getAttribute('oauth_user_id');
                $userId = is_string($userId) ? $userId : null;
            } catch (\League\OAuth2\Server\Exception\OAuthServerException $e) {
                $response = $e->generateHttpResponse(new Response());
                $respond($response);
                break;
            }

            $clientId = $validatedRequest->getAttribute('oauth_client_id');
            $clientId = is_string($clientId) ? $clientId : '';
            $tokenScopes = $validatedRequest->getAttribute('oauth_scopes');
            $scopes = is_array($tokenScopes)
                ? array_values(array_filter(array_map('strval', $tokenScopes), 'is_string'))
                : [];

            $grant = null;
            foreach ($repository->getGrants((string) $userId) as $candidate) {
                if ($candidate['client_id'] === $clientId && $candidate['enabled'] === '1') {
                    $grant = $candidate;
                    break;
                }
            }

            $allowed = $grant !== null && $grant['allowed_folders'] !== ''
                ? array_values(array_filter(explode(' ', $grant['allowed_folders']), 'strlen'))
                : [];
            $hidden = $grant !== null && $grant['hidden_folders'] !== ''
                ? array_values(array_filter(explode(' ', $grant['hidden_folders']), 'strlen'))
                : [];

            $policy = new \RoundcubeMcp\Auth\GrantPolicy();
            $nativeMail = new \RoundcubeMcp\Mail\NativeMailBackend();
            $nativeAttachments = new \RoundcubeMcp\Mail\NativeAttachmentBackend();
            $nativeDrafts = new \RoundcubeMcp\Mail\NativeDraftBackend($config);
            $nativeMutations = new \RoundcubeMcp\Mail\NativeMutationBackend();
            $nativeContacts = new \RoundcubeMcp\Contacts\NativeContactBackend();

            $executor = new \RoundcubeMcp\Mcp\ToolExecutor(
                $policy,
                new \RoundcubeMcp\Mail\FolderService($nativeMail, $policy),
                new \RoundcubeMcp\Mail\MailService($nativeMail, $policy),
                new \RoundcubeMcp\Mail\AttachmentService($nativeAttachments, $policy, $config),
                new \RoundcubeMcp\Mail\DraftService($nativeDrafts, $policy, $config),
                new \RoundcubeMcp\Mail\MutationService($nativeMutations, $policy),
                new \RoundcubeMcp\Contacts\ContactService($nativeContacts, $policy),
                $repository,
                new \RoundcubeMcp\Audit\Activity($repository)
            );
            $context = new \RoundcubeMcp\Mcp\ToolContext((string) $userId, $scopes, $allowed, $hidden);

            $mcpServer = new McpServer($config, $executor, $context);
            $response = $mcpServer->handle($request, $userId);
            $respond($response);
            break;
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'server_error', 'message' => $e->getMessage()]);
    exit;
}