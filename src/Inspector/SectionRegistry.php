<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

final class SectionRegistry
{
    /**
     * @var list<InspectorSectionInterface>|null
     */
    private ?array $available = null;

    /**
     * @param iterable<InspectorSectionInterface> $sections
     */
    public function __construct(
        private readonly iterable $sections,
    ) {
    }

    /**
     * @return list<InspectorSectionInterface>
     */
    public function all(): array
    {
        if ($this->available !== null) {
            return $this->available;
        }

        $this->available = [];
        foreach ($this->sections as $section) {
            if ($section->isAvailable()) {
                $this->available[] = $section;
            }
        }

        return $this->available;
    }

    public function get(string $id): ?InspectorSectionInterface
    {
        foreach ($this->all() as $section) {
            if ($section->getId() === $id) {
                return $section;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_map(static fn (InspectorSectionInterface $section): string => $section->getId(), $this->all());
    }
}
