<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

/**
 * One entry of a section index (a grid, a hook, a resource...) with its details.
 */
final readonly class InspectableItem
{
    /**
     * @param list<DetailSection> $sections
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?string $badge = null,
        public array $sections = [],
    ) {
    }

    /**
     * @return array{id: string, label: string, badge: ?string, details: array<string, array<array-key, mixed>>}
     */
    public function toArray(): array
    {
        $details = [];
        foreach ($this->sections as $section) {
            $details[$section->title] = $section->data;
        }

        return [
            'id' => $this->id,
            'label' => $this->label,
            'badge' => $this->badge,
            'details' => $details,
        ];
    }
}
