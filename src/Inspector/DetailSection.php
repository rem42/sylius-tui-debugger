<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

/**
 * One collapsible block of the detail pane (e.g. "Fields (8)").
 */
final readonly class DetailSection
{
    /**
     * @param array<array-key, mixed> $data nested scalars/arrays, rendered as YAML
     */
    public function __construct(
        public string $title,
        public array $data,
        public bool $expanded = false,
        public ?int $count = null,
    ) {
    }

    public function summary(): string
    {
        return $this->count === null ? $this->title : \sprintf('%s (%d)', $this->title, $this->count);
    }
}
