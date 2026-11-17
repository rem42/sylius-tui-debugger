<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Collector;

use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;
use Sylius\Resource\Metadata\HttpOperation;
use Sylius\Resource\Metadata\MetadataInterface;
use Sylius\Resource\Metadata\RegistryInterface;
use Sylius\Resource\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use Sylius\Resource\Metadata\ResourceMetadata;
use Symfony\Component\Routing\RouterInterface;

final readonly class ResourceCollector implements InspectorSectionInterface
{
    public function __construct(
        private ?RegistryInterface $registry = null,
        private ?RouterInterface $router = null,
        private ?ResourceMetadataCollectionFactoryInterface $operationsFactory = null,
    ) {
    }

    public function getId(): string
    {
        return 'resources';
    }

    public function getLabel(): string
    {
        return 'Resources';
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

        $items = [];
        foreach ($this->registry->getAll() as $metadata) {
            $items[] = $this->describe($metadata);
        }

        usort($items, static fn (InspectableItem $a, InspectableItem $b): int => $a->id <=> $b->id);

        return $items;
    }

    private function describe(MetadataInterface $metadata): InspectableItem
    {
        $parameters = $metadata->getParameters();
        /** @var array<string, mixed> $classes */
        $classes = \is_array($parameters['classes'] ?? null) ? $parameters['classes'] : [];
        unset($parameters['classes']);

        $driver = $metadata->getDriver();

        $services = [];
        foreach (['repository', 'factory', 'controller', 'manager'] as $service) {
            $services[$service] = $metadata->getServiceId($service);
        }

        $main = Normalizer::compact([
            'alias' => $metadata->getAlias(),
            'driver' => $driver === false ? 'none' : $driver,
            'classes' => $classes,
            'services' => $services,
        ]);

        $sections = [new DetailSection('Model & Services', $main, true)];

        $parameters = Normalizer::compact($parameters);
        unset($parameters['driver']);
        if ($parameters !== []) {
            $sections[] = new DetailSection('Parameters', $parameters);
        }

        $operations = $this->operations($classes['model'] ?? null);
        if ($operations !== []) {
            $sections[] = new DetailSection('Operations', $operations, false, \count($operations));
        }

        $routes = $this->routes($metadata, array_keys($operations));
        $sections[] = new DetailSection('Routes', $routes, false, \count($routes));

        return new InspectableItem(
            $metadata->getAlias(),
            $metadata->getAlias(),
            $driver === false ? null : $driver,
            $sections,
        );
    }

    /**
     * Operations declared with the #[AsResource] attribute (new resource system).
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function operations(mixed $modelClass): array
    {
        if ($this->operationsFactory === null || ! \is_string($modelClass) || ! class_exists($modelClass)) {
            return [];
        }

        $operations = [];

        try {
            /** @var ResourceMetadata $resource */
            foreach ($this->operationsFactory->create($modelClass) as $resource) {
                foreach ($resource->getOperations() ?? [] as $name => $operation) {
                    $http = $operation instanceof HttpOperation ? $operation : null;
                    $operations[(string) $name] = Normalizer::compact([
                        'type' => (new \ReflectionClass($operation))->getShortName(),
                        'methods' => $http?->getMethods(),
                        'path' => $http?->getPath(),
                        'route' => $http?->getRouteName(),
                        'template' => $operation->getTemplate(),
                        'form' => $operation->getFormType(),
                        'provider' => $operation->getProvider(),
                        'processor' => $operation->getProcessor(),
                        'repository_method' => $operation->getRepositoryMethod(),
                        'security' => $operation->getSecurity(),
                        'section' => $resource->getSection(),
                    ]);
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $operations;
    }

    /**
     * @param list<string> $operationNames
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function routes(MetadataInterface $metadata, array $operationNames): array
    {
        if ($this->router === null) {
            return [];
        }

        $controllerPrefix = $metadata->getServiceId('controller') . ':';
        $routes = [];

        try {
            $collection = $this->router->getRouteCollection();
        } catch (\Throwable) {
            return [];
        }

        foreach ($collection as $name => $route) {
            $controller = $route->getDefault('_controller');
            $sylius = $route->getDefault('_sylius');

            $matches = (\is_string($controller) && str_starts_with($controller, $controllerPrefix))
                || (\is_array($sylius) && ($sylius['resource'] ?? null) === $metadata->getAlias())
                || \in_array($name, $operationNames, true);

            if (! $matches) {
                continue;
            }

            $routes[$name] = Normalizer::compact([
                'path' => $route->getPath(),
                'methods' => $route->getMethods(),
                'controller' => \is_string($controller) ? $controller : null,
                'grid' => \is_array($sylius) ? ($sylius['grid'] ?? null) : null,
                'template' => \is_array($sylius) ? ($sylius['template'] ?? null) : null,
                'section' => \is_array($sylius) ? ($sylius['section'] ?? null) : null,
            ]);
        }

        ksort($routes);

        return $routes;
    }
}
