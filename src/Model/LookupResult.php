<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * The answer to a lookup: one item per ref, in the order sent. A lookup leaves out the monograph.
 */
final readonly class LookupResult
{
    /** @var list<LookupItem> */
    public array $items;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->items = Data::objects($data, 'items', static fn(array $item) => new LookupItem($item));
        $this->raw = $data;
    }
}
