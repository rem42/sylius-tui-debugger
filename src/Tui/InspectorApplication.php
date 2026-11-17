<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui;

use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Tui\Widget\DetailPaneWidget;
use Rem42\SyliusTuiDebugger\Tui\Widget\ItemListWidget;
use Rem42\SyliusTuiDebugger\Tui\Widget\ScreenWidget;
use Rem42\SyliusTuiDebugger\Tui\Widget\SplitPaneWidget;
use Symfony\Component\Tui\Event\InputEvent;
use Symfony\Component\Tui\Event\TabChangeEvent;
use Symfony\Component\Tui\Input\Key;
use Symfony\Component\Tui\Input\Keybindings;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Style\StyleSheet;
use Symfony\Component\Tui\Terminal\TerminalInterface;
use Symfony\Component\Tui\Tui;
use Symfony\Component\Tui\Widget\KeyBindingWidget;
use Symfony\Component\Tui\Widget\TabsWidget;

/**
 * Builds the widget tree and wires the navigation between tabs, index and details.
 *
 * Each section is collected lazily, the first time its tab is shown.
 */
final class InspectorApplication
{
    private readonly Tui $tui;

    private readonly TabsWidget $tabs;

    /**
     * @var list<InspectorSectionInterface>
     */
    private array $sections;

    /**
     * @var array<string, array{list: ItemListWidget, detail: DetailPaneWidget, split: SplitPaneWidget}>
     */
    private array $panes = [];

    /**
     * @var array<string, true>
     */
    private array $loaded = [];

    /**
     * @param list<InspectorSectionInterface> $sections
     */
    public function __construct(
        array $sections,
        ?TerminalInterface $terminal = null,
        ?string $initialSection = null,
        string $initialFilter = '',
    ) {
        $this->sections = $sections;

        $quit = new Keybindings([
            'quit' => ['ctrl+c', 'q'],
        ]);
        $this->tui = new Tui(styleSheet: self::styleSheet(), terminal: $terminal);

        $this->tabs = new TabsWidget();
        $this->tabs->setKeybindingLabels([
            'cursor_right' => 'Next tab',
            'cursor_left' => 'Previous tab',
            'select_confirm' => 'Open',
        ]);

        foreach ($sections as $section) {
            $this->tabs->add($this->buildPane($section));
        }

        $footer = new KeyBindingWidget();
        $footer->setGlobalKeybindings(new Keybindings([
            'quit' => ['q'],
            'focus' => [Key::F6],
        ]), [
            'focus' => 'Switch pane',
            'quit' => 'Quit',
        ]);

        $this->tui->add(new ScreenWidget($this->tabs, $footer));

        $this->tui->addListener(function (TabChangeEvent $event): void {
            $this->load($event->getId());
        });

        $this->tui->addListener(function (InputEvent $event) use ($quit): void {
            if (! $quit->matches($event->getData(), 'quit')) {
                return;
            }
            // "q" types into the filter while it is being edited
            if ($event->getData() === 'q' && $this->isEditingFilter()) {
                return;
            }
            $event->stopPropagation();
            $this->tui->stop();
        }, 100);

        $initialIndex = 0;
        foreach ($sections as $index => $section) {
            if ($section->getId() === $initialSection) {
                $initialIndex = $index;
            }
        }

        if ($sections !== []) {
            $this->tabs->setActiveTab($initialIndex);
            $activeId = $sections[$initialIndex]->getId();
            $this->load($activeId);

            if ($initialFilter !== '') {
                $this->panes[$activeId]['list']->setFilter($initialFilter);
            }

            $this->tui->setFocus($initialSection !== null ? $this->panes[$activeId]['list']->getFocusTarget() : $this->tabs);
        }
    }

    public function run(): void
    {
        $this->tui->run();
    }

    public function getTui(): Tui
    {
        return $this->tui;
    }

    public function getTabs(): TabsWidget
    {
        return $this->tabs;
    }

    public function getList(string $sectionId): ?ItemListWidget
    {
        return $this->panes[$sectionId]['list'] ?? null;
    }

    public function getDetail(string $sectionId): ?DetailPaneWidget
    {
        return $this->panes[$sectionId]['detail'] ?? null;
    }

    private function buildPane(InspectorSectionInterface $section): SplitPaneWidget
    {
        $id = $section->getId();
        $list = new ItemListWidget();
        $detail = new DetailPaneWidget();
        $split = new SplitPaneWidget($list, $detail);
        $split->setId($id);
        $split->setLabel($section->getLabel());

        $list->onChange(static function (?InspectableItem $item) use ($detail): void {
            $detail->setItem($item);
        });
        $list->onOpen(function () use ($detail): void {
            if (null !== $target = $detail->getFocusTarget()) {
                $this->tui->setFocus($target);
            }
        });
        $list->onLeave(function (): void {
            $this->tui->setFocus($this->tabs);
        });
        $detail->onLeave(function () use ($list): void {
            $this->tui->setFocus($list->getFocusTarget());
        });

        $this->panes[$id] = [
            'list' => $list,
            'detail' => $detail,
            'split' => $split,
        ];

        return $split;
    }

    private function load(?string $sectionId): void
    {
        if ($sectionId === null || isset($this->loaded[$sectionId]) || ! isset($this->panes[$sectionId])) {
            return;
        }
        $this->loaded[$sectionId] = true;

        foreach ($this->sections as $section) {
            if ($section->getId() !== $sectionId) {
                continue;
            }

            try {
                $items = $section->getItems();
                $this->panes[$sectionId]['list']->setItems($items, $items === [] ? 'Nothing registered.' : null);
            } catch (\Throwable $e) {
                $this->panes[$sectionId]['list']->setItems([], \sprintf('Could not collect: %s', $e->getMessage()));
            }
        }
    }

    private function isEditingFilter(): bool
    {
        foreach ($this->panes as ['list' => $list]) {
            if ($list->isFiltering()) {
                return true;
            }
        }

        return false;
    }

    private static function styleSheet(): StyleSheet
    {
        return new StyleSheet([
            SplitPaneWidget::class . '::separator' => new Style(color: 'gray'),
            ItemListWidget::class . '::hint' => new Style(color: 'gray'),
            ItemListWidget::class . '::filter' => new Style(color: 'yellow'),
            ItemListWidget::class . '::filter-active' => new Style(color: 'yellow', bold: true),
            DetailPaneWidget::class . '::title' => new Style(color: 'cyan', bold: true),
            DetailPaneWidget::class . '::badge' => new Style(background: '#253041', color: 'white'),
            DetailPaneWidget::class . '::hint' => new Style(color: 'gray'),
            Widget\YamlWidget::class . '::key' => new Style(color: 'blue'),
            Widget\YamlWidget::class . '::bullet' => new Style(color: 'gray'),
            Widget\YamlWidget::class . '::constant' => new Style(color: 'magenta'),
            Widget\YamlWidget::class . '::number' => new Style(color: 'yellow'),
        ]);
    }
}
