<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Auth\DiscoveryMetadata;
use RoundcubeMcp\Auth\Revocation;
use RoundcubeMcp\Config;
use RoundcubeMcp\Mcp\Server as McpServer;
use RoundcubeMcp\Storage\Repository;

const JSON_CONTENT_TYPE = 'application/json';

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

if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
    $request = $request->withHeader('Content-Type', $_SERVER['CONTENT_TYPE']);
}
if (isset($_SERVER['CONTENT_LENGTH']) && is_string($_SERVER['CONTENT_LENGTH'])) {
    $request = $request->withHeader('Content-Length', $_SERVER['CONTENT_LENGTH']);
}

// Read request body.
$body = file_get_contents('php://input');
if (is_string($body) && $body !== '') {
    $stream = $psr17->createStream($body);
    $request = $request->withBody($stream);
    if (str_contains(strtolower($request->getHeaderLine('Content-Type')), 'application/x-www-form-urlencoded')) {
        $parsed = [];
        parse_str($body, $parsed);
        $request = $request->withParsedBody($parsed);
    }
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
(new \RoundcubeMcp\Storage\Migrations(__DIR__ . '/SQL'))->ensureSchema();
$authorization = new Authorization($repository, $config);
$discovery = new DiscoveryMetadata($config);

$route = $_GET['route'] ?? ($_SERVER['PATH_INFO'] ?? '/');
$route = is_string($route) ? trim($route, '/') : '';
if ($route === '') {
    $route = 'mcp';
}

// Standard well-known URLs are mapped to mcp.php by the Roundcube Apache vhost
// using well_known_path; PATH_INFO is accepted for servers passing it through.
$hasWellKnownParam = array_key_exists('well_known_path', $_GET);
$wellKnownQuery = $_GET;
$wellKnownRaw = $wellKnownQuery['well_known_path'] ?? null;
unset($wellKnownQuery['well_known_path']);
$wellKnownPath = '';
if ($hasWellKnownParam) {
    if (is_string($wellKnownRaw) && $wellKnownRaw !== '') {
        $wellKnownPath = '/' . ltrim($wellKnownRaw, '/');
        $query = http_build_query($wellKnownQuery);
        if ($query !== '') {
            $wellKnownPath .= '?' . $query;
        }
    } else {
        // Malformed well-known parameter fails closed as a 404 below.
        $wellKnownPath = '/';
    }
} elseif (is_string($_SERVER['PATH_INFO'] ?? null)) {
    $info = '/' . ltrim((string) $_SERVER['PATH_INFO'], '/');
    if (str_starts_with($info, DiscoveryMetadata::PROTECTED_RESOURCE_WELL_KNOWN)
        || str_starts_with($info, DiscoveryMetadata::AUTHORIZATION_SERVER_WELL_KNOWN)
    ) {
        $query = is_string($_SERVER['QUERY_STRING'] ?? null) ? (string) $_SERVER['QUERY_STRING'] : '';
        $wellKnownPath = $info . ($query !== '' ? '?' . $query : '');
    }
}

$base = $config->publicBaseUrl();
if ($base === '') {
    http_response_code(503);
    echo json_encode(['error' => 'not_configured', 'message' => 'roundcube_mcp_public_base_url must be an HTTPS URL.']);
    exit;
}

$baseParts = parse_url($base);
$expectedHost = strtolower((string) ($baseParts['host'] ?? ''));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$closeBracket = strpos($host, ']');
if (str_starts_with($host, '[') && $closeBracket !== false) {
    $rest = substr($host, $closeBracket + 1);
    $actualHost = $rest === '' || preg_match('/^:\d+$/', $rest) === 1
        ? substr($host, 0, $closeBracket + 1)
        : '';
} else {
    $actualHost = explode(':', $host)[0];
}

if ($actualHost !== $expectedHost) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_host']);
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
if (is_string($origin) && $origin !== '') {
    $originParts = parse_url($origin);
    $expectedScheme = strtolower((string) ($baseParts['scheme'] ?? 'https'));
    $originScheme = strtolower((string) ($originParts['scheme'] ?? ''));
    $originHost = strtolower((string) ($originParts['host'] ?? ''));

    if ($originScheme !== $expectedScheme || $originHost !== $expectedHost) {
        http_response_code(403);
        echo json_encode(['error' => 'invalid_origin']);
        exit;
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

$respond = static function (Response $response): void {
    http_response_code($response->getStatusCode());
    foreach ($response->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header($name . ': ' . $value, false);
        }
    }
    $response->getBody()->rewind();
    echo $response->getBody()->getContents();
    exit;
};

if ($wellKnownPath !== '') {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(405);
        echo json_encode(['error' => 'method_not_allowed']);
        exit;
    }

    $resources = $discovery->protectedResourceWellKnownPaths();
    if (isset($resources[$wellKnownPath])) {
        $respond(new Response(
            200,
            ['Content-Type' => JSON_CONTENT_TYPE],
            json_encode($discovery->protectedResourceMetadata($wellKnownPath))
        ));
    }

    $wellKnownNoQuery = explode('?', $wellKnownPath, 2)[0];
    if (in_array($wellKnownNoQuery, $discovery->authorizationServerWellKnownPaths(), true)) {
        $respond(new Response(
            200,
            ['Content-Type' => JSON_CONTENT_TYPE],
            json_encode($discovery->authorizationServerMetadata())
        ));
    }

    $respond(new Response(404, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'not_found'])));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$postRoutes = ['token', 'oauth/token', 'revoke', 'oauth/revoke'];
