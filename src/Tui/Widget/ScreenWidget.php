<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tui\Widget;

use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\ParentInterface;
use Symfony\Component\Tui\Widget\VerticallyExpandableInterface;

/**
 * Full-screen layout: a body filling the terminal and a footer pinned to the bottom.
 */
final class ScreenWidget extends AbstractWidget implements ParentInterface, VerticallyExpandableInterface
{
    public function __construct(
        private readonly AbstractWidget $body,
        private readonly AbstractWidget $footer,
    ) {
        $this->attachChild($this->body);
        $this->attachChild($this->footer);
    }

    public function expandVertically(bool $expand): static
    {
        return $this;
    }

    public function isVerticallyExpanded(): bool
    {
        return true;
    }

    public function all(): array
    {
        return [$this->body, $this->footer];
    }

    public function render(RenderContext $context): array
    {
        $widgetContext = $this->getContext();
        $rows = $context->getRows();

        if ($widgetContext === null || $rows <= 0) {
            return [];
        }

        $footer = \array_slice($widgetContext->renderWidget($this->footer, $context->withRows($rows)), 0, max(0, $rows - 1));
        $bodyRows = $rows - \count($footer);

        $body = \array_slice($widgetContext->renderWidget($this->body, $context->withRows($bodyRows)), 0, $bodyRows);
        $body = array_pad($body, $bodyRows, '');

        return [...$body, ...$footer];
    }
}
