<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Config;

/**
 * Native Roundcube IMAP drafts and SMTP adapter (R09).
 *
 * Drafts are saved to the configured Drafts mailbox via rcube_imap::save_message()
 * so they remain editable in Roundcube. Sending uses the configured Roundcube
 * identity and SMTP only after policy checks in DraftService.
 */
final class NativeDraftBackend implements DraftBackend
{
    public function __construct(private readonly Config $config)
    {
    }

    public function saveDraft(array $draft): ?array
    {
        $folder = $this->draftsFolder();
        $headers = $this->buildHeaders($draft);
        $body = (string) ($draft['text'] ?? '');

        $uid = $this->storage()->save_message($folder, $body, $headers, false, [], null, false);
        if ($uid === false) {
            return null;
        }

        return ['id' => $this->makeRef($folder, $uid)];
    }

    public function getDraft(string $draftId): ?array
    {
        $ref = $this->parseRef($draftId);
        if ($ref === null) {
            return null;
        }

        $raw = $this->storage()->get_raw_body($ref['uid']);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $headers = [];
        $body = '';
        $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
        if (is_array($parts)) {
            $headerBlock = $parts[0];
            $body = $parts[1] ?? '';
            foreach (explode("\n", str_replace("\r\n", "\n", $headerBlock)) as $line) {
                $colon = strpos($line, ':');
                if ($colon !== false) {
                    $headers[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                }
            }
        }

        return [
            'id' => $draftId,
            'to' => $headers['to'] ?? '',
            'subject' => $headers['subject'] ?? '',
            'text' => $body,
        ];
    }

    public function updateDraft(string $draftId, array $draft): ?array
    {
        $existing = $this->getDraft($draftId);
        if ($existing === null) {
            return null;
        }

        $merged = array_merge($existing, $draft);
        $saved = $this->saveDraft($merged);
        if ($saved === null) {
            return null;
        }

        $ref = $this->parseRef($draftId);
        if ($ref !== null) {
            $this->storage()->move_message((string) $ref['uid'], 'Trash', $ref['folder']);
        }

        return $saved;
    }

    public function sendDraft(string $draftId): bool
    {
        $draft = $this->getDraft($draftId);
        if ($draft === null) {
            return false;
        }

        $to = trim((string) ($draft['to'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $rcmail = \rcmail::get_instance();
        $identity = $rcmail->user->get_identity() ?? null;
        if (!is_object($identity) || !isset($identity->email) || !is_string($identity->email)) {
            return false;
        }

        $from = $identity->email;
        $rcmail->smtp_init(true);
        $sent = $rcmail->smtp->send_mail(
            $from,
            [$to],
            [
                'From' => $from,
                'To' => $to,
                'Subject' => (string) ($draft['subject'] ?? ''),
            ],
            (string) ($draft['text'] ?? '')
        );
        $rcmail->smtp->disconnect();

        if ($sent) {
            $ref = $this->parseRef($draftId);
            if ($ref !== null) {
                $this->storage()->move_message((string) $ref['uid'], 'Trash', $ref['folder']);
            }
        }

        return (bool) $sent;
    }

    /**
     * @param array<string, mixed> $draft
     */
    private function buildHeaders(array $draft): string
    {
        $to = (string) ($draft['to'] ?? '');
        $subject = (string) ($draft['subject'] ?? '');
        $headers = "To: {$to}\r\nSubject: {$subject}\r\n";

        if (isset($draft['in_reply_to']) && is_string($draft['in_reply_to'])) {
            $headers .= 'In-Reply-To: ' . str_replace(["\r", "\n"], '', $draft['in_reply_to']) . "\r\n";
        }
        if (isset($draft['forward_of']) && is_string($draft['forward_of'])) {
            $headers .= 'X-Forwarded-Of: ' . str_replace(["\r", "\n"], '', $draft['forward_of']) . "\r\n";
        }

        return $headers . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    }

    private function draftsFolder(): string
    {
        return $this->config->stringValue('drafts_folder', 'Drafts');
    }

    private function makeRef(string $folder, int $uid): string
    {
        return rtrim(strtr(base64_encode($folder), '+/', '-_'), '=') . ':1:' . $uid;
    }

    /**
     * @return array{folder: string, uid: int}|null
     */
    private function parseRef(string $draftId): ?array
    {
        $parts = explode(':', $draftId);
        if (count($parts) !== 3 || $parts[2] === '' || ctype_digit($parts[2]) === false) {
            return null;
        }

        $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return is_string($folder) && $folder !== '' ? ['folder' => $folder, 'uid' => (int) $parts[2]] : null;
    }

    private function storage(): \rcube_imap
    {
        return \rcmail::get_instance()->get_storage();
    }
}
