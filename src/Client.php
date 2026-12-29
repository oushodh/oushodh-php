<?php

declare(strict_types=1);

namespace Oushodh;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use Oushodh\Exception\OushodhException;
use Oushodh\Http\Transport;
use Oushodh\Model\LookupResult;
use Oushodh\Model\Manufacturer;
use Oushodh\Model\ManufacturerCard;
use Oushodh\Model\ManufacturerPage;
use Oushodh\Model\Medicine;
use Oushodh\Model\MedicineCard;
use Oushodh\Model\MedicineDetail;
use Oushodh\Model\Meta;
use Oushodh\Model\Page;
use Oushodh\Model\SearchResult;

/**
 * A client for the Oushodh API.
 */
class Client
{
    public const VERSION = '0.6.0';
    public const DEFAULT_BASE_URL = 'https://api.oushodh.dev';

    private string $baseUrl;
    private Transport $transport;

    /**
     * @param string|null                   $apiKey     your key; when null, the OUSHODH_API_KEY env var
     * @param float                         $timeout    seconds to wait for one answer
     * @param int                           $maxRetries retries after a 429, a 5xx or a network error
     * @param ClientInterface|callable|null $http       a Guzzle client, or a Guzzle handler, such as a MockHandler
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        private float $timeout = 30.0,
        private int $maxRetries = 2,
        ClientInterface|callable|null $http = null,
    ) {
        $key = $apiKey ?? getenv('OUSHODH_API_KEY');

        if (!\is_string($key) || $key === '') {
            throw new \InvalidArgumentException('No API key. Pass apiKey, or set the OUSHODH_API_KEY env var.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = new Transport(
            match (true) {
                $http instanceof ClientInterface => $http,
                $http !== null => new GuzzleClient(['handler' => $http]),
                default => new GuzzleClient(),
            },
            $key,
            'oushodh-php/' . self::VERSION,
            $timeout,
            $maxRetries,
            $this->sleep(...),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'timeout' => $this->timeout, 'maxRetries' => $this->maxRetries];
    }

    /**
     * The account the key belongs to. Use it to check that a key works.
     */
    public function meta(): Meta
    {
        return new Meta($this->json('/v1/meta'));
    }

    /**
     * One page of medicines, in the order of their permanent number. Short records, unless `$view` is `full`.
     *
     * @param int|null                      $limit        medicines on one page, 1 to 10
     * @param string|null                   $cursor       the `next` value from the page before
     * @param \DateTimeInterface|string|null $updatedSince only medicines changed at or after this time
     * @param string|null                   $q            only medicines whose brand, generic or manufacturer starts with these words
     * @param string|null                   $generic      only medicines with this generic name, any case
     * @param string|null                   $form         only medicines in this dosage form, any case
     * @param int|null                      $manufacturer only medicines of this manufacturer, by its ID; a division counts under its company
     * @param MedicineType|string|null      $type         only medicines of this register: allopathic, homoeopathic, herbal, ayurvedic or unani
     * @param bool|null                     $dgdaListed   true for medicines on a DGDA register, false for the rest
     * @param 'card'|'full'|null            $view         `card` (the default) for short records, `full` for whole ones on a paid plan
     * @param 'manufacturer'|null           $expand       puts each medicine's whole manufacturer in it, on a paid plan
     *
     * @return ($view is 'full' ? Page<Medicine> : Page<MedicineCard>)
     */
    public function listMedicines(
        ?int $limit = null,
        ?string $cursor = null,
        \DateTimeInterface|string|null $updatedSince = null,
        ?string $q = null,
        ?string $generic = null,
        ?string $form = null,
        ?int $manufacturer = null,
        MedicineType|string|null $type = null,
        ?bool $dgdaListed = null,
        ?string $view = null,
        ?string $expand = null,
    ): Page {
        $query = ['limit' => $limit, 'cursor' => $cursor, 'updated_since' => $this->time($updatedSince), 'q' => $q,
            'generic' => $generic, 'form' => $form, 'manufacturer' => $manufacturer,
            'type' => $this->type($type), 'dgda_listed' => $this->flag($dgdaListed),
            'view' => $view, 'expand' => $expand];

        $data = $this->json('/v1/medicines', $query);

        return $view === 'full'
            ? new Page($data, static fn(array $item) => new Medicine($item))
            : new Page($data, static fn(array $item) => new MedicineCard($item));
    }

