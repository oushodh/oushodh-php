<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * The answer for one ref in a lookup: the medicine, or null with an `error`.
 */
final readonly class LookupItem
{
    public string $ref;
    public ?Medicine $medicine;
    public ?LookupError $error;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $medicine = Data::nullableObject($data, 'medicine');
        $error = Data::nullableObject($data, 'error');

        $this->ref = Data::string($data, 'ref');
        $this->medicine = $medicine === null ? null : new Medicine($medicine);
        $this->error = $error === null ? null : new LookupError($error);
        $this->raw = $data;
    }
}
