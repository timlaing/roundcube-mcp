<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RoundcubeMcp\Config;

/**
 * Central scope, folder and account policy enforcement (roadmap R05).
 *
 * Effective permission is the intersection of administrator enablement, user
 * enablement, per-app grant, current allowed folders, backend permissions and
 * operation safety limits. Unknown scopes deny.
 */
final class GrantPolicy
{
    /**
     * @param list<string> $grantedScopes Scopes stored on the grant.
     * @param list<string> $requestedScopes Scopes required for the operation.
     */
    public function scopesGranted(array $grantedScopes, array $requestedScopes): bool
    {
        foreach ($requestedScopes as $scope) {
            if (!in_array($scope, $grantedScopes, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Known supported scopes. Unknown scopes deny.
     */
    /**
     * @return list<string>
     */
    public static function knownScopes(): array
    {
        return [
            'mail.read', 'folders.read', 'mail.write', 'mail.send',
            'folders.write', 'contacts.read', 'contacts.write',
        ];
    }

    public function scopeKnown(string $scope): bool
    {
        return in_array($scope, self::knownScopes(), true);
    }

    /**
     * Folder access: explicit allowlist, with hidden/excluded taking precedence.
     *
     * @param list<string> $allowed  Allowed folder ids.
     * @param list<string> $hidden   Hidden/excluded folder ids (take precedence).
     */
    public function folderAllowed(string $folderId, array $allowed, array $hidden): bool
    {
        if ($folderId === '') {
            return false;
        }

        if (in_array($folderId, $hidden, true)) {
            return false;
        }

        // New folders are not automatically allowed.
        return in_array($folderId, $allowed, true);
    }

    /**
     * Resolve effective scopes given admin/user enablement and read-only mode.
     *
     * @param list<string> $granted
     * @return list<string>
     */
    public function effectiveScopes(Config $config, array $granted): array
    {
        if (!$config->enabled()) {
            return [];
        }

        if ($config->readOnly()) {
            // Strip all write/send scopes when globally read-only.
            $granted = array_values(array_filter(
                $granted,
                static fn (string $s): bool => !in_array(
                    $s,
                    ['mail.write', 'mail.send', 'folders.write', 'contacts.write'],
                    true
                )
            ));
        }

        if (!$config->allowSend()) {
            $granted = array_values(array_filter(
                $granted,
                static fn (string $s): bool => $s !== 'mail.send'
            ));
        }

        if (!$config->allowContacts()) {
            $granted = array_values(array_filter(
                $granted,
                static fn (string $s): bool => !in_array($s, ['contacts.read', 'contacts.write'], true)
            ));
        }

        if (!$config->allowAttachments()) {
            // Attachment access is governed by mail.read plus separate enablement;
            // no separate scope, so nothing to strip here.
        }

        return $granted;
    }

    /**
     * Whether a write operation is permitted given current config and scopes.
     *
     * @param list<string> $scopes
     */
    public function canWrite(Config $config, array $scopes): bool
    {
        if ($config->readOnly()) {
            return false;
        }

        return $this->scopesGranted($scopes, ['mail.write']);
    }
}