    /**
     * Every medicine, page by page, following `next` to the last page. Short records, unless `$view` is `full`.
     *
     * @param 'card'|'full'|null  $view   `card` (the default) for short records, `full` for whole ones on a paid plan
     * @param 'manufacturer'|null $expand puts each medicine's whole manufacturer in it, on a paid plan
     *
     * @return ($view is 'full' ? \Generator<int, Medicine> : \Generator<int, MedicineCard>)
     */
    public function medicines(
        ?int $limit = null,
        ?string $cursor = null,
        \DateTimeInterface|string|null $updatedSince = null,
        ?string $q = null,
        ?string $generic = null,
        ?string $form = null,
        ?int $manufacturer = null,
        MedicineType|string|null $type = null,
        ?bool $dgdaListed = null,
        ?string $view = null,
        ?string $expand = null,
    ): \Generator {
        do {
            $page = $this->listMedicines($limit, $cursor, $updatedSince, $q, $generic, $form, $manufacturer, $type, $dgdaListed, $view, $expand);

            foreach ($page->items as $medicine) {
                yield $medicine;
            }

            $cursor = $page->next;
        } while ($cursor !== null);
    }

    /**
     * The best matches for a person typing a name, best match first. Short records, unless `$view` is `full`.
     *
     * @param int|null                 $limit        most medicines to return, 1 to 10
     * @param int|null                 $offset       matches to skip, from 0, to page through them
     * @param string|null              $form         only medicines in this dosage form, any case
     * @param int|null                 $manufacturer only medicines of this manufacturer, by its ID
     * @param MedicineType|string|null $type         only medicines of this register
     * @param bool|null                $dgdaListed   true for medicines on a DGDA register, false for the rest
     * @param 'card'|'full'|null       $view         `card` (the default) for short records, `full` for whole ones on a paid plan
     * @param 'manufacturer'|null      $expand       puts each medicine's whole manufacturer in it, on a paid plan
     *
     * @return ($view is 'full' ? SearchResult<Medicine> : SearchResult<MedicineCard>)
     */
    public function search(
        string $q,
        ?int $limit = null,
        ?int $offset = null,
        ?string $form = null,
        ?int $manufacturer = null,
        MedicineType|string|null $type = null,
        ?bool $dgdaListed = null,
        ?string $view = null,
        ?string $expand = null,
    ): SearchResult {
        $data = $this->json('/v1/medicines/search', [
            'q' => $q,
            'limit' => $limit,
            'offset' => $offset,
            'form' => $form,
            'manufacturer' => $manufacturer,
            'type' => $this->type($type),
            'dgda_listed' => $this->flag($dgdaListed),
            'view' => $view,
            'expand' => $expand,
        ]);

        return $view === 'full'
            ? new SearchResult($data, static fn(array $item) => new Medicine($item))
            : new SearchResult($data, static fn(array $item) => new MedicineCard($item));
    }

    /**
     * Exact lookup by GTIN. The API validates the check digit and returns reviewed package matches only, as whole records.
     * `$expand = 'manufacturer'` needs a paid plan: a free key gets `403 plan_required`.
     *
     * @return SearchResult<Medicine>
     */
    public function searchByBarcode(
        string $code,
        ?int $limit = null,
        ?int $offset = null,
        ?string $expand = null,
    ): SearchResult {
        return new SearchResult($this->json('/v1/medicines/barcode', [
            'code' => $code,
            'limit' => $limit,
            'offset' => $offset,
            'expand' => $expand,
        ]), static fn(array $item) => new Medicine($item));
    }

    /**
     * One medicine, with its monograph, by its ID in any profile, an old ID or its UUID.
     *
     * @param 'manufacturer'|null $expand puts each medicine's whole manufacturer in it, on a paid plan
     */
    public function getMedicine(string $ref, ?string $expand = null): MedicineDetail
    {
        return new MedicineDetail($this->json('/v1/medicines/' . rawurlencode($ref), ['expand' => $expand]));
    }

