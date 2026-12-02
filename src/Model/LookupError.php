<?php

declare(strict_types=1);

namespace Oushodh\Model;

/**
 * Why a ref in a lookup found no medicine. `code` is `not_found` (no medicine has this ID) or `ambiguous` (a display
 * ID in more than one profile: send the UUID).
 */
final readonly class LookupError
{
    public string $code;
    public string $message;

    /** @var array<string, mixed> */
    public array $raw;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->code = Data::string($data, 'code');
        $this->message = Data::string($data, 'message');
        $this->raw = $data;
    }
}
