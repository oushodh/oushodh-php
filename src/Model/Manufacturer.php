<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * A manufacturer, under its DGDA register name. A value no source gives is null.
 */
final readonly class Manufacturer
{
    public int $id;
    public string $name;

    /** @var list<ManufacturerName> */
    public array $names;
    public bool $dgdaListed;
    public ?string $address;
    public ?string $licence;
    public ?string $licenceBio;
    public ?string $licenceNonBio;
    public ?string $licenceValidUntil;
    public ?string $dgdaStatus;
    public ?string $medicineType;
    public ?string $website;
    public ?ManufacturerAbout $about;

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
        $about = Data::nullableObject($data, 'about');

        $this->id = Data::int($data, 'id');
        $this->name = Data::string($data, 'name');
        $this->names = Data::objects($data, 'names', static fn(array $item) => new ManufacturerName($item));
        $this->dgdaListed = Data::bool($data, 'dgda_listed');
        $this->address = Data::nullableString($data, 'address');
        $this->licence = Data::nullableString($data, 'licence');
        $this->licenceBio = Data::nullableString($data, 'licence_bio');
        $this->licenceNonBio = Data::nullableString($data, 'licence_non_bio');
        $this->licenceValidUntil = Data::nullableString($data, 'licence_valid_until');
        $this->dgdaStatus = Data::nullableString($data, 'dgda_status');
        $this->medicineType = Data::nullableString($data, 'medicine_type');
        $this->website = Data::nullableString($data, 'website');
        $this->about = $about === null ? null : new ManufacturerAbout($about);
        $this->medicines = Data::int($data, 'medicines');
        $this->updatedAt = Data::string($data, 'updated_at');
        $this->raw = $data;
    }
}
