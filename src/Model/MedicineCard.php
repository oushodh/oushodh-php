<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * A medicine as lists and name search give it. `getMedicine()` reads the rest. A value no source gives is null.
 *
 * `raw` holds the whole object as the API sent it, fields this version does not know included.
 */
readonly class MedicineCard
{
    public string $id;
    public string $uuid;
    public string $productName;
    public string $brand;
    public ?string $strength;
    public ?string $dosageForm;
    public ?string $genericName;
    public ?Manufacturer $manufacturer;

    /** MRP in BDT of what `pricePer` names. Both are null when the medicine has a price for each size. */
    public ?float $price;
    public ?string $pricePer;
    public ?string $productImage;
    public string $lastUpdated;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $manufacturer = Data::nullableObject($data, 'manufacturer');

        $this->id = Data::string($data, 'id');
        $this->uuid = Data::string($data, 'uuid');
        $this->productName = Data::string($data, 'product_name');
        $this->brand = Data::string($data, 'brand');
        $this->strength = Data::nullableString($data, 'strength');
        $this->dosageForm = Data::nullableString($data, 'dosage_form');
        $this->genericName = Data::nullableString($data, 'generic_name');
        $this->manufacturer = $manufacturer === null ? null : new Manufacturer($manufacturer);
        $this->price = Data::nullableNumber($data, 'price');
        $this->pricePer = Data::nullableString($data, 'price_per');
        $this->productImage = Data::nullableString($data, 'product_image');
        $this->lastUpdated = Data::string($data, 'last_updated');
        $this->raw = $data;
    }
}
