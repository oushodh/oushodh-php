<?php

declare(strict_types=1);

namespace Oushodh\Model;

use Oushodh\MedicineType;

/**
 * One medicine: one brand in one strength and dosage form, with every field. A value no source gives is null.
 */
readonly class Medicine extends MedicineCard
{
    /** The brand to show people. The API always sends it; null only if an older answer lacks it. */
    public ?string $displayBrand;
    public ?string $category;

    /** @var list<string> */
    public array $images;
    public ?string $unit;
    public ?string $size;
    public ?string $priceSource;

    /** @var list<UnitPrice> */
    public array $unitPrices;
    public Prices $prices;
    public ?string $descriptionEn;
    public ?string $descriptionBn;
    public bool $dgdaListed;
    public ?MedicineType $medicineType;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data);

        $type = Data::nullableString($data, 'medicine_type');

        $this->displayBrand = Data::nullableString($data, 'display_brand');
        $this->category = Data::nullableString($data, 'category');
        $this->images = Data::strings($data, 'images');
        $this->unit = Data::nullableString($data, 'unit');
        $this->size = Data::nullableString($data, 'size');
        $this->priceSource = Data::nullableString($data, 'price_source');
        $this->unitPrices = Data::objects($data, 'unit_prices', static fn(array $item) => new UnitPrice($item));
        $this->prices = new Prices(Data::object($data, 'prices'));
        $this->descriptionEn = Data::nullableString($data, 'description_en');
        $this->descriptionBn = Data::nullableString($data, 'description_bn');
        $this->dgdaListed = Data::bool($data, 'dgda_listed');
        // tryFrom: a register added later reads as null here and stays in `raw`.
        $this->medicineType = $type === null ? null : MedicineType::tryFrom($type);
    }
}
