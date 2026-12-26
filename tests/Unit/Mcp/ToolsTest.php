<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mcp;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Mcp\Tools;

final class ToolsTest extends TestCase
{
    public function testAllTwentySixDefinitionsAreUniqueAndValidated(): void
    {
        $definitions = Tools::allDefinitions();
        $names = array_column($definitions, 'name');

        self::assertCount(26, $definitions);
        self::assertSame($names, array_values(array_unique($names)));

        foreach ($definitions as $definition) {
            self::assertArrayHasKey('inputSchema', $definition);
            self::assertArrayHasKey('scope', $definition);
        }

        Tools::validateCall('list_folders', []);
        Tools::validateCall('get_message', ['message_id' => 'SU5CT1g=:1:1']);

        $this->expectException(InvalidArgumentException::class);
        Tools::validateCall('unknown_tool', []);
    }
}