    /**
     * Up to 10 medicines by ID in one call, an old ID or a UUID. The answer keeps the order of `$refs`, has no
     * monograph, and gives each ref its medicine or an error (`not_found`, `ambiguous`). Each ref counts as one
     * request against your minute and month. A count outside 1 to 10 is answered `400`.
     *
     * @param list<string>        $refs
     * @param 'manufacturer'|null $expand puts each medicine's whole manufacturer in it, on a paid plan
     */
    public function lookupMedicines(array $refs, ?string $expand = null): LookupResult
    {
        return new LookupResult($this->json('/v1/medicines/lookup', ['expand' => $expand], ['refs' => $refs]));
    }

    /**
     * One page of manufacturers, in the order of their permanent number. Short records, unless `$view` is `full`.
     *
     * @param int|null                      $limit        manufacturers on one page, 1 to 10
     * @param string|null                   $cursor       the `next` value from the page before
     * @param \DateTimeInterface|string|null $updatedSince only manufacturers changed at or after this time
     * @param 'card'|'full'|null            $view         `card` (the default) for short records, `full` for whole ones on a paid plan
     *
     * @return ($view is 'full' ? ManufacturerPage<Manufacturer> : ManufacturerPage<ManufacturerCard>)
     */
    public function listManufacturers(
        ?int $limit = null,
        ?string $cursor = null,
        \DateTimeInterface|string|null $updatedSince = null,
        ?string $view = null,
    ): ManufacturerPage {
        $query = ['limit' => $limit, 'cursor' => $cursor, 'updated_since' => $this->time($updatedSince), 'view' => $view];

        $data = $this->json('/v1/manufacturers', $query);

        return $view === 'full'
            ? new ManufacturerPage($data, static fn(array $item) => new Manufacturer($item))
            : new ManufacturerPage($data, static fn(array $item) => new ManufacturerCard($item));
    }

    /**
     * Every manufacturer, page by page, following `next` to the last page. Short records, unless `$view` is `full`.
     *
     * @param 'card'|'full'|null $view `card` (the default) for short records, `full` for whole ones on a paid plan
     *
     * @return ($view is 'full' ? \Generator<int, Manufacturer> : \Generator<int, ManufacturerCard>)
     */
    public function manufacturers(
        ?int $limit = null,
        ?string $cursor = null,
        \DateTimeInterface|string|null $updatedSince = null,
        ?string $view = null,
    ): \Generator {
        do {
            $page = $this->listManufacturers($limit, $cursor, $updatedSince, $view);

            foreach ($page->items as $manufacturer) {
                yield $manufacturer;
            }

            $cursor = $page->next;
        } while ($cursor !== null);
    }

    /**
     * One manufacturer by its ID, such as a medicine's `manufacturer->id`.
     */
    public function getManufacturer(int $id): Manufacturer
    {
        return new Manufacturer($this->json('/v1/manufacturers/' . $id));
    }

    /**
     * The address of a picture, such as `<sha256>.jpg`, `.png` or `.webp`. It needs no key.
     */
    public function imageUrl(string $file): string
    {
        return $this->baseUrl . '/v1/images/' . rawurlencode($file);
    }

    /**
     * The bytes of a picture (JPEG, PNG or WebP). The request sends no key.
     */
    public function getImage(string $file): string
    {
        return (string) $this->transport->get($this->imageUrl($file), [], false)->getBody();
    }

    /**
     * Waits before a retry. Tests override it.
     */
    protected function sleep(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }

    private function type(MedicineType|string|null $type): ?string
    {
        return $type instanceof MedicineType ? $type->value : $type;
    }

    private function flag(?bool $value): ?string
    {
        return $value === null ? null : ($value ? 'true' : 'false');
    }

    private function time(\DateTimeInterface|string|null $time): ?string
    {
        if ($time instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($time)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z');
        }

        return $time;
    }

    /**
     * @param array<string, int|string|null> $query
     * @param array<string, mixed>|null      $body  when set, the call is a POST with this JSON body
     *
     * @return array<string, mixed>
     */
    private function json(string $path, array $query = [], ?array $body = null): array
    {
        $response = $body === null
            ? $this->transport->get($this->baseUrl . $path, $query, true)
            : $this->transport->post($this->baseUrl . $path, $query, $body);
        $text = (string) $response->getBody();

        try {
            $data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new OushodhException('The API answered with a body that is not JSON.', null, null, $e);
        }

        if (!\is_array($data)) {
            throw new OushodhException('The API answered with a body that is not a JSON object.');
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
