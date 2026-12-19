<?php

/**
 * roundcube_mcp - MCP server plugin for Roundcube.
 *
 * Roundcube plugin entrypoint. Scaffold only (roadmap R00): no hooks are
 * registered and no routes are exposed until R03 validates the architecture
 * and R04 implements the MCP transport.
 *
 * @license MIT
 */
class roundcube_mcp extends rcube_plugin
{
    /**
     * Plugin bootstrap.
     *
     * R03 wires the settings hook and request routing; R04 adds the MCP
     * transport. Until then the plugin registers nothing and stays inert.
     */
    public function init(): void
    {
        // Intentionally empty in the scaffold.
    }
}
