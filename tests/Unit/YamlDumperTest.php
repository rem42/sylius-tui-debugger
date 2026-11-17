<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rem42\SyliusTuiDebugger\Inspector\YamlDumper;

final class YamlDumperTest extends TestCase
{
    public function testItDumpsNestedMapsAndLists(): void
    {
        $lines = YamlDumper::dump([
            'driver' => 'doctrine/orm',
            'sortable' => true,
            'empty' => [],
            'limits' => [10, 25],
            'fields' => [[
                'name' => 'title',
                'position' => 1,
            ]],
            'path' => null,
            'label' => '',
        ]);

        self::assertSame([
            'driver: doctrine/orm',
            'sortable: true',
            'empty: []',
            'limits:',
            '  - 10',
            '  - 25',
            'fields:',
            '  - name: title',
            '    position: 1',
            'path: ~',
            "label: ''",
        ], $lines);
    }

    public function testItKeepsEveryValueOnOneLine(): void
    {
        self::assertSame(['condition: a b'], YamlDumper::dump([
            'condition' => "a\nb",
        ]));
    }

    public function testAnEmptyArrayIsATilde(): void
    {
        self::assertSame(['    ~'], YamlDumper::dump([], 4));
    }
}
