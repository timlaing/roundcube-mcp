<?php

/**
 * roundcube_mcp - MCP server plugin for Roundcube.
 *
 * Roundcube plugin entrypoint (roadmap R03). Initialises only what is safe in
 * every request: local configuration and the Composer autoloader. The MCP
 * endpoint is served by mcp.php; the settings UI hook arrives with R06.
 *
 * @license MIT
 */
class roundcube_mcp extends rcube_plugin
{
    /**
     * Plugin bootstrap.
     */
    public function init(): void
    {
        // Merge the plugin's config.inc.php over the global Roundcube config.
        $this->load_config();

        // Classes under src/ are PSR-4 autoloaded through Composer.
        $autoload = __DIR__ . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }
}
