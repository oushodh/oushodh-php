<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * A division or another spelling linked to a manufacturer. `role` is `division` or `name`.
 */
final readonly class ManufacturerName
{
    public string $name;
    public string $role;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->name = Data::string($data, 'name');
        $this->role = Data::string($data, 'role');
        $this->raw = $data;
    }
}
