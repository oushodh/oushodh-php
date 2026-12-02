<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * A short profile of a manufacturer. `reviewed` is false while no person has checked the text.
 */
final readonly class ManufacturerAbout
{
    /** @var list<string> */
    public array $paragraphs;
    public bool $reviewed;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->paragraphs = Data::strings($data, 'paragraphs');
        $this->reviewed = Data::bool($data, 'reviewed');
        $this->raw = $data;
    }
}
