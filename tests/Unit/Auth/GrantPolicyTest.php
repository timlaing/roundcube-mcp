<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;

final class GrantPolicyTest extends TestCase
{
    public function testScopeAndFolderRules(): void
    {
        $policy = new GrantPolicy();

        self::assertTrue($policy->scopeKnown('mail.read'));
        self::assertFalse($policy->scopeKnown('unknown'));
        self::assertTrue($policy->scopesGranted(['mail.read', 'folders.read'], ['mail.read']));
        self::assertFalse($policy->scopesGranted(['mail.read'], ['mail.send']));
        self::assertFalse($policy->folderAllowed('', ['INBOX'], []));
        self::assertFalse($policy->folderAllowed('Private', ['INBOX', 'Private'], ['Private']));
        self::assertFalse($policy->folderAllowed('NewFolder', ['INBOX'], []));
        self::assertTrue($policy->folderAllowed('INBOX', ['INBOX', 'Private'], ['Private']));
        self::assertTrue($policy->folderAllowed('NewFolder', [], []));
        self::assertTrue($policy->folderAllowed('INBOX', [], ['Private']));
        self::assertFalse($policy->folderAllowed('Private', [], ['Private']));
    }

    public function testEffectiveScopesIntersection(): void
    {
        $policy = new GrantPolicy();
        $granted = ['mail.read', 'folders.read', 'mail.write', 'mail.send', 'folders.write', 'contacts.read', 'contacts.write'];
        $defaults = Config::fromArray([]);

        self::assertSame([], $policy->effectiveScopes($defaults, $granted));
        self::assertTrue($policy->canWrite($defaults, $granted));

        $readOnly = Config::fromArray(['roundcube_mcp_enabled' => true, 'roundcube_mcp_read_only' => true]);
        self::assertSame(
            ['mail.read', 'folders.read', 'contacts.read'],
            $policy->effectiveScopes($readOnly, $granted)
        );
        self::assertFalse($policy->canWrite($readOnly, $granted));

        $writable = Config::fromArray([
            'roundcube_mcp_enabled' => true,
            'roundcube_mcp_read_only' => false,
            'roundcube_mcp_allow_send' => false,
        ]);
        self::assertNotContains('mail.send', $policy->effectiveScopes($writable, $granted));
        self::assertTrue($policy->canWrite($writable, $granted));

        $full = Config::fromArray([
            'roundcube_mcp_enabled' => true,
            'roundcube_mcp_read_only' => false,
            'roundcube_mcp_allow_send' => true,
            'roundcube_mcp_allow_contacts' => false,
            'roundcube_mcp_allow_attachments' => true,
        ]);
        $effective = $policy->effectiveScopes($full, $granted);
        self::assertContains('mail.send', $effective);
        self::assertNotContains('contacts.read', $effective);
        self::assertNotContains('contacts.write', $effective);
    }
}
