<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * The best matches first, at most `limit`. `total` counts every match, including those past `limit`.
 *
 * @template T of MedicineCard
 */
final readonly class SearchResult
{
    /** @var list<T> */
    public array $items;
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
        $this->total = Data::int($data, 'total');
        $this->raw = $data;
    }
}
