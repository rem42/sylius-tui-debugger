<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Inspector;

/**
 * A tab of the inspector. Implement it in your application to add your own:
 * any service implementing this interface is picked up automatically.
 */
interface InspectorSectionInterface
{
    /**
     * Stable identifier, used by the --section option (e.g. "grids").
     */
    public function getId(): string;

    /**
     * Tab label (e.g. "Grids").
     */
    public function getLabel(): string;

    /**
     * False when the inspected package is not installed/enabled: the tab is then hidden.
     */
    public function isAvailable(): bool;

    /**
     * @return list<InspectableItem>
     */
    public function getItems(): array;
}
