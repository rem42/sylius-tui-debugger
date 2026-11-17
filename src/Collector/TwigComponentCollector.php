<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Collector;

use Rem42\SyliusTuiDebugger\Inspector\DetailSection;
use Rem42\SyliusTuiDebugger\Inspector\InspectableItem;
use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Rem42\SyliusTuiDebugger\Inspector\Normalizer;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Registry\HookablesRegistry;
use Symfony\UX\TwigComponent\ComponentFactory;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class TwigComponentCollector implements InspectorSectionInterface
{
    private const string LIVE_COMPONENT_ATTRIBUTE = 'Symfony\UX\LiveComponent\Attribute\AsLiveComponent';

    private const string LIVE_PROP_ATTRIBUTE = 'Symfony\UX\LiveComponent\Attribute\LiveProp';

    private const string EXPOSE_ATTRIBUTE = 'Symfony\UX\TwigComponent\Attribute\ExposeInTemplate';

    /**
     * @param array<class-string, string> $componentClassMap class => component name (filled by TwigComponentClassMapPass)
     */
    public function __construct(
        private ?ComponentFactory $componentFactory = null,
        private array $componentClassMap = [],
        private ?HookablesRegistry $hookablesRegistry = null,
        private ?Environment $twig = null,
        private ?string $defaultTemplatesPath = null,
        private string $anonymousDirectory = 'components',
    ) {
    }

    public function getId(): string
    {
        return 'components';
    }

    public function getLabel(): string
    {
        return 'Components';
    }

    public function isAvailable(): bool
    {
        return $this->componentFactory !== null;
    }

    public function getItems(): array
    {
        if ($this->componentFactory === null) {
            return [];
        }

        $usages = $this->hookUsages();

        $names = array_values(array_unique([...array_values($this->componentClassMap), ...$this->anonymousComponents()]));
        sort($names);

        // A class component's template also sits in the components directory: do not list it twice
        $classTemplates = [];
        foreach (array_unique($this->componentClassMap) as $name) {
            try {
                $classTemplates[$this->componentFactory->metadataFor($name)->getTemplate()] = true;
            } catch (\Throwable) {
            }
        }

        $items = [];
        foreach ($names as $name) {
            $isAnonymous = ! \in_array($name, $this->componentClassMap, true);

            try {
                $metadata = $this->componentFactory->metadataFor($name);
                if ($isAnonymous && isset($classTemplates[$metadata->getTemplate()])) {
                    continue;
                }
            } catch (\Throwable $e) {
                $items[] = new InspectableItem($name, $name, 'error', [
                    new DetailSection('Error', [
                        'class' => $e::class,
                        'message' => $e->getMessage(),
                    ], true),
                ]);

                continue;
            }

            $class = $metadata->isAnonymous() ? null : $metadata->getClass();
            $reflection = $class !== null && class_exists($class) ? new \ReflectionClass($class) : null;
            $isLive = $reflection !== null && $reflection->getAttributes(self::LIVE_COMPONENT_ATTRIBUTE) !== [];
            $props = $reflection !== null ? self::props($reflection) : $this->anonymousProps($metadata->getTemplate());

            $sections = [
                new DetailSection('Component', Normalizer::compact([
                    'name' => $metadata->getName(),
                    'class' => $class,
                    'template' => $metadata->getTemplate(),
                    'live' => $isLive ?: null,
                    'expose_public_props' => $metadata->isPublicPropsExposed(),
                    'attributes_var' => $metadata->getAttributesVar(),
                ]), true),
                new DetailSection('Props', $props, true, \count($props)),
            ];

            $hooks = $usages[$name] ?? [];
            if ($hooks !== []) {
                $sections[] = new DetailSection('Used in hooks', $hooks, false, \count($hooks));
            }

            $badge = match (true) {
                $isLive => 'live',
                $metadata->isAnonymous() => 'anonymous',
                default => null,
            };

            $items[] = new InspectableItem($name, $name, $badge, $sections);
        }

        return $items;
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function props(\ReflectionClass $class): array
    {
        $defaults = $class->getDefaultProperties();
        $props = [];

        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();
            $type = $property->getType();

            $props[$name] = Normalizer::compact([
                'type' => $type !== null ? (string) $type : 'mixed',
                'default' => $property->hasDefaultValue() ? ($defaults[$name] ?? null) : null,
                'live_prop' => $property->getAttributes(self::LIVE_PROP_ATTRIBUTE) !== [] ?: null,
                'exposed' => $property->getAttributes(self::EXPOSE_ATTRIBUTE) !== [] ?: null,
            ]);
        }

        return $props;
    }

    /**
     * Props declared by an anonymous component with the {% props %} tag.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function anonymousProps(string $template): array
    {
        try {
            $source = $this->twig?->getLoader()->getSourceContext($template)->getCode();
        } catch (\Throwable) {
            return [];
        }

        if ($source === null || ! preg_match('/{%-?\s*props\s+(.+?)\s*-?%}/s', $source, $match)) {
            return [];
        }

        $props = [];
        // Split on commas that are not inside quotes, brackets or braces
        foreach (preg_split('/,(?=(?:[^\'"\[\]{}]|\'[^\']*\'|"[^"]*"|\[[^\]]*\]|{[^}]*})*$)/', $match[1]) ?: [] as $declaration) {
            $parts = array_map(trim(...), explode('=', $declaration, 2));
            if ($parts[0] === '') {
                continue;
            }
            $props[$parts[0]] = isset($parts[1]) ? [
                'default' => $parts[1],
            ] : [
                'required' => true,
            ];
        }

        return $props;
    }

    /**
     * Anonymous components (template only), discovered the same way as "debug:twig-component".
     *
     * @return list<string>
     */
    private function anonymousComponents(): array
    {
        /** @var array<string, string> $dirs directory => Twig namespace */
        $dirs = [];
        $anonymousDirectory = trim($this->anonymousDirectory, '/');
        if ($this->defaultTemplatesPath !== null) {
            $dirs[rtrim($this->defaultTemplatesPath, '/') . '/' . $anonymousDirectory] = FilesystemLoader::MAIN_NAMESPACE;
        }

        $loader = $this->twig?->getLoader();
        if ($loader instanceof FilesystemLoader) {
            foreach ($loader->getNamespaces() as $namespace) {
                if (str_starts_with($namespace, '!')) {
                    continue;
                }
                foreach ($loader->getPaths($namespace) as $path) {
                    $main = $namespace === FilesystemLoader::MAIN_NAMESPACE;
                    $dirs[rtrim($path, '/') . '/' . ($main ? $anonymousDirectory : 'components')] = $namespace;
                }
            }
        }

        $names = [];
        foreach ($dirs as $dir => $namespace) {
            if (! is_dir($dir)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            /** @var \SplFileInfo $file */
            foreach ($files as $file) {
                $relative = substr($file->getPathname(), \strlen($dir) + 1);
                // Partials ("_foo.html.twig" or "_dir/") are not components
                if (! str_ends_with($relative, '.html.twig') || preg_match('#(^|/)_#', $relative)) {
                    continue;
                }

                $name = str_replace(\DIRECTORY_SEPARATOR, ':', substr($relative, 0, -10));
                $names[] = $namespace === FilesystemLoader::MAIN_NAMESPACE ? $name : $namespace . ':' . $name;
            }
        }

        return $names;
    }

    /**
     * @return array<string, list<string>> hookable ids ("hook#name") indexed by component name
     */
    private function hookUsages(): array
    {
        if ($this->hookablesRegistry === null) {
            return [];
        }

        $usages = [];
        /** @var string $hookName */
        foreach ($this->hookablesRegistry->getHookNames() as $hookName) {
            foreach ($this->hookablesRegistry->getFor($hookName) as $hookable) {
                if ($hookable instanceof HookableComponent) {
                    $usages[$hookable->component][] = $hookable->id;
                }
            }
        }

        return $usages;
    }
}
