<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui\Widget;

use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Input\Key;
use Symfony\Component\Tui\Input\Keybindings;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\CollapsibleWidget;
use Symfony\Component\Tui\Widget\ParentInterface;
use Symfony\Component\Tui\Widget\Util\StringUtils;

/**
 * Details of one item: a title and a scrollable stack of collapsible blocks.
 *
 * Sub-elements: ::title, ::badge, ::hint
 */
final class DetailPaneWidget extends AbstractWidget implements ParentInterface
{
    private const int UNBOUNDED_ROWS = 100_000;

    private ?InspectableItem $item = null;

    /**
     * @var list<CollapsibleWidget>
     */
    private array $blocks = [];

    private int $scroll = 0;

    private int $viewportRows = 10;

    private ?int $lastFocusedBlock = null;

    /**
     * @var (\Closure(): void)|null
     */
    private ?\Closure $onLeave = null;

    /**
     * @return $this
     */
    public function setItem(?InspectableItem $item): static
    {
        if ($item === $this->item) {
            return $this;
        }

        foreach ($this->blocks as $block) {
            $this->detachChild($block);
        }

        $this->item = $item;
        $this->blocks = [];
        $this->scroll = 0;
        $this->lastFocusedBlock = null;

        foreach ($item->sections ?? [] as $section) {
            $block = new CollapsibleWidget(
                StringUtils::stripControlBytes($section->summary()),
                new YamlWidget($section->data),
                $section->expanded,
                collapsedSymbol: '▸',
                expandedSymbol: '▾',
            );
            $block->setKeybindings(new Keybindings([
                'previous' => [Key::UP],
                'next' => [Key::DOWN],
                'scroll_up' => [Key::PAGE_UP],
                'scroll_down' => [Key::PAGE_DOWN],
                'back' => [Key::ESCAPE],
            ]));
            $block->setKeybindingLabels([
                'toggle' => 'Fold/Unfold',
                'previous' => 'Previous',
                'next' => 'Next',
                'scroll_down' => 'Scroll',
                'back' => 'List',
            ]);
            $index = \count($this->blocks);
            $block->onInput(fn (string $data): bool => $this->handleBlockInput($index, $data));

            $this->blocks[] = $block;
            $this->attachChild($block);
        }

        $this->invalidate();

        return $this;
    }

    public function getItem(): ?InspectableItem
    {
        return $this->item;
    }

    public function getFocusTarget(): ?CollapsibleWidget
    {
        return $this->blocks[0] ?? null;
    }

    /**
     * @param callable(): void $callback called when the user goes back to the index
     *
     * @return $this
     */
    public function onLeave(callable $callback): static
    {
        $this->onLeave = $callback(...);

        return $this;
    }

    public function all(): array
    {
        return $this->blocks;
    }

    public function render(RenderContext $context): array
    {
        $widgetContext = $this->getContext();
        $columns = $context->getColumns();
        $rows = $context->getRows();

        if ($widgetContext === null || $columns <= 2 || $rows <= 0) {
            return [];
        }

        if ($this->item === null) {
            return [$this->applyElement('hint', ' Nothing selected')];
        }

        $title = ' ' . $this->applyElement('title', StringUtils::stripControlBytes($this->item->label));
        if ($this->item->badge !== null) {
            $title .= ' ' . $this->applyElement('badge', ' ' . StringUtils::stripControlBytes($this->item->badge) . ' ');
        }
        $header = [AnsiUtils::truncateToWidth($title, $columns, '…'), ''];

        $this->viewportRows = max(1, $rows - \count($header));
        $blockContext = $context->withSize($columns - 1, self::UNBOUNDED_ROWS);

        $body = [];
        $focusedBlock = null;
        $focusStart = $focusEnd = 0;

        foreach ($this->blocks as $index => $block) {
            $lines = $widgetContext->renderWidget($block, $blockContext);
            if ($block->isFocused()) {
                $focusedBlock = $index;
                $focusStart = \count($body);
                $focusEnd = $focusStart + \count($lines);
            }
            foreach ($lines as $line) {
                $body[] = ' ' . $line;
            }
        }

        // Follow the focus only when it moves, so manual scrolling is not undone
        if ($focusedBlock !== null && $focusedBlock !== $this->lastFocusedBlock) {
            if ($focusEnd > $this->scroll + $this->viewportRows) {
                $this->scroll = $focusEnd - $this->viewportRows;
            }
            if ($focusStart < $this->scroll) {
                $this->scroll = $focusStart;
            }
        }
        $this->lastFocusedBlock = $focusedBlock;

        $maxScroll = max(0, \count($body) - $this->viewportRows);
        $this->scroll = max(0, min($this->scroll, $maxScroll));

        $visible = \array_slice($body, $this->scroll, $this->viewportRows);

        if ($this->scroll > 0) {
            $visible[0] = $this->applyElement('hint', \sprintf(' ↑ %d more lines', $this->scroll));
        }
        if ($this->scroll < $maxScroll) {
            $visible[\count($visible) - 1] = $this->applyElement('hint', \sprintf(' ↓ %d more lines (Page Down)', $maxScroll - $this->scroll));
        }

        return [...$header, ...$visible];
    }

    private function handleBlockInput(int $index, string $data): bool
    {
        $block = $this->blocks[$index] ?? null;
        if ($block === null) {
            return false;
        }

        $keybindings = $block->getKeybindings();

        if ($keybindings->matches($data, 'previous')) {
            $this->focusBlock($index - 1);

            return true;
        }

        if ($keybindings->matches($data, 'next')) {
            $this->focusBlock($index + 1);

            return true;
        }

        if ($keybindings->matches($data, 'scroll_up') || $keybindings->matches($data, 'scroll_down')) {
            $step = max(1, $this->viewportRows - 2);
            $this->scroll = max(0, $this->scroll + ($keybindings->matches($data, 'scroll_up') ? -$step : $step));
            // Manual scrolling wins over following the focus, even if no frame was drawn in between
            $this->lastFocusedBlock = $index;
            $this->invalidate();

            return true;
        }

        // Left folds an open block, and leaves the pane from a folded one
        if ($keybindings->matches($data, 'back') || ($keybindings->matches($data, 'collapse') && ! $block->isExpanded())) {
            if ($this->onLeave !== null) {
                ($this->onLeave)();
            }

            return true;
        }

        return false;
    }

    private function focusBlock(int $index): void
    {
        if (isset($this->blocks[$index])) {
            $this->getContext()?->getFocusManager()->setFocus($this->blocks[$index]);
        }
    }
}
