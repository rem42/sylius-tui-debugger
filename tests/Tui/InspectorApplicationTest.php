<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Tui;

use PHPUnit\Framework\TestCase;
use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Tui\InspectorApplication;
use Symfony\Component\Tui\Widget\CollapsibleWidget;
use Symfony\Component\Tui\Widget\SelectListWidget;
use Symfony\Component\Tui\Widget\TabsWidget;

final class InspectorApplicationTest extends TestCase
{
    private VirtualScreen $screen;

    protected function setUp(): void
    {
        $this->screen = new VirtualScreen();
    }

    protected function tearDown(): void
    {
        $this->screen->stop();
    }

    public function testItShowsOneTabPerSectionAndTheFirstItem(): void
    {
        $this->start();
        $output = $this->screen->screen();

        self::assertStringContainsString('Grids', $output);
        self::assertStringContainsString('Hooks', $output);
        self::assertStringContainsString('→ sylius_admin_order', $output);
        self::assertStringContainsString('▾ Driver', $output);
        self::assertStringContainsString('driver: doctrine/orm', $output);
        self::assertStringContainsString('▸ Fields (2)', $output);
        self::assertStringContainsString('Quit', $output);
    }

    public function testSectionsAreCollectedOnlyWhenTheirTabIsShown(): void
    {
        $hooks = new FakeSection('hooks', 'Hooks', []);
        $app = $this->start(hooks: $hooks);

        self::assertSame(0, $hooks->calls);

        $this->screen->press(VirtualScreen::RIGHT);
        self::assertSame('hooks', $app->getTabs()->getActiveTabId());
        self::assertSame(1, $hooks->calls);
        self::assertStringContainsString('Nothing registered.', $this->screen->screen());

        $this->screen->press(VirtualScreen::LEFT, VirtualScreen::RIGHT);
        self::assertSame(1, $hooks->calls);
    }

    public function testMovingInTheListUpdatesTheDetails(): void
    {
        $app = $this->start();

        $output = $this->screen->press(VirtualScreen::ENTER, VirtualScreen::DOWN);

        self::assertInstanceOf(SelectListWidget::class, $app->getTui()->getFocus());
        self::assertStringContainsString('→ sylius_admin_product', $output);
        self::assertStringContainsString('driver: doctrine/dbal', $output);
        self::assertSame('sylius_admin_product', $app->getDetail('grids')?->getItem()?->id);
    }

    public function testBlocksFoldAndUnfold(): void
    {
        $app = $this->start();

        $this->screen->press(VirtualScreen::ENTER, VirtualScreen::ENTER);
        self::assertInstanceOf(CollapsibleWidget::class, $app->getTui()->getFocus());

        $output = $this->screen->press(VirtualScreen::DOWN, ' ');
        self::assertStringContainsString('▾ Fields (2)', $output);
        self::assertStringContainsString('label: Number', $output);

        $output = $this->screen->press(' ');
        self::assertStringContainsString('▸ Fields (2)', $output);
        self::assertStringNotContainsString('label: Number', $output);
    }

    public function testEscapeGoesBackFromDetailsToListToTabs(): void
    {
        $app = $this->start();
        $this->screen->press(VirtualScreen::ENTER, VirtualScreen::ENTER);

        $this->screen->press(VirtualScreen::ESCAPE);
        self::assertInstanceOf(SelectListWidget::class, $app->getTui()->getFocus());

        $this->screen->press(VirtualScreen::ESCAPE);
        self::assertInstanceOf(TabsWidget::class, $app->getTui()->getFocus());
    }

    public function testTheFilterNarrowsTheListAndAcceptsTheQuitKey(): void
    {
        $app = $this->start();
        $this->screen->press(VirtualScreen::ENTER);

        $output = $this->screen->press('/', 'p', 'r', 'o');
        self::assertStringContainsString('/ pro', $output);
        self::assertStringContainsString('1/2', $output);
        self::assertStringNotContainsString('sylius_admin_order', $output);

        $output = $this->screen->press('q');
        self::assertTrue($app->getTui()->isRunning(), '"q" types into the filter instead of quitting');
        self::assertStringContainsString('0/2', $output);

        $output = $this->screen->press(VirtualScreen::ESCAPE);
        self::assertStringContainsString('2/2', $output);
        self::assertFalse($app->getList('grids')?->isFiltering());
    }

    public function testQQuits(): void
    {
        $app = $this->start();
        $this->screen->press('q');

        self::assertFalse($app->getTui()->isRunning());
    }

    public function testItOpensOnTheRequestedSectionWithAFilter(): void
    {
        $app = new InspectorApplication(
            [$this->grids(), new FakeSection('hooks', 'Hooks', [new InspectableItem('a.b', 'a.b')])],
            $this->screen->terminal,
            'grids',
            'product',
        );
        $output = $this->screen->start($app->getTui());

        self::assertSame('grids', $app->getTabs()->getActiveTabId());
        self::assertInstanceOf(SelectListWidget::class, $app->getTui()->getFocus());
        self::assertStringContainsString('→ sylius_admin_product', $output);
    }

    public function testACollectorFailureIsShownInsteadOfCrashing(): void
    {
        $app = new InspectorApplication([new FakeSection('broken', 'Broken', [], new \RuntimeException('boom'))], $this->screen->terminal);
        $output = $this->screen->start($app->getTui());

        self::assertStringContainsString('Could not collect: boom', $output);
    }

    public function testLongDetailsScroll(): void
    {
        $data = [];
        for ($i = 1; $i <= 60; ++$i) {
            $data['key_' . $i] = 'value';
        }
        $app = new InspectorApplication(
            [new FakeSection('big', 'Big', [new InspectableItem('big', 'big', null, [new DetailSection('Data', $data, true)])])],
            $this->screen->terminal,
        );
        $output = $this->screen->start($app->getTui());
        self::assertStringContainsString('more lines (Page Down)', $output);
        self::assertStringNotContainsString('key_60', $output);

        $output = $this->screen->press(VirtualScreen::ENTER, VirtualScreen::ENTER, "\x1b[6~", "\x1b[6~", "\x1b[6~");
        self::assertStringContainsString('key_60', $output);
        self::assertStringContainsString('↑', $output);
    }

    private function start(?FakeSection $hooks = null): InspectorApplication
    {
        $app = new InspectorApplication([$this->grids(), $hooks ?? new FakeSection('hooks', 'Hooks', [])], $this->screen->terminal);
        $this->screen->start($app->getTui());

        return $app;
    }

    private function grids(): InspectorSectionInterface
    {
        return new FakeSection('grids', 'Grids', [
            new InspectableItem('sylius_admin_order', 'sylius_admin_order', 'doctrine/orm', [
                new DetailSection('Driver & Repository', [
                    'driver' => 'doctrine/orm',
                ], true),
                new DetailSection('Fields', [
                    'number' => [
                        'label' => 'Number',
                    ],
                    'total' => [
                        'label' => 'Total',
                    ],
                ], false, 2),
            ]),
            new InspectableItem('sylius_admin_product', 'sylius_admin_product', 'doctrine/dbal', [
                new DetailSection('Driver & Repository', [
                    'driver' => 'doctrine/dbal',
                ], true),
            ]),
        ]);
    }
}

final class FakeSection implements InspectorSectionInterface
{
    public int $calls = 0;

    /**
     * @param list<InspectableItem> $items
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly array $items,
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getItems(): array
    {
        ++$this->calls;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->items;
    }
}
