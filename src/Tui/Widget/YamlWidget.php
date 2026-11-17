<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui\Widget;

use Rem42\SyliusTuiDebugger\Inspector\YamlDumper;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\Util\StringUtils;

/**
 * Displays nested data as wrapped, syntax-highlighted YAML.
 *
 * render() only lays the text out; colors are painted in postRender(),
 * cell by cell, so highlighting never interferes with wrapping.
 *
 * Sub-elements: ::key, ::bullet, ::constant, ::number
 */
final class YamlWidget extends AbstractWidget
{
    /**
     * @var list<string>
     */
    private array $source;

    /**
     * @var array<int, true> indexes of rendered lines that continue a wrapped line
     */
    private array $continuations = [];

    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        array $data,
        private readonly int $indent = 2
    ) {
        $this->source = array_map(StringUtils::stripControlBytes(...), YamlDumper::dump($data));
    }

    public function render(RenderContext $context): array
    {
        $width = $context->getColumns() - $this->indent;
        $this->continuations = [];

        if ($width < 4) {
            return [];
        }

        $pad = str_repeat(' ', $this->indent);
        $lines = [];

        foreach ($this->source as $line) {
            foreach (self::wrap($line, $width) as $i => $chunk) {
                if ($i > 0) {
                    $this->continuations[\count($lines)] = true;
                }
                $lines[] = $pad . $chunk;
            }
        }

        return $lines;
    }

    public function postRender(array $lines, RenderContext $context): array
    {
        foreach ($lines as $index => $line) {
            $lines[$index] = $this->highlight($line, isset($this->continuations[$index]));
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $line, int $width): array
    {
        if (AnsiUtils::visibleWidth($line) <= $width) {
            return [$line];
        }

        $indent = \strlen($line) - \strlen(ltrim($line, ' '));
        $hanging = str_repeat(' ', min($indent + 4, max(0, $width - 8)));

        $chunks = [];
        $current = '';
        $currentWidth = 0;

        foreach (AnsiUtils::walkCells($line) as $cell) {
            if ($currentWidth + $cell['width'] > $width) {
                $chunks[] = $current;
                $current = $hanging;
                $currentWidth = \strlen($hanging);
            }
            $current .= $cell['text'];
            $currentWidth += $cell['width'];
        }
        $chunks[] = $current;

        return $chunks;
    }

    private function highlight(string $line, bool $continuation): string
    {
        if ($continuation || trim($line) === '') {
            return $line;
        }

        if (! preg_match('/^(?<indent>\s*)(?<bullet>- )?(?:(?<key>[^\s:][^:]*?):(?=\s|$))?(?<value>.*)$/u', $line, $match)) {
            return $line;
        }

        // Column ranges to paint: [start, end, element]
        $ranges = [];
        $column = AnsiUtils::visibleWidth($match['indent']);

        if ($match['bullet'] !== '') {
            $ranges[] = [$column, $column + 2, 'bullet'];
            $column += 2;
        }

        if ($match['key'] !== '') {
            $keyWidth = AnsiUtils::visibleWidth($match['key']);
            $ranges[] = [$column, $column + $keyWidth, 'key'];
            $column += $keyWidth + 1;
        }

        $value = trim($match['value']);
        $element = match (true) {
            \in_array($value, ['~', 'true', 'false', '[]'], true) => 'constant',
            is_numeric($value) => 'number',
            default => null,
        };
        if ($element !== null) {
            $leading = \strlen($match['value']) - \strlen(ltrim($match['value']));
            $ranges[] = [$column + $leading, \PHP_INT_MAX, $element];
        }

        if ($ranges === []) {
            return $line;
        }

        // Group consecutive cells sharing the same element, then style each run
        $result = '';
        $run = '';
        $active = null;

        foreach (AnsiUtils::walkCells($line) as $cell) {
            $element = $active;
            if ($cell['width'] > 0) {
                $element = null;
                foreach ($ranges as [$start, $end, $name]) {
                    if ($cell['col'] >= $start && $cell['col'] < $end) {
                        $element = $name;
                        break;
                    }
                }
            }

            if ($element !== $active) {
                $result .= $this->paint($active, $run);
                $run = '';
                $active = $element;
            }

            $run .= $cell['text'];
        }

        return $result . $this->paint($active, $run);
    }

    private function paint(?string $element, string $text): string
    {
        return $element === null ? $text : $this->applyElement($element, $text);
    }
}
