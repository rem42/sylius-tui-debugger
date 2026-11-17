<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\App;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent('app:book_card', template: 'components/book_card.html.twig')]
final class BookCardComponent
{
    public string $title = '';

    public ?int $year = null;
}
