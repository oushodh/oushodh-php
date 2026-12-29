<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * One page of manufacturers. Pass `next` back as the cursor for the next page; it is null on the last page.
 * `total` is how many manufacturers match, across all pages.
 *
 * @template T of ManufacturerCard|Manufacturer
 */
final readonly class ManufacturerPage
{
    /** @var list<T> */
    public array $items;
    public ?string $next;
    public int $total;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed>              $data
     * @param callable(array<string, mixed>): T $make
     */
    public function __construct(array $data, callable $make)
    {
        $this->items = Data::objects($data, 'items', $make);
        $this->next = Data::nullableString($data, 'next');
        $this->total = Data::int($data, 'total');
        $this->raw = $data;
    }
}
