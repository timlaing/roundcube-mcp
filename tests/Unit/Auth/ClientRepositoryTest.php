<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\ClientIdMetadata;
use RoundcubeMcp\Auth\Repositories\ClientRepository;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeCimdCache;
use RoundcubeMcp\Tests\Support\FakeCimdFetcher;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class ClientRepositoryTest extends TestCase
{
    private const CLIENT_ID = 'https://client.example.test/oauth/client.json';

    private function cimd(Config $config, FakeCimdFetcher $fetcher): ClientIdMetadata
    {
        return new ClientIdMetadata($config, $fetcher, new FakeCimdCache());
    }

    private function fetcher(): FakeCimdFetcher
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, [
            'client_id' => self::CLIENT_ID,
            'client_name' => 'Synthetic MCP Client',
            'redirect_uris' => ['http://127.0.0.1/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);

        return $fetcher;
    }

    public function testDatabaseClientsWinOverCimd(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $repo->upsertClient('codex', 'Codex', 'http://127.0.0.1:8765/callback');
        $clients = new ClientRepository($repo, $this->cimd(Config::fromArray(['roundcube_mcp_allow_cimd' => true]), $this->fetcher()));

        self::assertSame('Codex', $clients->getClientEntity('codex')?->getName());
        self::assertTrue($clients->validateClient('codex', null, 'authorization_code'));
        self::assertFalse($clients->validateClient('codex', null, ''));
    }

    public function testDatabaseClientWinsOverCimdWithSameUrlIdentifier(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $repo->upsertClient(self::CLIENT_ID, 'Registered Client', 'http://127.0.0.1:9999/callback');
        $fetcher = $this->fetcher();
        $clients = new ClientRepository(
            $repo,
            $this->cimd(Config::fromArray(['roundcube_mcp_allow_cimd' => true]), $fetcher)
        );

        $client = $clients->getClientEntity(self::CLIENT_ID);
        self::assertSame('Registered Client', $client?->getName());
        self::assertSame('http://127.0.0.1:9999/callback', $client?->getRedirectUri());
        self::assertSame(0, $fetcher->calls);
    }

    public function testCimdFallbackForAuthorizationAndTokenExchange(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $config = Config::fromArray(['roundcube_mcp_allow_cimd' => true]);
        $clients = new ClientRepository($repo, $this->cimd($config, $this->fetcher()));

        $entity = $clients->getClientEntity(self::CLIENT_ID);
        self::assertNotNull($entity);
        self::assertSame(self::CLIENT_ID, $entity->getIdentifier());
        self::assertSame('Synthetic MCP Client', $entity->getName());
        self::assertFalse($entity->isConfidential());
        self::assertTrue($clients->validateClient(self::CLIENT_ID, null, 'authorization_code'));
        self::assertTrue($clients->validateClient(self::CLIENT_ID, null, 'refresh_token'));
        self::assertFalse($clients->validateClient(self::CLIENT_ID, null, ''));
        self::assertSame([], \rcube_db::$state->rows['roundcube_mcp_clients'] ?? []);
    }

    public function testCimdDisabledAndUnknownClientsFailClosed(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $fetcher = $this->fetcher();
        $disabled = new ClientRepository($repo, $this->cimd(Config::fromArray(['roundcube_mcp_allow_cimd' => false]), $fetcher));
        $enabled = new ClientRepository($repo, $this->cimd(Config::fromArray(['roundcube_mcp_allow_cimd' => true]), $fetcher));

        self::assertNull($disabled->getClientEntity(self::CLIENT_ID));
        self::assertFalse($disabled->validateClient(self::CLIENT_ID, null, 'authorization_code'));
        self::assertNull($enabled->getClientEntity('https://unknown.example.test/client.json'));
        self::assertFalse($enabled->validateClient('https://unknown.example.test/client.json', null, 'authorization_code'));
    }

    public function testConfidentialDatabaseClientStillRequiresSecret(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $repo->upsertClient('secret-client', 'Secret', 'https://app.example.test/cb', true, password_hash('s3cret', PASSWORD_DEFAULT));
        $clients = new ClientRepository($repo, $this->cimd(Config::fromArray(['roundcube_mcp_allow_cimd' => true]), $this->fetcher()));

        self::assertTrue($clients->validateClient('secret-client', 's3cret', 'authorization_code'));
        self::assertFalse($clients->validateClient('secret-client', 'wrong', 'authorization_code'));
        self::assertFalse($clients->validateClient('secret-client', null, 'authorization_code'));
    }
}
