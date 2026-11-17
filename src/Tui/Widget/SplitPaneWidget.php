<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui\Widget;

use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\ParentInterface;

/**
 * Two widgets side by side, separated by a vertical rule.
 *
 * Sub-elements: ::separator
 */
final class SplitPaneWidget extends AbstractWidget implements ParentInterface
{
    private const string RESET = "\x1b[0m";

    public function __construct(
        private AbstractWidget $left,
        private AbstractWidget $right,
        private float $ratio = 0.35,
        private readonly int $minLeftColumns = 20,
    ) {
        $this->ratio = max(0.1, min(0.9, $ratio));
        $this->attachChild($this->left);
        $this->attachChild($this->right);
    }

    public function getLeft(): AbstractWidget
    {
        return $this->left;
    }

    public function getRight(): AbstractWidget
    {
        return $this->right;
    }

    /**
     * @return $this
     */
    public function setRight(AbstractWidget $right): static
    {
        if ($right !== $this->right) {
            $this->detachChild($this->right);
            $this->right = $right;
            $this->attachChild($right);
            $this->invalidate();
        }

        return $this;
    }

    public function all(): array
    {
        return [$this->left, $this->right];
    }

    public function render(RenderContext $context): array
    {
        $widgetContext = $this->getContext();
        $columns = $context->getColumns();
        $rows = $context->getRows();

        if ($widgetContext === null || $columns <= 0 || $rows <= 0) {
            return [];
        }

        $leftWidth = max(min($this->minLeftColumns, $columns), (int) floor($columns * $this->ratio));
        $rightWidth = $columns - $leftWidth - 1;

        if ($rightWidth < 1) {
            // Too narrow to split: the index alone is still usable
            return \array_slice($widgetContext->renderWidget($this->left, $context), 0, $rows);
        }

        $leftLines = $widgetContext->renderWidget($this->left, $context->withColumns($leftWidth));
        $rightLines = $widgetContext->renderWidget($this->right, $context->withColumns($rightWidth));
        $separator = $this->applyElement('separator', '│');

        $lines = [];
        for ($i = 0; $i < $rows; ++$i) {
            $lines[] = AnsiUtils::sliceToWidth($leftLines[$i] ?? '', 0, $leftWidth) . self::RESET
                . $separator
                . AnsiUtils::sliceToWidth($rightLines[$i] ?? '', 0, $rightWidth) . self::RESET;
        }

        return $lines;
    }
}
