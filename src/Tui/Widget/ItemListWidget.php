<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui\Widget;

use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Event\SelectionChangeEvent;
use Symfony\Component\Tui\Input\Key;
use Symfony\Component\Tui\Input\Keybindings;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\ParentInterface;
use Symfony\Component\Tui\Widget\SelectListWidget;
use Symfony\Component\Tui\Widget\Util\StringUtils;

/**
 * Filterable index of a section: a filter line on top of a SelectListWidget.
 *
 * Sub-elements: ::filter, ::filter-active, ::hint
 */
final class ItemListWidget extends AbstractWidget implements ParentInterface
{
    private readonly SelectListWidget $list;

    /**
     * @var array<string, InspectableItem>
     */
    private array $items = [];

    /**
     * @var array<string, InspectableItem>
     */
    private array $visible = [];

    private string $filter = '';

    private bool $filtering = false;

    private ?string $notice = null;

    /**
     * @var (\Closure(?InspectableItem): void)|null
     */
    private ?\Closure $onChange = null;

    /**
     * @var (\Closure(): void)|null
     */
    private ?\Closure $onOpen = null;

    /**
     * @var (\Closure(): void)|null
     */
    private ?\Closure $onLeave = null;

    public function __construct()
    {
        $this->list = new SelectListWidget([], 1000);
        $this->list->expandVertically(true);
        $this->list->setKeybindings(new Keybindings([
            'filter' => ['/'],
            'open' => [Key::ENTER, Key::RIGHT],
            'back' => [Key::ESCAPE],
            // Left/right are ours: paging stays on Page Up / Page Down
            'cursor_left' => [],
            'cursor_right' => [],
            'select_confirm' => [],
            'select_cancel' => [],
        ]));
        $this->list->setKeybindingLabels([
            'select_up' => 'Up',
            'select_down' => 'Down',
            'filter' => 'Filter',
            'open' => 'Details',
            'back' => 'Tabs',
        ]);
        $this->list->onInput($this->handleListInput(...));
        $this->list->onSelectionChange(function (SelectionChangeEvent $event): void {
            $this->notifyChange();
        });

        $this->attachChild($this->list);
    }

    /**
     * @param list<InspectableItem> $items
     *
     * @return $this
     */
    public function setItems(array $items, ?string $notice = null): static
    {
        $this->items = [];
        foreach ($items as $item) {
            $this->items[$item->id] = $item;
        }
        $this->notice = $notice;
        $this->applyFilter();

        return $this;
    }

    /**
     * @return $this
     */
    public function setFilter(string $filter): static
    {
        $this->filter = $filter;
        $this->applyFilter();

        return $this;
    }

    public function getFilter(): string
    {
        return $this->filter;
    }

    public function isFiltering(): bool
    {
        return $this->filtering;
    }

    public function getSelected(): ?InspectableItem
    {
        $value = $this->list->getSelectedItem()['value'] ?? null;

        return $value === null ? null : ($this->visible[$value] ?? null);
    }

    public function getFocusTarget(): SelectListWidget
    {
        return $this->list;
    }

    /**
     * @param callable(?InspectableItem): void $callback called whenever the highlighted item changes
     *
     * @return $this
     */
    public function onChange(callable $callback): static
    {
        $this->onChange = $callback(...);

        return $this;
    }

    /**
     * @param callable(): void $callback called when the user wants to enter the details of the item
     *
     * @return $this
     */
    public function onOpen(callable $callback): static
    {
        $this->onOpen = $callback(...);

        return $this;
    }

    /**
     * @param callable(): void $callback called when the user leaves the list (Escape with no filter)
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
        return [$this->list];
    }

    public function render(RenderContext $context): array
    {
        $widgetContext = $this->getContext();
        $columns = $context->getColumns();
        $rows = $context->getRows();

        if ($widgetContext === null || $columns <= 0 || $rows <= 0) {
            return [];
        }

        $count = \sprintf('%d/%d', \count($this->visible), \count($this->items));
        if ($this->filtering) {
            $header = $this->applyElement('filter-active', ' / ' . $this->filter . '▏');
        } elseif ($this->filter !== '') {
            $header = $this->applyElement('filter', ' / ' . $this->filter);
        } else {
            $header = $this->applyElement('hint', ' / to filter');
        }

        $room = $columns - AnsiUtils::visibleWidth($count) - 2;
        $header = AnsiUtils::truncateToWidth($header, max(0, $room), '…', true) . ' ' . $this->applyElement('hint', $count);
        $lines = [AnsiUtils::truncateToWidth($header, $columns, '')];

        if ($this->notice !== null && $this->items === []) {
            $lines[] = AnsiUtils::truncateToWidth($this->applyElement('hint', ' ' . $this->notice), $columns, '…');

            return $lines;
        }

        if ($rows > 1) {
            array_push($lines, ...\array_slice($widgetContext->renderWidget($this->list, $context->withRows($rows - 1)), 0, $rows - 1));
        }

        return $lines;
    }

    private function handleListInput(string $data): bool
    {
        $keybindings = $this->list->getKeybindings();

        if ($this->filtering) {
            if ($keybindings->matches($data, 'back')) {
                $this->filtering = false;
                $this->setFilter('');

                return true;
            }

            if ($keybindings->matches($data, 'select_up') || $keybindings->matches($data, 'select_down')) {
                return false;
            }

            if ($keybindings->getParser()->matches($data, Key::ENTER)) {
                $this->filtering = false;
                $this->invalidate();

                return true;
            }

            if ($keybindings->getParser()->matches($data, Key::BACKSPACE)) {
                if ($this->filter === '') {
                    $this->filtering = false;
                    $this->invalidate();
                } else {
                    $this->setFilter(mb_substr($this->filter, 0, -1));
                }

                return true;
            }

            $text = $keybindings->getParser()->decodePrintable($data) ?? $data;
            if ($text !== '' && ! StringUtils::hasControlChars($text)) {
                $this->setFilter($this->filter . $text);
            }

            return true;
        }

        if ($keybindings->matches($data, 'filter')) {
            $this->filtering = true;
            $this->invalidate();

            return true;
        }

        if ($keybindings->matches($data, 'back')) {
            if ($this->filter !== '') {
                $this->setFilter('');
            } elseif ($this->onLeave !== null) {
                ($this->onLeave)();
            }

            return true;
        }

        if ($keybindings->matches($data, 'open')) {
            if ($this->onOpen !== null && $this->getSelected() !== null) {
                ($this->onOpen)();
            }

            return true;
        }

        return $keybindings->getParser()->matches($data, Key::LEFT);
    }

    private function applyFilter(): void
    {
        $terms = array_filter(explode(' ', mb_strtolower($this->filter)), static fn (string $term): bool => $term !== '');

        $this->visible = array_filter($this->items, static function (InspectableItem $item) use ($terms): bool {
            $haystack = mb_strtolower($item->label . ' ' . $item->badge);
            foreach ($terms as $term) {
                if (! str_contains($haystack, $term)) {
                    return false;
                }
            }

            return true;
        });

        $this->list->setItems(array_values(array_map(static fn (InspectableItem $item): array => [
            'value' => $item->id,
            'label' => StringUtils::stripControlBytes($item->label),
        ], $this->visible)));

        $this->invalidate();
        $this->notifyChange();
    }

    private function notifyChange(): void
    {
        if ($this->onChange !== null) {
            ($this->onChange)($this->getSelected());
        }
    }
}
