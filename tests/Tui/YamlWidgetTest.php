<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Tui;

use PHPUnit\Framework\TestCase;
use Rem42\SyliusTuiDebugger\Tui\Widget\YamlWidget;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Style\StyleSheet;
use Symfony\Component\Tui\Tui;

final class YamlWidgetTest extends TestCase
{
    public function testLongValuesWrapWithAHangingIndent(): void
    {
        $screen = new VirtualScreen(30, 5);
        $tui = new Tui(terminal: $screen->terminal);
        $tui->add(new YamlWidget([
            'template' => '@SyliusAdmin/product/form/sections/general.html.twig',
        ]));

        $lines = array_map(rtrim(...), explode("\n", $screen->start($tui)));
        $screen->stop();

        self::assertSame('  template: @SyliusAdmin/produ', $lines[0]);
        self::assertSame('      ct/form/sections/general', $lines[1]);
        self::assertSame('      .html.twig', $lines[2]);
    }

    public function testKeysAndConstantsAreHighlighted(): void
    {
        $screen = new VirtualScreen(40, 3);
        $tui = new Tui(
            styleSheet: new StyleSheet([
                YamlWidget::class . '::key' => new Style(color: 'blue'),
                YamlWidget::class . '::constant' => new Style(color: 'magenta'),
            ]),
            terminal: $screen->terminal,
        );
        $tui->add(new YamlWidget([
            'enabled' => false,
            'label' => 'enabled: no',
        ]));
        $tui->start();
        $tui->processRender();
        $output = $screen->terminal->consumeOutput();
        $tui->stop();

        $blue = new Style(color: 'blue')->apply('enabled');
        self::assertStringContainsString($blue, $output);
        self::assertStringContainsString(new Style(color: 'magenta')->apply('false'), $output);
        // A key-like text inside a value is left alone
        self::assertStringContainsString(': enabled: no', preg_replace('/\x1b\[[0-9;:]*m/', '', $output) ?? '');
        self::assertSame(1, substr_count($output, $blue));
    }
}
