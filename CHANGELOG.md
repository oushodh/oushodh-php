# Changelog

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
