<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * One page of manufacturers. Pass `next` back as the cursor for the next page; it is null on the last page.
 * `total` is how many manufacturers match, across all pages.
 */
final readonly class ManufacturerPage
{
    /** @var list<Manufacturer> */
    public array $items;
    public ?string $next;
    public int $total;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->items = Data::objects($data, 'items', static fn(array $item) => new Manufacturer($item));
        $this->next = Data::nullableString($data, 'next');
        $this->total = Data::int($data, 'total');
        $this->raw = $data;
    }
}
