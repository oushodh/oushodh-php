<?php

declare(strict_types=1);

namespace Oushodh\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Oushodh\Client;
use Oushodh\ErrorCode;
use Oushodh\Exception\AuthenticationException;
use Oushodh\Exception\BadRequestException;
use Oushodh\Exception\ConnectionException;
use Oushodh\Exception\NotFoundException;
use Oushodh\Exception\OushodhException;
use Oushodh\Exception\PlanException;
use Oushodh\Exception\RateLimitException;
use Oushodh\Exception\ServerException;
use Oushodh\MedicineType;
use Oushodh\Model\Manufacturer;
use Oushodh\Model\ManufacturerCard;
use Oushodh\Model\MedicineCard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class ClientTest extends TestCase
{
    private const KEY = 'oush_test_123';

    /** @var list<RequestInterface> */
    private array $history = [];

    /** @var list<int> */
    private array $sleeps = [];

    protected function tearDown(): void
    {
        putenv('OUSHODH_API_KEY');
    }

    public function testMetaSendsTheKeyAndUserAgent(): void
    {
        $client = $this->client([$this->json(['client' => 'acme', 'id_profile' => 'default', 'medicines' => 5000, 'last_import' => null])]);

        $meta = $client->meta();
        $request = $this->request(0);

        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.oushodh.dev/v1/meta', (string) $request->getUri());
        self::assertSame('Bearer ' . self::KEY, $request->getHeaderLine('Authorization'));
        self::assertSame('oushodh-php/' . Client::VERSION, $request->getHeaderLine('User-Agent'));
        self::assertSame('acme', $meta->client);
        self::assertSame('default', $meta->idProfile);
        self::assertSame(5000, $meta->medicines);
        self::assertNull($meta->lastImport);
    }

    public function testListMedicinesSendsEveryParameter(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine()], 'next' => 'abc', 'total' => 1])]);

        $page = $client->listMedicines(limit: 50, cursor: 'c1', updatedSince: '2026-11-08T09:30:00Z', q: 'napa');
        $request = $this->request(0);

        self::assertSame('/v1/medicines', $request->getUri()->getPath());
        self::assertSame(
            ['limit' => '50', 'cursor' => 'c1', 'updated_since' => '2026-11-08T09:30:00Z', 'q' => 'napa'],
            $this->query($request),
        );
        self::assertSame('abc', $page->next);
        self::assertSame(1, $page->total);
        self::assertSame('MED-012933', $page->items[0]->id);
    }

    public function testListMedicinesSendsTheFiltersOnlyWhenSet(): void
    {
        $client = $this->client([
            $this->json(['items' => [], 'next' => null, 'total' => 0]),
            $this->json(['items' => [], 'next' => null, 'total' => 0]),
        ]);

        $client->listMedicines(generic: 'Paracetamol', form: 'Tablet', manufacturer: 7);
        $client->listMedicines(limit: 5);

        self::assertSame(['generic' => 'Paracetamol', 'form' => 'Tablet', 'manufacturer' => '7'], $this->query($this->request(0)));
        self::assertSame(['limit' => '5'], $this->query($this->request(1)));
    }

    public function testMedicinesPassesTheFiltersOnEveryPage(): void
    {
        $client = $this->client([
            $this->json(['items' => [$this->medicine()], 'next' => 'c2', 'total' => 2]),
            $this->json(['items' => [$this->medicine()], 'next' => null, 'total' => 2]),
        ]);

        self::assertCount(2, iterator_to_array($client->medicines(generic: 'Paracetamol', manufacturer: 7), false));
        self::assertEquals(['generic' => 'Paracetamol', 'manufacturer' => '7', 'cursor' => 'c2'], $this->query($this->request(1)));
    }

    public function testManufacturerOfAMedicineIsTheObjectOrNull(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine(['manufacturer' => $this->manufacturer()]), $this->medicine()], 'next' => null, 'total' => 2])]);

        $items = $client->listMedicines(expand: 'manufacturer')->items;

        self::assertInstanceOf(Manufacturer::class, $items[0]->manufacturer);
        self::assertSame(7, $items[0]->manufacturer->id);
        self::assertSame('Beximco Pharmaceuticals PLC.', $items[0]->manufacturer->name);
        self::assertSame('Beximco Pharma Division', $items[0]->manufacturer->names[0]->name ?? null);
        self::assertSame(['A line.'], $items[0]->manufacturer->about?->paragraphs);
        self::assertNull($items[1]->manufacturer);
    }

    public function testAMedicineCarriesTheShortManufacturerTheApiSendsByDefault(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine(['manufacturer' => ['id' => 7, 'name' => 'Beximco Pharmaceuticals PLC.']])], 'next' => null, 'total' => 1])]);

        $maker = $client->listMedicines()->items[0]->manufacturer;

        self::assertSame(7, $maker?->id);
        self::assertSame('Beximco Pharmaceuticals PLC.', $maker->name);
        self::assertNull($maker->names);
        self::assertNull($maker->dgdaListed);
        self::assertNull($maker->medicines);
        self::assertNull($maker->updatedAt);
    }

    public function testLookupMedicinesPostsRefsAndParsesFoundAndMissing(): void
    {
        $client = $this->client([$this->json(['items' => [
            ['ref' => 'MED-012933', 'medicine' => $this->medicine()],
            ['ref' => 'MED-1', 'medicine' => null, 'error' => ['code' => 'not_found', 'message' => 'No medicine has this ID.']],
        ]])]);

        $result = $client->lookupMedicines(['MED-012933', 'MED-1']);
        $request = $this->request(0);

        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v1/medicines/lookup', $request->getUri()->getPath());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('Bearer ' . self::KEY, $request->getHeaderLine('Authorization'));
        self::assertSame('{"refs":["MED-012933","MED-1"]}', (string) $request->getBody());
        self::assertSame('Napa 500 mg Tablet', $result->items[0]->medicine?->productName);
        self::assertNull($result->items[0]->error);
        self::assertSame('MED-1', $result->items[1]->ref);
        self::assertNull($result->items[1]->medicine);
        self::assertSame('not_found', $result->items[1]->error?->code);
    }

    public function testLookupMedicinesIsRetriedLikeAGet(): void
    {
        $client = $this->client([
            $this->error(500, 'internal'),
            $this->json(['items' => []]),
        ]);

        self::assertSame([], $client->lookupMedicines(['MED-1'])->items);
        self::assertCount(2, $this->history);
        self::assertSame('{"refs":["MED-1"]}', (string) $this->request(1)->getBody());
    }

    public function testListManufacturersParsesAPage(): void
    {
        $client = $this->client([$this->json(['items' => [$this->manufacturer()], 'next' => 'm2', 'total' => 40])]);

        $page = $client->listManufacturers(limit: 10, cursor: 'c1', updatedSince: new \DateTimeImmutable('2026-11-08T15:30:00+06:00'), view: 'full');
        $request = $this->request(0);

        self::assertSame('/v1/manufacturers', $request->getUri()->getPath());
        self::assertSame(['limit' => '10', 'cursor' => 'c1', 'updated_since' => '2026-11-08T09:30:00Z', 'view' => 'full'], $this->query($request));
        self::assertSame('m2', $page->next);
        self::assertSame(40, $page->total);

        $maker = $page->items[0];

        self::assertSame(7, $maker->id);
        self::assertSame('Beximco Pharmaceuticals PLC.', $maker->name);
        self::assertSame('division', $maker->names[0]->role ?? null);
        self::assertSame('Beximco Pharma Division', $maker->names[0]->name ?? null);
        self::assertTrue($maker->dgdaListed);
        self::assertNull($maker->licenceBio);
        self::assertSame('allopathic', $maker->medicineType);
        self::assertSame(['A line.'], $maker->about?->paragraphs);
        self::assertFalse($maker->about->reviewed);
        self::assertSame(120, $maker->medicines);
    }

    public function testManufacturersFollowsNext(): void
    {
        $client = $this->client([
            $this->json(['items' => [$this->manufacturer()], 'next' => 'm2', 'total' => 2]),
            $this->json(['items' => [$this->manufacturer(['id' => 8, 'about' => null])], 'next' => null, 'total' => 2]),
        ]);

        $makers = iterator_to_array($client->manufacturers(view: 'full'), false);

        self::assertSame([7, 8], [$makers[0]->id, $makers[1]->id]);
        self::assertNull($makers[1]->about);
        self::assertSame(['cursor' => 'm2', 'view' => 'full'], $this->query($this->request(1)));
    }

    public function testGetManufacturer(): void
    {
        $client = $this->client([$this->json($this->manufacturer())]);

        self::assertSame(7, $client->getManufacturer(7)->id);
        self::assertSame('/v1/manufacturers/7', $this->request(0)->getUri()->getPath());
    }

    public function testListMedicinesLeavesOutUnsetParameters(): void
    {
        $client = $this->client([$this->json(['items' => [], 'next' => null, 'total' => 0])]);

        $client->listMedicines();

        self::assertSame('', $this->request(0)->getUri()->getQuery());
    }

    public function testUpdatedSinceTakesADateTimeInUtc(): void
    {
        $client = $this->client([$this->json(['items' => [], 'next' => null, 'total' => 0])]);

        $client->listMedicines(updatedSince: new \DateTimeImmutable('2026-11-08T15:30:00+06:00'));

        self::assertSame('2026-11-08T09:30:00Z', $this->query($this->request(0))['updated_since']);
    }

    public function testMedicineFieldsAndUnknownFieldsAreKept(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine(['new_field' => 'kept'])], 'next' => null, 'total' => 1])]);

        $medicine = $client->listMedicines(view: 'full')->items[0];

        self::assertSame('Napa 500 mg Tablet', $medicine->productName);
        self::assertSame(MedicineType::Allopathic, $medicine->medicineType);
        self::assertTrue($medicine->dgdaListed);
        self::assertSame(1.2, $medicine->price);
        self::assertSame('BDT', $medicine->prices->currency);
        self::assertSame(1.2, $medicine->prices->unit?->amount);
        self::assertSame(10.0, $medicine->prices->strip?->units);
        self::assertSame("30's pack", $medicine->prices->packs[0]->label);
        self::assertNull($medicine->prices->packs[0]->units);
        self::assertSame('15 gm in Tube Pack', $medicine->unitPrices[0]->size);
        self::assertSame('kept', $medicine->raw['new_field']);
    }

    public function testSearchSendsQAndLimit(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine()], 'total' => 7])]);

        $result = $client->search('napa', 5);
        $request = $this->request(0);

        self::assertSame('/v1/medicines/search', $request->getUri()->getPath());
        self::assertSame(['q' => 'napa', 'limit' => '5'], $this->query($request));
        self::assertSame(7, $result->total);
        self::assertCount(1, $result->items);
    }

    public function testSearchSendsOffsetAndFiltersOnlyWhenSet(): void
    {
        $empty = $this->json(['items' => [], 'total' => 0]);
        $client = $this->client([$empty, $empty, $this->json(['items' => [], 'total' => 0])]);

        $client->search('napa', 10, 20, 'Tablet', 42, MedicineType::Allopathic, false);
        $client->search('napa', dgdaListed: true, type: 'unani');
        $client->search('napa');

        self::assertSame(
            ['q' => 'napa', 'limit' => '10', 'offset' => '20', 'form' => 'Tablet', 'manufacturer' => '42', 'type' => 'allopathic', 'dgda_listed' => 'false'],
            $this->query($this->request(0)),
        );
        self::assertSame(['q' => 'napa', 'type' => 'unani', 'dgda_listed' => 'true'], $this->query($this->request(1)));
        self::assertSame('q=napa', $this->request(2)->getUri()->getQuery());
    }

    public function testListMedicinesSendsTypeAndDgdaListed(): void
    {
        $page = ['items' => [], 'next' => null, 'total' => 0];
        $client = $this->client([$this->json($page), $this->json($page)]);

        $client->listMedicines(type: MedicineType::Herbal, dgdaListed: true);
        iterator_to_array($client->medicines(type: 'unani', dgdaListed: false), false);

        self::assertSame(['type' => 'herbal', 'dgda_listed' => 'true'], $this->query($this->request(0)));
        self::assertSame(['type' => 'unani', 'dgda_listed' => 'false'], $this->query($this->request(1)));
    }

    public function testDisplayBrandIsPresentNullOrAbsent(): void
    {
        $absent = $this->medicine();
        unset($absent['display_brand']);
        $client = $this->client([$this->json(['items' => [
            $this->medicine(['display_brand' => 'Napa Extra']),
            $this->medicine(['display_brand' => null]),
            $absent,
        ], 'total' => 3])]);

        $items = $client->search('napa', view: 'full')->items;

        self::assertSame('Napa Extra', $items[0]->displayBrand);
        self::assertNull($items[1]->displayBrand);
        self::assertNull($items[2]->displayBrand);
    }

    public function testListsAndSearchGiveCards(): void
    {
        $card = ['id' => 'MED-012933', 'uuid' => '01a1ba6f-f4d6-7143-ac84-9376f520eef8', 'product_name' => 'Napa 500 mg Tablet',
            'brand' => 'Napa', 'strength' => '500 mg', 'dosage_form' => 'Tablet', 'generic_name' => 'Paracetamol',
            'manufacturer' => ['id' => 7, 'name' => 'Beximco Pharmaceuticals PLC.'], 'price' => 1.2, 'price_per' => 'unit',
            'product_image' => null, 'last_updated' => '2026-11-09T15:27:34Z'];
        $manufacturer = ['id' => 7, 'name' => 'Beximco Pharmaceuticals PLC.', 'medicine_type' => 'allopathic', 'medicines' => 120,
            'updated_at' => '2026-11-09T15:27:34Z'];
        $client = $this->client([
            $this->json(['items' => [$card, $this->medicine()], 'next' => null, 'total' => 2]),
            $this->json(['items' => [$card], 'total' => 1]),
            $this->json(['items' => [$manufacturer, $this->manufacturer()], 'next' => null, 'total' => 2]),
        ]);

        $medicines = iterator_to_array($client->medicines(), false);
        $found = $client->search('napa')->items[0];
        $manufacturers = iterator_to_array($client->manufacturers(), false);

        self::assertSame(MedicineCard::class, $medicines[0]::class);
        self::assertSame(MedicineCard::class, $medicines[1]::class);
        self::assertSame('500 mg', $found->strength);
        self::assertSame(1.2, $found->price);
        self::assertSame('unit', $found->pricePer);
        self::assertNull($found->productImage);
        self::assertSame(7, $found->manufacturer?->id);
        self::assertNull($found->manufacturer->dgdaListed);
        self::assertSame(ManufacturerCard::class, $manufacturers[1]::class);
        self::assertSame(120, $manufacturers[0]->medicines);
        self::assertSame('', $this->request(0)->getUri()->getQuery());
    }

    public function testViewAndExpandAreSent(): void
    {
        $page = ['items' => [$this->medicine(['manufacturer' => $this->manufacturer()])], 'next' => null, 'total' => 1];
        $client = $this->client([$this->json($page), $this->json($page), $this->json($page['items'][0]), $this->json(['items' => []])]);

        $medicines = iterator_to_array($client->medicines(view: 'full', expand: 'manufacturer'), false);
        $found = $client->search('napa', view: 'full', expand: 'manufacturer')->items[0];
        $client->getMedicine('MED-012933', expand: 'manufacturer');
        $client->lookupMedicines(['MED-012933'], expand: 'manufacturer');

        self::assertSame('BDT', $medicines[0]->prices->currency);
        self::assertTrue($found->manufacturer?->dgdaListed);
        self::assertSame('view=full&expand=manufacturer', $this->request(0)->getUri()->getQuery());
        self::assertSame('q=napa&view=full&expand=manufacturer', $this->request(1)->getUri()->getQuery());
        self::assertSame('expand=manufacturer', $this->request(2)->getUri()->getQuery());
        self::assertSame('expand=manufacturer', $this->request(3)->getUri()->getQuery());
        self::assertSame('{"refs":["MED-012933"]}', (string) $this->request(3)->getBody());
    }

    public function testSearchByBarcodeSendsCodeAndOptions(): void
    {
        $client = $this->client([$this->json(['items' => [$this->medicine()], 'total' => 1])]);

        $result = $client->searchByBarcode('036000291452', 5, 10, 'manufacturer');
        $request = $this->request(0);

        self::assertSame('/v1/medicines/barcode', $request->getUri()->getPath());
        self::assertSame(['code' => '036000291452', 'limit' => '5', 'offset' => '10', 'expand' => 'manufacturer'], $this->query($request));
        self::assertSame(1, $result->total);
    }

    public function testGetMedicineReadsTheMonograph(): void
    {
        $monograph = ['source' => 'source_a', 'indications' => 'Fever', 'composition' => null, 'pharmacology' => null,
            'dosage' => null, 'interactions' => null, 'contraindications' => null, 'side_effects' => null,
            'pregnancy_lactation' => null, 'precautions' => null, 'overdose' => null, 'storage' => null];
        $client = $this->client([$this->json($this->medicine(['monograph' => $monograph]))]);

        $medicine = $client->getMedicine('MED 1/2');

        self::assertSame('/v1/medicines/MED%201%2F2', $this->request(0)->getUri()->getPath());
        self::assertSame('source_a', $medicine->monograph?->source);
        self::assertSame('Fever', $medicine->monograph->indications);
    }

    public function testGetMedicineWithNoMonograph(): void
    {
        $client = $this->client([$this->json($this->medicine(['monograph' => null]))]);

        self::assertNull($client->getMedicine('MED-012933')->monograph);
    }

    public function testMedicinesPagesToTheEnd(): void
    {
        $client = $this->client([
            $this->json(['items' => [$this->medicine(['id' => 'A']), $this->medicine(['id' => 'B'])], 'next' => 'p2', 'total' => 3]),
            $this->json(['items' => [$this->medicine(['id' => 'C'])], 'next' => null, 'total' => 3]),
        ]);

        $ids = [];

        foreach ($client->medicines(limit: 2, updatedSince: '2026-11-08T09:30:00Z') as $medicine) {
            $ids[] = $medicine->id;
        }

        self::assertSame(['A', 'B', 'C'], $ids);
        self::assertCount(2, $this->history);
        self::assertArrayNotHasKey('cursor', $this->query($this->request(0)));
        self::assertSame(
            ['limit' => '2', 'cursor' => 'p2', 'updated_since' => '2026-11-08T09:30:00Z'],
            $this->query($this->request(1)),
        );
    }

    /**
     * @param class-string<OushodhException> $class
     */
    #[DataProvider('errors')]
    public function testErrorFamilies(int $status, string $code, string $class): void
    {
        $client = $this->client([$this->error($status, $code)], maxRetries: 0);

        try {
            $client->getMedicine('MED-1');
            self::fail('No exception');
        } catch (OushodhException $e) {
            self::assertInstanceOf($class, $e);
            self::assertSame($status, $e->status);
            self::assertSame(ErrorCode::from($code), $e->errorCode);
            self::assertSame('Something about ' . $code, $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{int, string, class-string<OushodhException>}>
     */
    public static function errors(): iterable
    {
        yield '400' => [400, 'bad_request', BadRequestException::class];
        yield '401' => [401, 'unauthorized', AuthenticationException::class];
        yield '403 plan_expired' => [403, 'plan_expired', PlanException::class];
        yield '404' => [404, 'not_found', NotFoundException::class];
        yield '429' => [429, 'rate_limited', RateLimitException::class];
        yield '500' => [500, 'internal', ServerException::class];
    }

    public function testAnUnknownErrorCodeStillThrowsByStatus(): void
    {
        $client = $this->client([$this->error(403, 'plan_limit')], maxRetries: 0);

        try {
            $client->getMedicine('MED-1');
            self::fail('No exception');
        } catch (PlanException $e) {
            self::assertSame(403, $e->status);
            self::assertNull($e->errorCode);
        }
    }

    public function testAnErrorBodyThatIsNotJson(): void
    {
        $client = $this->client([new Response(502, [], '<html>Bad gateway</html>')], maxRetries: 0);

        try {
            $client->meta();
            self::fail('No exception');
        } catch (ServerException $e) {
            self::assertSame(502, $e->status);
            self::assertNull($e->errorCode);
            self::assertSame('HTTP 502', $e->getMessage());
        }
    }

    public function testA429ThatIsNotRateLimitedIsNotRetried(): void
    {
        $client = $this->client([new Response(429, ['Retry-After' => '5'], 'Too many')]);

        try {
            $client->meta();
            self::fail('No exception');
        } catch (RateLimitException $e) {
            self::assertNull($e->errorCode);
            self::assertSame(5, $e->retryAfter);
        }

        self::assertSame([], $this->sleeps);
        self::assertCount(1, $this->history);
    }

    public function testRateLimitWaitsRetryAfterThenSucceeds(): void
    {
        $client = $this->client([
            $this->error(429, 'rate_limited', ['Retry-After' => '3']),
            $this->json(['client' => 'acme', 'id_profile' => 'default', 'medicines' => 1, 'last_import' => null]),
        ]);

        self::assertSame('acme', $client->meta()->client);
        self::assertSame([3000], $this->sleeps);
        self::assertCount(2, $this->history);
    }

    public function testRateLimitGivesUpAfterMaxRetries(): void
    {
        $client = $this->client([
            $this->error(429, 'rate_limited', ['Retry-After' => '1']),
            $this->error(429, 'rate_limited', ['Retry-After' => '1']),
            $this->error(429, 'rate_limited', ['Retry-After' => '7']),
        ]);

        try {
            $client->meta();
            self::fail('No exception');
        } catch (RateLimitException $e) {
            self::assertSame(7, $e->retryAfter);
            self::assertSame(ErrorCode::RateLimited, $e->errorCode);
        }

        self::assertSame([1000, 1000], $this->sleeps);
        self::assertCount(3, $this->history);
    }

    public function testDailyCodesAreNotRetried(): void
    {
        foreach (['daily_page_limit', 'daily_search_limit', 'sweep_paused', 'daily_limit'] as $code) {
            $this->sleeps = [];
            $client = $this->client([$this->error(429, $code, ['Retry-After' => '43200'])]);

            try {
                $client->meta();
                self::fail('No exception');
            } catch (RateLimitException $e) {
                self::assertSame(ErrorCode::from($code), $e->errorCode);
                self::assertSame(43200, $e->retryAfter);
            }

            self::assertSame([], $this->sleeps);
        }
    }

    public function testQuotaExceededIsNotRetried(): void
    {
        $client = $this->client([$this->error(429, 'quota_exceeded', ['Retry-After' => '86400'])]);

        try {
            $client->meta();
            self::fail('No exception');
        } catch (RateLimitException $e) {
            self::assertSame(ErrorCode::QuotaExceeded, $e->errorCode);
            self::assertSame(86400, $e->retryAfter);
        }

        self::assertSame([], $this->sleeps);
        self::assertCount(1, $this->history);
    }

    public function testServerErrorIsRetriedThenSucceeds(): void
    {
        $client = $this->client([
            $this->error(500, 'internal'),
            $this->error(503, 'internal'),
            $this->json(['client' => 'acme', 'id_profile' => 'default', 'medicines' => 1, 'last_import' => null]),
        ]);

        self::assertSame('acme', $client->meta()->client);
        self::assertCount(2, $this->sleeps);
        self::assertGreaterThanOrEqual(500, $this->sleeps[0]);
        self::assertLessThanOrEqual(750, $this->sleeps[0]);
        self::assertGreaterThanOrEqual(1000, $this->sleeps[1]);
        self::assertLessThanOrEqual(1250, $this->sleeps[1]);
    }

    public function testNotFoundIsNotRetried(): void
    {
        $client = $this->client([$this->error(404, 'not_found')]);

        $this->expectException(NotFoundException::class);

        try {
            $client->getMedicine('MED-999999');
        } finally {
            self::assertCount(1, $this->history);
            self::assertSame([], $this->sleeps);
        }
    }

    public function testNetworkErrorIsRetriedThenThrown(): void
    {
        $fail = static fn(RequestInterface $request) => new ConnectException('Connection timed out', $request);
        $client = $this->client([$fail, $fail, $fail]);

        try {
            $client->meta();
            self::fail('No exception');
        } catch (ConnectionException $e) {
            self::assertNull($e->status);
            self::assertStringContainsString('Connection timed out', $e->getMessage());
        }

        self::assertCount(3, $this->history);
        self::assertCount(2, $this->sleeps);
    }

    public function testImagesAreFetchedWithoutTheKey(): void
    {
        $file = str_repeat('a', 64) . '.jpg';
        $client = $this->client([new Response(200, ['Content-Type' => 'image/jpeg'], "\xFF\xD8\xFFjpeg")]);

        $bytes = $client->getImage($file);
        $request = $this->request(0);

        self::assertSame("\xFF\xD8\xFFjpeg", $bytes);
        self::assertSame('https://api.oushodh.dev/v1/images/' . $file, (string) $request->getUri());
        self::assertFalse($request->hasHeader('Authorization'));
        self::assertSame('https://api.oushodh.dev/v1/images/' . $file, $client->imageUrl($file));
    }

    public function testMissingImageIsNotFound(): void
    {
        $client = $this->client([$this->error(404, 'not_found')]);

        $this->expectException(NotFoundException::class);

        $client->getImage('missing.jpg');
    }

    public function testTheKeyNeverAppearsInErrorText(): void
    {
        $echo = new Response(400, [], (string) json_encode(['error' => ['code' => 'bad_request', 'message' => 'Bad key ' . self::KEY]]));
        $fail = static fn(RequestInterface $request) => new ConnectException('Failed for ' . self::KEY, $request);
        $client = $this->client([$echo, $fail], maxRetries: 0);

        foreach ([fn() => $client->meta(), fn() => $client->meta()] as $call) {
            try {
                $call();
                self::fail('No exception');
            } catch (OushodhException $e) {
                self::assertStringNotContainsString(self::KEY, $e->getMessage());
                self::assertStringNotContainsString(self::KEY, (string) $e);
                self::assertNull($e->getPrevious());
            }
        }

        self::assertStringNotContainsString(self::KEY, print_r($client, true));
    }

    public function testTheKeyComesFromTheEnvironment(): void
    {
        putenv('OUSHODH_API_KEY=oush_test_env');
        $client = $this->client([$this->json(['client' => 'acme', 'id_profile' => 'default', 'medicines' => 1, 'last_import' => null])], key: null);

        $client->meta();

        self::assertSame('Bearer oush_test_env', $this->request(0)->getHeaderLine('Authorization'));
    }

    public function testNoKeyFailsAtConstruction(): void
    {
        putenv('OUSHODH_API_KEY');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OUSHODH_API_KEY');

        new Client();
    }

    public function testBaseUrlAndAGuzzleClient(): void
    {
        $mock = new MockHandler([$this->json(['client' => 'acme', 'id_profile' => 'default', 'medicines' => 1, 'last_import' => null])]);
        $stack = HandlerStack::create($mock);

        $stack->push($this->recorder());

        $client = new Client(self::KEY, 'http://localhost:8788/', http: new \GuzzleHttp\Client(['handler' => $stack]));

        $client->meta();

        self::assertSame('http://localhost:8788/v1/meta', (string) $this->request(0)->getUri());
    }

    /**
     * @param list<Response|callable> $responses
     */
    private function client(array $responses, int $maxRetries = 2, ?string $key = self::KEY): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));

        $stack->push($this->recorder());

        $record = function (int $milliseconds): void {
            $this->sleeps[] = $milliseconds;
        };

        return new class ($key, $maxRetries, $stack, $record) extends Client {
            public function __construct(?string $key, int $maxRetries, callable $http, private \Closure $record)
            {
                parent::__construct($key, maxRetries: $maxRetries, http: $http);
            }

            protected function sleep(int $milliseconds): void
            {
                ($this->record)($milliseconds);
            }
        };
    }

    private function recorder(): callable
    {
        return Middleware::tap(function (RequestInterface $request): void {
            $this->history[] = $request;
        });
    }

    private function request(int $index): RequestInterface
    {
        return $this->history[$index];
    }

    /**
     * @return array<string, string>
     */
    private function query(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);

        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    /**
     * @param array<string, string> $headers
     */
    private function error(int $status, string $code, array $headers = []): Response
    {
        $body = ['error' => ['code' => $code, 'message' => 'Something about ' . $code]];

        return new Response($status, ['Content-Type' => 'application/json'] + $headers, (string) json_encode($body));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function manufacturer(array $overrides = []): array
    {
        return $overrides + [
            'id' => 7,
            'name' => 'Beximco Pharmaceuticals PLC.',
            'names' => [['name' => 'Beximco Pharma Division', 'role' => 'division']],
            'dgda_listed' => true,
            'address' => 'Dhaka',
            'licence' => null,
            'licence_bio' => null,
            'licence_non_bio' => 'L-1',
            'licence_valid_until' => null,
            'dgda_status' => 'Active',
            'medicine_type' => 'allopathic',
            'website' => 'https://www.example.com',
            'about' => ['paragraphs' => ['A line.'], 'reviewed' => false],
            'medicines' => 120,
            'updated_at' => '2026-11-09T15:27:34Z',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function medicine(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'MED-012933',
            'uuid' => '01a1ba6f-f4d6-7143-ac84-9376f520eef8',
            'brand' => 'Napa',
            'display_brand' => 'Napa',
            'category' => null,
            'product_name' => 'Napa 500 mg Tablet',
            'product_image' => null,
            'images' => [],
            'unit' => 'Strip',
            'size' => '10 Tablets',
            'price' => 1.2,
            'price_per' => 'unit',
            'price_source' => 'dgda_price',
            'unit_prices' => [['size' => '15 gm in Tube Pack', 'price' => 110]],
            'prices' => [
                'currency' => 'BDT',
                'unit' => ['amount' => 1.2, 'source' => 'dgda_price'],
                'sizes' => [],
                'strip' => ['amount' => 12, 'units' => 10, 'source' => 'dgda_price'],
                'packs' => [['amount' => 36, 'units' => null, 'label' => "30's pack", 'source' => 'dgda_price']],
            ],
            'description_en' => null,
            'description_bn' => null,
            'dosage_form' => 'Tablet',
            'strength' => '500 mg',
            'generic_name' => 'Paracetamol',
            'manufacturer' => null,
            'last_updated' => '2026-11-09T15:27:34Z',
            'dgda_listed' => true,
            'medicine_type' => 'allopathic',
        ];
    }
}
