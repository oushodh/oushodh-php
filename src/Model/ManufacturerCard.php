<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * A manufacturer as lists give it. `getManufacturer()` reads the rest.
 */
final readonly class ManufacturerCard
{
    public int $id;
    public string $name;
    public ?string $medicineType;

    /** how many medicines it makes, divisions included */
    public int $medicines;
    public string $updatedAt;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->id = Data::int($data, 'id');
        $this->name = Data::string($data, 'name');
        $this->medicineType = Data::nullableString($data, 'medicine_type');
        $this->medicines = Data::int($data, 'medicines');
        $this->updatedAt = Data::string($data, 'updated_at');
        $this->raw = $data;
    }
}
