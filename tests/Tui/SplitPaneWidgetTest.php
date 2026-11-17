<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Tui;

use PHPUnit\Framework\TestCase;
use Rem42\SyliusTuiDebugger\Tui\Widget\SplitPaneWidget;
use Symfony\Component\Tui\Tui;
use Symfony\Component\Tui\Widget\TextWidget;

final class SplitPaneWidgetTest extends TestCase
{
    public function testItRendersBothPanesSideBySide(): void
    {
        $screen = new VirtualScreen(40, 4);
        $tui = new Tui(terminal: $screen->terminal);
        $tui->add(new SplitPaneWidget(new TextWidget("left 1\nleft 2"), new TextWidget('right'), 0.5));

        $lines = explode("\n", $screen->start($tui));
        $screen->stop();

        self::assertSame('left 1              │right', rtrim($lines[0]));
        self::assertSame('left 2              │', rtrim($lines[1]));
    }

    public function testWideCharactersAndColorsDoNotOverflowTheirPane(): void
    {
        $screen = new VirtualScreen(20, 2);
        $tui = new Tui(terminal: $screen->terminal);
        $tui->add(new SplitPaneWidget(new TextWidget("\x1b[31m日本語のテキスト\x1b[0m", truncate: true), new TextWidget('R'), 0.5, 1));

        $line = explode("\n", $screen->start($tui))[0];
        $screen->stop();

        self::assertSame(10, mb_strpos($line, '│') > 0 ? mb_strwidth(mb_substr($line, 0, mb_strpos($line, '│'))) : -1);
        self::assertStringEndsWith('│R', rtrim($line));
    }

    public function testItSwapsTheRightPane(): void
    {
        $screen = new VirtualScreen(30, 2);
        $tui = new Tui(terminal: $screen->terminal);
        $split = new SplitPaneWidget(new TextWidget('L'), new TextWidget('before'), 0.5);
        $tui->add($split);
        $screen->start($tui);

        $split->setRight(new TextWidget('after'));
        $tui->requestRender();
        $output = $screen->screen();
        $screen->stop();

        self::assertStringContainsString('│after', $output);
        self::assertStringNotContainsString('before', $output);
    }
}