if (in_array($route, $postRoutes, true) && $method !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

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
                // Redirect to Roundcube login at the configured origin.
                $loginUrl = ($baseParts['scheme'] ?? 'https') . '://'
                    . ($baseParts['host'] ?? '')
                    . (isset($baseParts['port']) ? ':' . $baseParts['port'] : '')
                    . '/?_task=login';
                header('Location: ' . $loginUrl, true, 302);
                exit;
            }

            $server = $authorization->authorizationServer();
            $authRequest = $server->validateAuthorizationRequest($request);
            $policy = new \RoundcubeMcp\Auth\GrantPolicy();
            $client = $authRequest->getClient();
            $clientId = $client->getIdentifier();
            $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $keyFile = $config->oauthKeyDir() . '/encryption.key';
            if ($config->oauthKeyDir() === '' || !is_file($keyFile) || !is_readable($keyFile)) {
                $respond(new Response(503, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'not_configured'])));
            }
            $csrfSecret = trim((string) file_get_contents($keyFile));
            $state = $_GET['state'] ?? ($_POST['state'] ?? '');
            $state = is_string($state) ? $state : '';
            $challenge = $_GET['code_challenge'] ?? ($_POST['code_challenge'] ?? '');
            $challenge = is_string($challenge) ? $challenge : '';
            $csrf = rtrim(strtr(base64_encode(hash_hmac(
                'sha256',
                $userId . "\0" . $clientId . "\0" . $state . "\0" . $challenge,
                $csrfSecret,
                true
            )), '+/', '-_'), '=');

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                $displayName = $client->getName() !== '' ? $client->getName() : $clientId;
                $host = \RoundcubeMcp\Auth\CimdConsent::host($clientId);
                $html = '<!doctype html><html lang="en"><meta charset="utf-8"><title>MCP consent</title>'
                    . '<h1>Allow AI access</h1><p>' . $esc($displayName);
                if ($host !== '') {
                    $html .= ' (' . $esc($host) . ')';
                }
                $html .= ' requests access to your Roundcube session and mailbox.</p>';
                if ($host !== '') {
                    $html .= '<p>Client ID: <code>' . $esc($clientId) . '</code></p>';
                    if (\RoundcubeMcp\Auth\CimdConsent::isFirstTimeHost($clientId, $repository->getGrants($userId))) {
                        $html .= '<p><strong>Warning:</strong> This client host has not been approved before. '
                            . 'Only approve if you trust ' . $esc($host) . '.</p>';
                    }
                }
                $html .= '<form method="post">'
                    . '<input type="hidden" name="_token" value="' . $esc($csrf) . '">';
                foreach ($authRequest->getScopes() as $scope) {
                    $id = $scope->getIdentifier();
                    $html .= '<label><input type="checkbox" name="scopes[]" value="' . $esc($id) . '"> '
                        . $esc($id) . '</label><br>';
                }
                $html .= '<label>Allowed folders (space-separated, blank = all): '
                    . '<input type="text" name="allowed_folders" value=""></label><br>'
                    . '<label>Hidden folders (space-separated): '
                    . '<input type="text" name="hidden_folders" value=""></label><br>'
                    . '<button type="submit">Approve</button></form></html>';
                $respond(new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html));
            }

            $post = $request->getParsedBody();
            if (!is_array($post) || !isset($post['_token']) || !is_string($post['_token'])
                || !hash_equals($csrf, $post['_token'])
            ) {
                $respond(new Response(403, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'invalid_csrf'])));
            }

            $requested = isset($post['scopes']) && is_array($post['scopes']) ? $post['scopes'] : [];
            $approvedIds = [];
            foreach ($requested as $scopeId) {
                if (is_string($scopeId) && $policy->scopeKnown($scopeId)) {
                    $approvedIds[] = $scopeId;
                }
            }

            $credentials = new \RoundcubeMcp\Auth\Credentials($repository, $config);
            $controller = new \RoundcubeMcp\Settings\SettingsController(
                $repository,
                $credentials,
                new \RoundcubeMcp\Audit\Activity($repository),
                $config
            );
            $hiddenRaw = isset($post['hidden_folders']) && is_string($post['hidden_folders'])
                ? trim($post['hidden_folders'])
                : '';
            $hiddenFolders = $hiddenRaw === '' ? [] : array_values(array_filter(explode(' ', $hiddenRaw), 'strlen'));
            $allowedRaw = isset($post['allowed_folders']) && is_string($post['allowed_folders'])
                ? trim($post['allowed_folders'])
                : '';
            $allowedFolders = array_values(array_diff(
                $allowedRaw === '' ? [] : array_values(array_filter(explode(' ', $allowedRaw), 'strlen')),
                $hiddenFolders
            ));

            if ($approvedIds === [] || !$controller->approveConsent($userId, $clientId, $approvedIds, $policy)) {
                $respond(new Response(400, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'no_scopes_approved'])));
            }

            // Derive backend access from the authenticated Roundcube session
            // used for this consent, bound to this user/client pair. No second
            // enrollment is required; fail closed if the session is unavailable.
            $sessionBackend = \RoundcubeMcp\Auth\SessionBackend::fromRcmail($rcmail);
            if ($sessionBackend === null) {
                $respond(new Response(403, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'session_backend_unavailable'])));
            }
            try {
                $credentials->storeForClient(
                    $userId,
                    $clientId,
                    $sessionBackend['backend_user'],
                    $sessionBackend['secret'],
                    $sessionBackend['host']
                );
            } catch (\RoundcubeMcp\Exception\PluginException) {
                $respond(new Response(503, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'not_configured'])));
            }

            $repository->createGrant($userId, $clientId, $approvedIds, implode(' ', $allowedFolders), implode(' ', $hiddenFolders));

            $approvedScopes = [];
            foreach ($authRequest->getScopes() as $scope) {
                if (in_array($scope->getIdentifier(), $approvedIds, true)) {
                    $approvedScopes[] = $scope;
                }
            }
            $authRequest->setScopes($approvedScopes);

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
            $respond((new Revocation($repository, $config))->handle($request));
            break;

        case '.well-known/oauth-authorization-server':
        case 'oauth-authorization-server':
            $respond(new Response(
                200,
                ['Content-Type' => JSON_CONTENT_TYPE],
                json_encode($discovery->authorizationServerMetadata())
            ));
            break;

        case '.well-known/oauth-protected-resource':
        case 'oauth-protected-resource':
            $respond(new Response(
                200,
                ['Content-Type' => JSON_CONTENT_TYPE],
                json_encode($discovery->protectedResourceMetadata())
            ));
            break;

        case 'mcp':
            // Validate bearer token.
            $resourceServer = $authorization->resourceServer();
            $validated = null;
            try {
                $validatedRequest = $resourceServer->validateAuthenticatedRequest($request);
                $userId = $validatedRequest->getAttribute('oauth_user_id');
                $userId = is_string($userId) ? $userId : null;
            } catch (\League\OAuth2\Server\Exception\OAuthServerException $e) {
                $response = $e->generateHttpResponse(new Response());
                if ($response->getStatusCode() === 401) {
                    $challenge = $discovery->challengeHeader();
                    if ($challenge !== '') {
                        $response = $response->withAddedHeader('WWW-Authenticate', $challenge);
                    }
                }
                $respond($response);
                break;
            }

            $clientId = $validatedRequest->getAttribute('oauth_client_id');
            $clientId = is_string($clientId) ? $clientId : '';
            $tokenScopes = $validatedRequest->getAttribute('oauth_scopes');
            $scopes = is_array($tokenScopes)
                ? array_values(array_filter(array_map('strval', $tokenScopes), 'is_string'))
                : [];
            $scopes = array_values(array_intersect($scopes, $config->allowedScopes()));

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
            $hidden = array_values(array_unique(array_merge(
                $config->hiddenFolders(),
                $grant !== null && $grant['hidden_folders'] !== ''
                    ? array_values(array_filter(explode(' ', $grant['hidden_folders']), 'strlen'))
                    : []
            )));

            try {
                (new \RoundcubeMcp\Auth\BackendSession(
                    new \RoundcubeMcp\Auth\Credentials($repository, $config)
                ))->authenticate($rcmail, (string) $userId, $clientId);
            } catch (RuntimeException $e) {
                $respond(new Response(403, ['Content-Type' => JSON_CONTENT_TYPE], json_encode([
                    'error' => 'reauthorization_required',
                ])));
            }

            $policy = new \RoundcubeMcp\Auth\GrantPolicy();
            $nativeMail = new \RoundcubeMcp\Mail\NativeMailBackend($config->maxBodyBytes());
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
                new \RoundcubeMcp\Mail\MutationService($nativeMutations, $policy, $config->maxBatchMessages()),
                new \RoundcubeMcp\Contacts\ContactService($nativeContacts, $policy),
                $repository,
                new \RoundcubeMcp\Audit\Activity($repository)
            );
            $context = new \RoundcubeMcp\Mcp\ToolContext((string) $userId, $scopes, $allowed, $hidden);

            $mcpServer = new McpServer($config, $executor, $context);
            $response = $mcpServer->handle($request, $userId);
            $respond($response);
            break;

        default:
            $respond(new Response(404, ['Content-Type' => JSON_CONTENT_TYPE], json_encode(['error' => 'not_found'])));
            break;
    }
} catch (\League\OAuth2\Server\Exception\OAuthServerException $e) {
    $response = $e->generateHttpResponse(new Response());
    if ($response->getStatusCode() === 401) {
        $challenge = $discovery->challengeHeader();
        if ($challenge !== '') {
            $response = $response->withAddedHeader('WWW-Authenticate', $challenge);
        }
    }
    $respond($response);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'server_error', 'message' => $e->getMessage()]);
    exit;
}
