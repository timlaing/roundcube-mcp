<?php

/**
 * roundcube_mcp - MCP server plugin for Roundcube.
 *
 * Roundcube plugin entrypoint. Initialises config, Composer autoloading, and
 * (when enabled) the native settings section. The MCP endpoint is served by
 * mcp.php.
 *
 * @license MIT
 */
class roundcube_mcp extends rcube_plugin // NOSONAR - Roundcube plugin convention
{
    /** @var bool */
    public $noajax = true; // NOSONAR - upstream property
    /** @var bool */
    public $noframe = true; // NOSONAR - upstream property

    public function init(): void
    {
        $this->load_config();

        $autoload = __DIR__ . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }

        $config = new \RoundcubeMcp\Config(
            static fn (string $key): mixed => rcmail::get_instance()->config->get($key)
        );

        if (!$config->enabled()) {
            return;
        }

        if (rcmail::get_instance()->task === 'settings') {
            $this->add_texts('localization/', ['roundcube_mcp']);
            $this->add_hook('settings_actions', [$this, 'settingsActions']);
            $this->register_action('plugin.roundcube_mcp', [$this, 'settingsPage']);
        }
    }

    /**
     * Register the native settings tab.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function settingsActions(array $args): array
    {
        $args['actions'][] = [
            'action' => 'plugin.roundcube_mcp',
            'class' => 'roundcube-mcp',
            'label' => 'roundcube_mcp',
            'title' => 'roundcube_mcp',
            'domain' => 'roundcube_mcp',
        ];

        return $args;
    }

    /**
     * Render/handle the native settings page.
     */
    public function settingsPage(): void
    {
        $rcmail = rcmail::get_instance();
        $userId = (string) ($rcmail->user->ID ?? '');

        if ($userId === '') {
            return;
        }

        $config = new \RoundcubeMcp\Config(
            static fn (string $key): mixed => $rcmail->config->get($key)
        );
        $repository = new \RoundcubeMcp\Storage\Repository();
        $credentials = new \RoundcubeMcp\Auth\Credentials($repository, $config);
        $activity = new \RoundcubeMcp\Audit\Activity($repository);
        $controller = new \RoundcubeMcp\Settings\SettingsController(
            $repository,
            $credentials,
            $activity,
            $config
        );

        $token = (string) $rcmail->get_request_token();

        if (isset($_POST['rcmcp_action'])) {
            $controller->handle($_POST, $userId, $token);
        }

        $this->register_handler('plugin.body', static fn (): string => $controller->render($userId, $token));
        $rcmail->output->set_pagetitle('AI (MCP) access');
        $rcmail->output->send('plugin');
    }
}
