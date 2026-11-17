<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Collector;

use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\DisabledHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Sylius\TwigHooks\Registry\HookablesRegistry;

final readonly class TwigHooksCollector implements InspectorSectionInterface
{
    public function __construct(
        private ?HookablesRegistry $registry = null,
    ) {
    }

    public function getId(): string
    {
        return 'hooks';
    }

    public function getLabel(): string
    {
        return 'Twig Hooks';
    }

    public function isAvailable(): bool
    {
        return $this->registry !== null;
    }

    public function getItems(): array
    {
        if ($this->registry === null) {
            return [];
        }

        /** @var list<string> $hookNames */
        $hookNames = $this->registry->getHookNames();
        sort($hookNames);

        $items = [];
        foreach ($hookNames as $hookName) {
            /** @var list<AbstractHookable> $hookables */
            $hookables = $this->registry->getFor($hookName);

            $rows = [];
            $enabled = 0;
            foreach ($hookables as $hookable) {
                $rows[$hookable->name] = self::describe($hookable);
                if (! $hookable instanceof DisabledHookable) {
                    ++$enabled;
                }
            }

            $children = array_values(array_filter(
                $hookNames,
                static fn (string $name): bool => str_starts_with($name, $hookName . '.'),
            ));

            $sections = [new DetailSection('Hookables', $rows, true, \count($rows))];
            if ($children !== []) {
                $sections[] = new DetailSection('Nested hooks', $children, false, \count($children));
            }

            $items[] = new InspectableItem($hookName, $hookName, (string) $enabled, $sections);
        }

        return $items;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function describe(AbstractHookable $hookable): array
    {
        $row = match (true) {
            $hookable instanceof HookableTemplate => [
                'template' => $hookable->template,
            ],
            $hookable instanceof HookableComponent => [
                'component' => $hookable->component,
                'props' => $hookable->props,
            ],
            $hookable instanceof DisabledHookable => [
                'enabled' => false,
            ],
            default => [
                'type' => $hookable::class,
            ],
        };

        $row['priority'] = $hookable->priority();

        return Normalizer::compact($row + [
            'condition' => $hookable->condition,
            'context' => $hookable->context,
            'configuration' => $hookable->configuration,
        ]);
    }
}
