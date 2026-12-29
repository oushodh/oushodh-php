# Changelog

## 0.6.0 (29 Dec, 2026)

- Breaking: `listMedicines()`, `medicines()` and `search()` give a short record, `MedicineCard`, for each medicine.
  `listManufacturers()` and `manufacturers()` give a `ManufacturerCard`.
- Breaking: `Manufacturer::$names` is `null`, not empty, when the API sent only the manufacturer's `id` and `name`.
- `view: 'full'` on those calls gives the whole `Medicine` or `Manufacturer`, on a paid plan. PHPStan reads the right type
  from `$view`.
- `expand: 'manufacturer'` on the medicine lists, `search()`, `getMedicine()` and `lookupMedicines()`, on a paid plan.
- `getMedicine()`, `lookupMedicines()` and `searchByBarcode()` still give whole records on every plan.
- `ErrorCode::DailySearchLimit`: a free or test key reached its searches for the day. It is not retried.
- Docs: the barcode call is in the list of methods, and the README says manufacturers.

How to upgrade: `brand`, `strength`, `dosageForm`, `price`, `pricePer`, `productImage` and the IDs are on the card.
For more, call `getMedicine($uuid)`, or pass `view: 'full'` on a paid plan.

## 0.5.1 (22 Dec, 2026)

- Fixed: every medicine that has a manufacturer threw `The API answered with an unexpected value for "names"`. On a
  medicine the API sends only the manufacturer's `id` and `name`.
- `Manufacturer::$dgdaListed`, `$medicines` and `$updatedAt` can be `null`, and `$names` empty, on a medicine.
  `getManufacturer()` still reads every field.

## 0.5.0 (21 Dec, 2026)

- `search()` takes `offset` to page through the matches, and the filters `form`, `manufacturer`, `type` and `dgdaListed`.
- `listMedicines()` and `medicines()` take `type` and `dgdaListed`.
- `Medicine::$displayBrand`: the brand to show people. The API always sends it.
- `ErrorCode` lists `plan_required`, `invalid_cursor`, `body_too_large`, `daily_page_limit`, `daily_limit`, `sweep_paused` and `busy`.
- The client retries only `429 rate_limited`: a test now pins that the daily codes throw at once.
- Docs: free plan is 300 requests a month, lists and search return at most 10 items, lookup takes at most 10 refs.
- Add `searchByBarcode` for exact GTIN lookup with paging and manufacturer expansion.

## 0.4.0 (2 Dec, 2026)

- Breaking: `Medicine::$manufacturer` is now the `Manufacturer` object, or `null` when a medicine has none (API 1.2.0).
  Read `$medicine->manufacturer?->name`. `Medicine::$manufacturerId` is gone: read `$medicine->manufacturer?->id`.

## 0.3.0 (2 Dec, 2026)

- Added `lookupMedicines($refs)`: up to 100 medicines by ID in one `POST /v1/medicines/lookup`, with a `LookupResult` of
  `LookupItem`s in the order sent. Each ref counts as one request.
- Added `listManufacturers()`, `manufacturers()` (pages to the end) and `getManufacturer($id)`, with the models
  `Manufacturer`, `ManufacturerName`, `ManufacturerAbout` and `ManufacturerPage`.
- `listMedicines()` and `medicines()` take `generic:`, `form:` and `manufacturer:` filters.
- `Medicine::$manufacturerId` is the ID for `getManufacturer()`.
- Removed `ErrorCode::PlanLimit`: the API no longer sends `plan_limit`. An error code this version does not know is
  still thrown by its status, with `errorCode` set to `null`.

## 0.2.0 (29 Nov, 2026)

- Removed `Medicine::$sourceUrl`. The API no longer sends `source_url`, the page a record was read from.
- Every picture in `product_image` and `images` is one Oushodh keeps, at `/v1/images/<sha256>.<jpg|png|webp>`: a picture can now be PNG or WebP as well as JPEG. The address of a picture at its source is never given.
- `price_source` and each price's and monograph's `source` are `dgda` or `other`.

## 0.1.0 (12 Nov, 2026)

- First version: a client for the public `/v1` API.
- `meta()`, `listMedicines()`, `medicines()` (pages to the end), `search()`, `getMedicine()`, `imageUrl()` and
  `getImage()`.
- Typed models for every object in the API, each with `raw` for fields added later.
- One exception per error family, with the HTTP status and the error code.
- Retries after `429 rate_limited` (it waits `Retry-After`), a `5xx` or a network error.
