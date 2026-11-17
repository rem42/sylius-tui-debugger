<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\App;

use Sylius\Resource\Model\ResourceInterface;

class Book implements ResourceInterface
{
    public ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
