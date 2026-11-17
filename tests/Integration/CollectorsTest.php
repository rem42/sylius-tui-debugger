<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\Integration;

use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\SectionRegistry;
use Rem42\SyliusTuiDebugger\Tests\App\Kernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs every collector against the real Sylius bundles configured in tests/App.
 */
final class CollectorsTest extends KernelTestCase
{
    public function testAllSectionsAreAvailableInTheirOrder(): void
    {
        self::assertSame(['hooks', 'grids', 'resources', 'state-machines', 'components'], $this->registry()->ids());
    }

    public function testTwigHooksAreSortedByPriorityWithTheirNestedHooks(): void
    {
        $hook = $this->item('hooks', 'app.book.index');

        self::assertSame('2', $hook->badge);
        self::assertSame(['grid', 'header'], array_keys($hook->sections[0]->data), 'highest priority first');
        self::assertSame([
            'component' => 'app:book_card',
            'props' => [
                'title' => 'Dune',
            ],
            'priority' => 20,
        ], $hook->sections[0]->data['grid']);
        self::assertSame(['app.book.index.header'], $hook->sections[1]->data);
    }

    public function testGridsExposeDriverFieldsFiltersAndActions(): void
    {
        $grid = $this->item('grids', 'app_book');
        [$driver, $fields, $filters, $actions] = $grid->sections;

        self::assertSame('doctrine/orm', $grid->badge);
        self::assertSame([
            'class' => 'Rem42\SyliusTuiDebugger\Tests\App\Book',
        ], $driver->data['options']);
        self::assertSame([
            'title' => 'asc',
        ], $driver->data['sorting']);
        self::assertSame(['title', 'author'], array_keys($fields->data));
        self::assertSame('Fields (2)', $fields->summary());
        self::assertSame(['search'], array_keys($filters->data));
        self::assertSame(['main', 'item'], array_keys($actions->data));
        self::assertSame(
            [
                'main' => [
                    'create' => [
                        'type' => 'create',
                        'position' => 100,
                    ],
                ],
                'item' => [
                    'update' => [
                        'type' => 'update',
                        'position' => 100,
                    ],
                    'delete' => [
                        'type' => 'delete',
                        'position' => 100,
                    ],
                ],
            ],
            $actions->data,
        );
        self::assertSame(3, $actions->count);
    }

    public function testResourcesExposeClassesServicesAndRoutes(): void
    {
        $resource = $this->item('resources', 'app.book');
        $main = $resource->sections[0]->data;
        self::assertIsArray($main['classes']);
        self::assertIsArray($main['services']);
        $routes = $resource->sections[\count($resource->sections) - 1];

        self::assertSame('Rem42\SyliusTuiDebugger\Tests\App\Book', $main['classes']['model']);
        self::assertSame('app.repository.book', $main['services']['repository']);
        self::assertSame('Routes', $routes->title);
        self::assertSame([
            'path' => '/books',
            'methods' => ['GET'],
            'controller' => 'app.controller.book::indexAction',
            'grid' => 'app_book',
            'section' => 'admin',
        ], $routes->data['app_book_index']);
    }

    public function testStateMachinesExposeStatesTransitionsAndCallbacks(): void
    {
        $machine = $this->item('state-machines', 'workflow.order_checkout');
        [$states, $transitions, $callbacks] = $machine->sections;

        self::assertSame('state_machine', $machine->badge);
        self::assertSame(['cart'], $states->data['initial']);
        self::assertSame(['cart', 'addressed', 'shipping_selected', 'completed'], $states->data['places']);
        self::assertSame(3, $transitions->count);
        self::assertIsArray($transitions->data['address']);
        self::assertCount(2, $transitions->data['address'], 'one arc per "from" of a state machine transition');
        self::assertSame(
            [
                'workflow.order_checkout.completed.complete' => ['Rem42\SyliusTuiDebugger\Tests\App\OrderCheckoutListener::onComplete'],
            ],
            $callbacks->data,
        );
    }

    public function testComponentsExposePropsTemplatesAndHookUsages(): void
    {
        self::assertSame(['Badge', 'app:book_card'], array_map(static fn (InspectableItem $item): string => $item->id, $this->items('components')));

        $card = $this->item('components', 'app:book_card');
        self::assertSame('components/book_card.html.twig', $card->sections[0]->data['template']);
        self::assertSame([
            'title' => [
                'type' => 'string',
                'default' => '',
            ],
            'year' => [
                'type' => '?int',
            ],
        ], $card->sections[1]->data);
        self::assertSame(['app.book.index#grid'], $card->sections[2]->data);

        $badge = $this->item('components', 'Badge');
        self::assertSame('anonymous', $badge->badge);
        self::assertSame([
            'label' => [
                'required' => true,
            ],
            'variant' => [
                'default' => "'primary'",
            ],
            'icons' => [
                'default' => "['a', 'b']",
            ],
        ], $badge->sections[1]->data);
    }

    public function testEveryItemCanBeSerialized(): void
    {
        foreach ($this->registry()->all() as $section) {
            foreach ($section->getItems() as $item) {
                self::assertNotFalse(json_encode($item->toArray()), $section->getId() . ' / ' . $item->id);
            }
        }
    }

    public function testOnlyTheInstalledIntegrationsAreShown(): void
    {
        self::ensureKernelShutdown();
        self::$kernel = new Kernel('test', true, false);
        self::$kernel->boot();
        self::$booted = true;

        self::assertSame(['state-machines'], $this->registry()->ids());
    }

    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): Kernel
    {
        return new Kernel('test', true);
    }

    private function registry(): SectionRegistry
    {
        if (! self::$booted) {
            self::bootKernel();
        }

        $registry = self::getContainer()->get(SectionRegistry::class);
        self::assertInstanceOf(SectionRegistry::class, $registry);

        return $registry;
    }

    /**
     * @return list<InspectableItem>
     */
    private function items(string $section): array
    {
        return $this->registry()->get($section)?->getItems() ?? [];
    }

    private function item(string $section, string $id): InspectableItem
    {
        foreach ($this->items($section) as $item) {
            if ($item->id === $id) {
                return $item;
            }
        }

        self::fail(\sprintf('No "%s" in section "%s".', $id, $section));
    }
}
