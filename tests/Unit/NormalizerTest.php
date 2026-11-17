<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;

final class NormalizerTest extends TestCase
{
    public function testItTurnsObjectsIntoStrings(): void
    {
        self::assertSame(
            [
                'callable' => 'Closure',
                'object' => \stdClass::class,
                'list' => [1, 'a'],
            ],
            Normalizer::normalize([
                'callable' => static fn () => null,
                'object' => new \stdClass(),
                'list' => [1, 'a'],
            ]),
        );
    }

    public function testCompactDropsEmptyEntries(): void
    {
        self::assertSame([
            'type' => 'string',
            'enabled' => false,
        ], Normalizer::compact([
            'type' => 'string',
            'label' => null,
            'options' => [],
            'enabled' => false,
        ]));
    }

    public function testItStopsOnDeepStructures(): void
    {
        $deep = 'leaf';
        for ($i = 0; $i < 20; ++$i) {
            $deep = [$deep];
        }

        self::assertStringContainsString('…', (string) json_encode(Normalizer::normalize($deep), \JSON_UNESCAPED_UNICODE));
    }
}
