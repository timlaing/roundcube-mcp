<?php

declare(strict_types=1);

namespace RoundcubeMcp\Settings;

use RoundcubeMcp\Audit\Activity;
use RoundcubeMcp\Auth\Credentials;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;

/**
 * Native Roundcube settings page: consent, connected apps, revocation,
 * credential enrolment and metadata-only activity (roadmap R06).
 *
 * All browser actions are CSRF-protected by Roundcube's request token and
 * scoped to the authenticated Roundcube user id only. Output is escaped.
 */
final class SettingsController
{
    public function __construct(
        private readonly Repository $repository,
        private readonly Credentials $credentials,
        private readonly Activity $activity,
        private readonly Config $config,
    ) {
    }

    /**
     * Render the settings section as escaped HTML.
     */
    public function render(string $userId, string $csrfToken): string
    {
        if ($userId === '') {
            return '';
        }

        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $grants = $this->repository->getGrants($userId);
        $activity = $this->activity->recent($userId);
        $hasCredential = $this->credentials->hasCredential($userId);

        $status = 'AI access is disabled by the administrator.';
        if ($this->config->enabled()) {
            $status = $this->config->readOnly()
                ? 'AI access is enabled (read-only).'
                : 'AI access is enabled.';
        }

        $html = '<div class="roundcube-mcp-settings">';
        $html .= '<p>' . $status . '</p>';
        $html .= '<p>' . ($hasCredential
            ? 'Backend credential is enrolled.'
            : 'No backend credential enrolled.') . '</p>';

        $html .= '<form method="post">'
            . '<input type="hidden" name="_token" value="' . $esc($csrfToken) . '">';
        $html .= '<button type="submit" name="rcmcp_action" value="enroll">Enroll backend credential</button> ';
        $html .= '<button type="submit" name="rcmcp_action" value="revoke_all">Revoke all apps</button>';
        $html .= '</form>';

        $html .= '<h3>Connected apps</h3>';
        if ($grants === []) {
            $html .= '<p>No connected apps.</p>';
        } else {
            $html .= '<ul>';
            foreach ($grants as $grant) {
                $client = $esc($grant['client_id']);
                $html .= '<li>' . $client . ' (' . $esc($grant['scopes']) . ')';
                $html .= '<form method="post" style="display:inline">'
                    . '<input type="hidden" name="_token" value="' . $esc($csrfToken) . '">'
                    . '<input type="hidden" name="client_id" value="' . $client . '">'
                    . '<button type="submit" name="rcmcp_action" value="revoke">Revoke</button>'
                    . '</form></li>';
            }
            $html .= '</ul>';
        }

        $html .= '<h3>Recent activity</h3>';
        if ($activity === []) {
            $html .= '<p>No activity.</p>';
        } else {
            $html .= '<ul>';
            foreach ($activity as $event) {
                $html .= '<li>' . $esc($event['created_at']) . ' — '
                    . $esc($event['action']) . ' (' . $esc($event['outcome']) . ')</li>';
            }
            $html .= '</ul>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Handle a settings POST action. Returns true on success.
     *
     * @param array<string, mixed> $post
     */
    public function handle(array $post, string $userId, string $csrfToken): bool
    {
        if (
            $userId === '' || !isset($post['_token']) || !is_string($post['_token'])
            || !hash_equals($csrfToken, $post['_token'])
        ) {
            return false;
        }

        $action = $post['rcmcp_action'] ?? null;
        if (!is_string($action)) {
            return false;
        }

        $handled = false;

        switch ($action) {
            case 'revoke':
                $clientId = $post['client_id'] ?? null;
                if (is_string($clientId) && $clientId !== '') {
                    $this->repository->revokeAccess($userId, $clientId);
                    $this->activity->record($userId, 'revoke', 'ok', $clientId);
                    $handled = true;
                }
                break;

            case 'revoke_all':
                $this->repository->revokeAccess($userId);
                // Disconnecting all apps also retires the enrolled backend
                // credential so no stale mailbox password remains usable.
                $this->credentials->revoke($userId);
                $this->activity->record($userId, 'revoke', 'ok');
                $handled = true;
                break;

            case 'enroll':
                $backendUser = $post['backend_user'] ?? null;
                $secret = $post['backend_secret'] ?? null;
                if (
                    is_string($backendUser) && is_string($secret)
                    && $backendUser !== '' && $secret !== ''
                ) {
                    $this->credentials->store($userId, $backendUser, $secret);
                    $this->activity->record($userId, 'credential', 'ok');
                    $handled = true;
                }
                break;

            default:
                $handled = false;
                break;
        }

        return $handled;
    }

    /**
     * Record an explicit consent decision for a client with selected scopes.
     *
     * @param list<string> $scopes
     */
    public function approveConsent(string $userId, string $clientId, array $scopes, GrantPolicy $policy): bool
    {
        if ($userId === '' || $clientId === '') {
            return false;
        }

        $allowed = [];
        foreach ($scopes as $scope) {
            if ($policy->scopeKnown($scope)) {
                $allowed[] = $scope;
            }
        }

        if ($allowed === []) {
            return false;
        }

        $this->repository->createGrant($userId, $clientId, $allowed);
        $this->activity->record($userId, 'consent', 'ok', $clientId);

        return true;
    }
}
