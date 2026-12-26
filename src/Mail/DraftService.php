<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;

/**
 * Draft, reply, forward and controlled-send operations (roadmap R09).
 *
 * Drafts are stored in the configured IMAP Drafts mailbox via the native
 * backend. Sending requires explicit mail.send scope, admin allow_send, and an
 * atomic per-user hourly cap; no sending occurs during draft creation.
 */
final class DraftService
{
    public function __construct(
        private readonly DraftBackend $backend,
        private readonly GrantPolicy $policy,
        private readonly Config $config,
    ) {
    }

    /**
     * @param list<string> $scopes
     * @param array<string, mixed> $input
     * @return array{id: string}|null
     */
    public function createDraft(array $input, array $scopes): ?array
    {
        if (!$this->policy->scopesGranted($scopes, ['mail.write'])) {
            return null;
        }

        $draft = $this->sanitizeDraft($input);
        if ($draft === null) {
            return null;
        }

        return $this->backend->saveDraft($draft);
    }

    /**
     * @param list<string> $scopes
     * @param array<string, mixed> $input
     * @return array{id: string}|null
     */
    public function updateDraft(string $draftId, array $input, array $scopes): ?array
    {
        if ($draftId === '' || !$this->policy->scopesGranted($scopes, ['mail.write'])) {
            return null;
        }

        $draft = $this->sanitizeDraft($input);
        if ($draft === null) {
            return null;
        }

        return $this->backend->updateDraft($draftId, $draft);
    }

    /**
     * @param list<string> $scopes
     * @return array{id: string}|null
     */
    public function replyDraft(string $messageId, string $text, array $scopes, bool $replyAll = false): ?array
    {
        if ($messageId === '' || !$this->policy->scopesGranted($scopes, ['mail.write', 'mail.read'])) {
            return null;
        }

        return $this->backend->saveDraft([
            'in_reply_to' => $messageId,
            'reply_all' => $replyAll,
            'text' => mb_substr($text, 0, 262144),
        ]);
    }

    /**
     * @param list<string> $scopes
     * @return array{id: string}|null
     */
    public function forwardDraft(string $messageId, string $to, string $text, array $scopes): ?array
    {
        if ($messageId === '' || !$this->policy->scopesGranted($scopes, ['mail.write', 'mail.read'])) {
            return null;
        }

        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $this->backend->saveDraft([
            'forward_of' => $messageId,
            'to' => $to,
            'text' => mb_substr($text, 0, 262144),
        ]);
    }

    /**
     * Submit an existing draft. Requires explicit send permission and hourly cap.
     *
     * @param list<string> $scopes
     * @param callable(int): bool $rateLimiter Returns true when the send is allowed.
     */
    public function sendDraft(string $draftId, array $scopes, callable $rateLimiter): bool
    {
        if (
            $draftId === ''
            || $this->config->readOnly()
            || !$this->config->allowSend()
            || !$this->policy->scopesGranted($scopes, ['mail.write', 'mail.send'])
        ) {
            return false;
        }

        $draft = $this->backend->getDraft($draftId);
        if ($draft === null) {
            return false;
        }

        if (!$rateLimiter($this->config->sendLimitPerHour())) {
            return false;
        }

        return $this->backend->sendDraft($draftId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    private function sanitizeDraft(array $input): ?array
    {
        $to = isset($input['to']) && is_string($input['to']) ? trim($input['to']) : '';
        $subject = isset($input['subject']) && is_string($input['subject']) ? trim($input['subject']) : '';
        $text = isset($input['text']) && is_string($input['text']) ? $input['text'] : '';

        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        foreach ([$to, $subject] as $value) {
            if (preg_match('/[\r\n]/', $value) === 1) {
                return null;
            }
        }

        return [
            'to' => mb_substr($to, 0, 254),
            'subject' => mb_substr($subject, 0, 255),
            'text' => mb_substr($text, 0, 262144),
        ];
    }
}
