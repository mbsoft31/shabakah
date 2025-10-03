<?php

namespace Shabakah\Tests\Support\Fakes;

use ArrayIterator;
use Scholarly\Contracts\Paginator;
use Traversable;

class FakePaginator implements Paginator
{
    /** @var list<array<string, mixed>> */
    private array $items;

    public function __construct(array $items)
    {
        $this->items = array_values($items);
    }

    public function page(): array
    {
        return [
            'items' => $this->items,
            'nextCursor' => null,
        ];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }
}
