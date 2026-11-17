<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Collector;

use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;
use Sylius\Component\Grid\Definition\Grid;
use Sylius\Component\Grid\Provider\GridProviderInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

final readonly class GridCollector implements InspectorSectionInterface
{
    /**
     * @param array<string, mixed>                  $gridDefinitions grids declared in configuration (sylius_grid.grids)
     * @param ServiceProviderInterface<object>|null $gridServices    grids declared as PHP classes (tag "sylius.grid")
     */
    public function __construct(
        private ?GridProviderInterface $gridProvider = null,
        private array $gridDefinitions = [],
        private ?ServiceProviderInterface $gridServices = null,
    ) {
    }

    public function getId(): string
    {
        return 'grids';
    }

    public function getLabel(): string
    {
        return 'Grids';
    }

    public function isAvailable(): bool
    {
        return $this->gridProvider !== null;
    }

    public function getItems(): array
    {
        if ($this->gridProvider === null) {
            return [];
        }

        $codes = array_keys($this->gridDefinitions);
        if ($this->gridServices !== null) {
            $codes = [...$codes, ...array_keys($this->gridServices->getProvidedServices())];
        }
        $codes = array_values(array_unique(array_map(strval(...), $codes)));
        sort($codes);

        $items = [];
        foreach ($codes as $code) {
            try {
                $items[] = $this->describe($this->gridProvider->get($code));
            } catch (\Throwable $e) {
                $items[] = new InspectableItem($code, $code, 'error', [
                    new DetailSection('Error', [
                        'class' => $e::class,
                        'message' => $e->getMessage(),
                    ], true),
                ]);
            }
        }

        return $items;
    }

    private function describe(Grid $grid): InspectableItem
    {
        $fields = [];
        foreach ($grid->getFields() as $field) {
            $fields[$field->getName()] = Normalizer::compact([
                'type' => $field->getType(),
                'label' => $field->getLabel(),
                'path' => $field->getPath(),
                'sortable' => $field->isSortable() ? $field->getSortable() : null,
                'enabled' => $field->isEnabled() ? null : false,
                'position' => $field->getPosition(),
                'options' => $field->getOptions(),
            ]);
        }

        $filters = [];
        foreach ($grid->getFilters() as $filter) {
            $filters[$filter->getName()] = Normalizer::compact([
                'type' => $filter->getType(),
                'label' => $filter->getLabel(),
                'enabled' => $filter->isEnabled() ? null : false,
                'template' => $filter->getTemplate(),
                'position' => $filter->getPosition(),
                'options' => $filter->getOptions(),
                'form_options' => $filter->getFormOptions(),
                'criteria' => $filter->getCriteria(),
            ]);
        }

        $actions = [];
        $actionCount = 0;
        foreach ($grid->getActionGroups() as $group) {
            foreach ($group->getActions() as $action) {
                ++$actionCount;
                $actions[$group->getName()][$action->getName()] = Normalizer::compact([
                    'type' => $action->getType(),
                    'label' => $action->getLabel(),
                    'icon' => $action->getIcon(),
                    'enabled' => $action->isEnabled() ? null : false,
                    'template' => $action->getTemplate(),
                    'position' => $action->getPosition(),
                    'options' => $action->getOptions(),
                ]);
            }
        }

        $driver = Normalizer::compact([
            'driver' => $grid->getDriver(),
            'options' => $grid->getDriverConfiguration(),
            'provider' => $grid->getProvider(),
            'sorting' => $grid->getSorting(),
            'limits' => $grid->getLimits(),
            'source' => \array_key_exists($grid->getCode(), $this->gridDefinitions) ? 'configuration' : 'PHP class',
        ]);

        return new InspectableItem($grid->getCode(), $grid->getCode(), $grid->getDriver(), [
            new DetailSection('Driver & Repository', $driver, true),
            new DetailSection('Fields', $fields, false, \count($fields)),
            new DetailSection('Filters', $filters, false, \count($filters)),
            new DetailSection('Actions', $actions, false, $actionCount),
        ]);
    }
}
