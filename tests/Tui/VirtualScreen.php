<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Tui;

use Symfony\Component\Tui\Terminal\ScreenBuffer;
use Symfony\Component\Tui\Terminal\VirtualTerminal;
use Symfony\Component\Tui\Tui;

/**
 * Drives a Tui on a virtual terminal and returns what a user would see.
 */
final class VirtualScreen
{
    public const string UP = "\x1b[A";

    public const string DOWN = "\x1b[B";

    public const string RIGHT = "\x1b[C";

    public const string LEFT = "\x1b[D";

    public const string ENTER = "\r";

    public const string ESCAPE = "\x1b";

    public const string BACKSPACE = "\x7f";

    public readonly VirtualTerminal $terminal;

    private readonly ScreenBuffer $buffer;

    private ?Tui $tui = null;

    public function __construct(int $columns = 100, int $rows = 26)
    {
        $this->terminal = new VirtualTerminal($columns, $rows);
        $this->buffer = new ScreenBuffer($columns, $rows);
    }

    public function start(Tui $tui): string
    {
        $this->tui = $tui;
        $tui->start();

        return $this->screen();
    }

    public function press(string ...$keys): string
    {
        foreach ($keys as $key) {
            $this->tui?->handleInput($key);
        }

        return $this->screen();
    }

    public function screen(): string
    {
        $this->tui?->processRender();
        $this->buffer->write($this->terminal->consumeOutput());

        return $this->buffer->getScreen();
    }

    public function stop(): void
    {
        $this->tui?->stop();
    }
}
