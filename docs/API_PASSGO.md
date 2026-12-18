# PASS GO REST API (v1) — used by R/Volta

A small **read-only** API. R/Volta calls it (from its server, never from a browser) to show the staffed drop-off points
on the detail page of a machine that is almost full or out of service.

Base URL: the deployed PASS GO, for example `https://passgo-cxdv.onrender.com`.

## Authentication

```
Authorization: Bearer <PASSGO_API_KEY>
```

- A long random string (32+ characters). It lives **only** in the environment variables of PASS GO (Render:
  `PASSGO_API_KEY`) and of R/Volta (Vercel: `PASSGO_API_KEY`). Never in the repository, never in a web page.
- It is **not the same key** as `RVOLTA_API_KEY`: each direction has its own secret, so a leak of one does not open the other.
- Missing or wrong key: `401` (with `WWW-Authenticate: Bearer`). No key configured on the server: `503` (the API never runs open).
- No CORS headers on purpose: browsers cannot call this API from another site; only servers can.

## Endpoints

The trailing slash is part of the address (Apache serves the folder's `index.php` without any rewrite rule).

### `GET /api/v1/health/`
No key, no database. `200 {"status":"ok","api_version":"1"}`.

### `GET /api/v1/dropoff-points/`

| Query | Meaning |
|---|---|
| `lat`, `lng` | Both or neither. Adds `distance_m`. |
| `limit` | 1 to 20, default 10. |

Order: nearest first (with `lat`/`lng`), otherwise by name. Free places do not change the order.

```json
{
  "data": [
    {
      "id": "8", "service_id": 9,
      "name": "Staffed point – Centro", "address": "Rua da Reciclagem 5, 4000-008", "city": "Porto",
      "latitude": 41.148, "longitude": -8.612, "opening_hours": "Mon–Fri 09:00–17:00",
      "retailer": "continente",
      "payout_methods": ["cash", "transfer", "voucher", "loyalty_card"],
      "free_places": 178, "next_free_at": "2026-12-18T09:00:00+00:00",
      "booking_url": "https://passgo-cxdv.onrender.com/book.php?service=9&point=8",
      "distance_m": 2261
    }
  ],
  "meta": { "count": 1, "api_version": "1", "window_days": 7 }
}
```

| Field | Notes |
|---|---|
| `id` | Text. The institution (the point). |
| `service_id` | The PASS GO service to book (the same for every point). R/Volta builds its own link from it and the point `id`: `book.php?service=<service_id>&point=<id>`. |
| `retailer` | `continente`, `pingo_doce`, `lidl`, `spar` or `null`. |
| `payout_methods` | `cash` and `transfer` always; `voucher` and `loyalty_card` only when `retailer` is not `null`. |
| `free_places` | Places still free in the next 7 days (booked tickets count; cancelled ones give the place back). |
| `next_free_at` | First time with a free place (ISO 8601), or `null` when `free_places` is 0. |

**No personal data**: no user, no ticket, no e-mail. Only what a point publishes anyway.

## Errors
Always JSON, same shape as R/Volta's API:

```json
{ "error": { "code": "invalid_parameter", "message": "limit must be between 1 and 20", "field": "limit" } }
```

| HTTP | `code` | When |
|---|---|---|
| 400 | `invalid_parameter` | bad `lat`, `lng` or `limit` (`field` says which) |
| 401 | `unauthorized` | missing or wrong key |
| 405 | `method_not_allowed` | anything but GET (`Allow: GET`) |
| 503 | `service_unavailable` | PASS GO cannot read its database |
| 503 | `not_configured` | `PASSGO_API_KEY` not set |

Responses are never cached (`Cache-Control: no-store`). No session and no cookie is created.

## Versioning
Version in the path. New optional fields may appear in v1: clients must ignore fields they do not know
(R/Volta does). A breaking change would be published as `/api/v2/`.

## Set-up on Render
`PASSGO_API_KEY` (secret). Optional: `PASSGO_PUBLIC_URL` (Render provides `RENDER_EXTERNAL_URL` by itself, which is used otherwise).

## Tests
`php tests/run.php`: `tests/integration/api_dropoff_test.php` (key, query rules, content, free places, order) and
`tests/flow/api_flow_test.php` (HTTP: 401, 405, 400, headers, no cookie, no personal data).
