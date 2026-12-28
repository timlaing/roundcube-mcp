#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Native adapter probe (roadmap R07/R11/R14).
 *
 * Runs in the synthetic Roundcube CLI context with a fixture user, exercising
 * the native backend adapters without a browser session. Never touches real
 * mail.
 */
define('INSTALL_PATH', getenv('RC_ROOT') ?: '/var/www/html/');
require_once INSTALL_PATH . 'program/include/clisetup.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Contacts\ContactService;
use RoundcubeMcp\Contacts\NativeContactBackend;
use RoundcubeMcp\Mail\FolderService;
use RoundcubeMcp\Mail\MailService;
use RoundcubeMcp\Mail\NativeMailBackend;
use RoundcubeMcp\Mail\NativeMutationBackend;

/** @var rcmail $rcmail */
$rcmail = rcmail::get_instance();
$config = Config::fromArray([]);
$policy = new GrantPolicy();

$results = [];
$run = static function (string $name, callable $check) use (&$results): void {
    try {
        $results[$name] = ['ok' => (bool) $check()];
    } catch (Throwable $e) {
        $results[$name] = ['ok' => false, 'error' => $e->getMessage()];
    }
};

$run('login', static fn (): bool => $rcmail->login('alice@example.test', 'alice-pw', 'greenmail:3143'));

$native = new NativeMailBackend();
$folders = new FolderService($native, $policy);
$mail = new MailService($native, $policy);
$allowed = ['INBOX'];

$run('list_folders', static function () use (&$results, $folders, $allowed, $native): bool {
    $list = $folders->listFolders($allowed, []);
    if (count($list) !== 1 || $list[0]['id'] !== 'INBOX') {
        $results['raw_folders'] = ['ok' => false, 'folders' => $native->listFolders()];

        return false;
    }

    return true;
});

$run('list_messages', static function () use ($mail, $allowed): bool {
    $messages = $mail->listMessages('INBOX', $allowed, [], 5);

    return count($messages) > 0 && isset($messages[0]['id']);
});

$run('get_message', static function () use (&$results, $mail, $allowed): bool {
    $messages = $mail->listMessages('INBOX', $allowed, [], 1);
    if ($messages === []) {
        return false;
    }
    $message = $mail->getMessage($messages[0]['id'], $allowed, []);
    $results['get_message_detail'] = ['ok' => is_array($message), 'keys' => is_array($message) ? array_keys($message) : []];

    return is_array($message) && isset($message['subject']);
});

$run('no_seen_change', static function (): bool {
    return \rcmail::get_instance()->get_storage()->count('INBOX', 'UNSEEN') === 5;
});

$run('attachments', static function () use (&$results, $mail, $allowed, $config, $policy): bool {
    $messages = $mail->listMessages('INBOX', $allowed, [], 10);
    $service = new \RoundcubeMcp\Mail\AttachmentService(
        new \RoundcubeMcp\Mail\NativeAttachmentBackend(),
        $policy,
        Config::fromArray(['roundcube_mcp_allow_attachments' => true])
    );
    $count = 0;
    foreach ($messages as $message) {
        $list = $service->listAttachments($message['id'], ['mail.read'], $allowed, []);
        $count += count($list);
    }
    $results['attachments_detail'] = ['ok' => true, 'count' => $count];

    return true;
});

$run('contacts', static function () use ($config, $policy): bool {
    $service = new ContactService(new NativeContactBackend(), $policy);
    $saved = $service->saveContact(null, ['name' => 'Probe', 'email' => 'probe@example.test'], ['contacts.write']);

    return is_array($saved) && isset($saved['id']);
});

echo json_encode($results, JSON_PRETTY_PRINT), PHP_EOL;

foreach ($results as $result) {
    if (empty($result['ok'])) {
        exit(1);
    }
}

exit(0);
