# Integration PASS GO ⇄ R/Volta — design draft v2 (Assignment 3, path: Integration)

> **Revision v8 (18 Dec 2026): real points, themes first, 29 services.**
> - **Real staffed points.** The 24 collection points are real shops (name, address, opening hours) from the project's list;
>   their coordinates are taken from the "directions" link of each point (migration 005). The invented demo points are gone.
>   Four are SPAR shops: SPAR is a new chain (`retailer = spar`) that can offer voucher / loyalty card; the others offer cash
>   and bank transfer. Free places are no longer shown to the person (they added nothing); the API still carries them.
> - **R/Volta only suggests points up to 3 km from the machine.** `GET /api/v1/dropoff-points` now REQUIRES `lat` and `lng`
>   (the position of the machine). R/Volta asks PASS GO for the nearest 10, measures the distance itself from the points'
>   coordinates (the `distance_m` sent by PASS GO is not trusted), keeps those at 3000 m or less, nearest first. A point with
>   no usable coordinates is not suggested. The cards show the pictogram of a person handing in a bottle.
> - **Menu.** The services page first shows only the five themes (with a line each and the number of services); the services
>   are inside each theme. A search looks in all themes. Every theme has at least 5 services (29 in total, migration 005).
> - **No guide where nothing is needed.** A service that needs no documents has no checklist and no guide (migration 005 removes
>   those steps); its page says "Nothing to prepare".

> **Revision v7 (18 Dec 2026): ONE drop-off service, many points.** The two separate "point" services were really one
> thing: "hand in containers at a staffed point". There is now a single service ("Drop off containers at a staffed point",
> 17 services in total) and the person chooses the point when booking: search by name or town, filter by supermarket chain,
> "sort by distance from me" (browser location, optional), pages of 8. Migration 004 marks 14 institutions as staffed points
> (`institutions.is_dropoff_point`; 12 illustrative ones added), folds the old second service into the first and moves
> existing tickets with it. The payment options now depend on the CHOSEN point (supermarket points offer voucher/loyalty card).
> **Data ownership:** the staffed points are PASS GO's own data. R/Volta only has machines and kiosks. The call goes the other
> way: R/Volta reads the points from PASS GO. Only the machines and their fill level come from R/Volta (PASS GO -> R/Volta).
> `booking_url` in the API now names the point: `book.php?service=<service_id>&point=<id>`; the older link (service only)
> still works and opens the point chooser.

> **Revision v6 (18 Dec 2026): themes and more services (does not change the integration).** Migration 003 adds a theme
> ("cluster") to each category, 3 new categories and 8 new services (18 in total). The five themes and their colours:
> identity & home (blue), money & work (amber), getting around (violet), health & family (rose), recycling & environment
> (soft turquoise: the R/Volta services, now in the category "Recycling & deposit", live here). The services page groups the
> menu by theme, the selected category takes the colour of its theme, and there is a booking filter (any / needs a booking /
> no booking needed). The R/Volta machine lookup, the drop-off booking and both REST APIs are unchanged.

> **Revision v5 (18 Dec 2026): both directions are built.**
> - **PASS GO uses R/Volta:** `GET {RVOLTA_BASE_URL}/api/v1/points` (server side, key `RVOLTA_API_KEY`): machines and kiosks
>   with fill level; warning from 80 %, full from 95 %; cache and "R/Volta is down" behaviour.
> - **R/Volta uses PASS GO:** `GET {PASSGO}/api/v1/dropoff-points/` (key `PASSGO_API_KEY`, documented in `API_PASSGO.md`).
>   R/Volta's server calls it and its own endpoint `/api/v1/dropoff-points` serves the browser. The detail page of a
>   machine at 80 % or more, or out of service, shows the staffed points with free places and a "Book at PASS GO" link.
> - Two different secrets, one per direction. Each side validates what it receives (tolerant reader) and has a time limit.
> - Environment: PASS GO (Render) `RVOLTA_BASE_URL`, `RVOLTA_API_KEY`, `PASSGO_API_KEY`. R/Volta (Vercel) `RVOLTA_API_KEY`,
>   `PASSGO_BASE_URL`, `PASSGO_API_KEY`.

> **Revision v4 (18 Dec 2026): drop-off ticket with quantity and payment.** The staffed-point service works like the
> other PASS GO queue tickets (slot, ticket code, cancel). Besides the approximate quantity (bands), the person chooses
> **how to be paid**: `cash`, `transfer` (Multibanco), and, only at a point inside a supermarket chain
> (`institutions.retailer`: continente, pingo_doce, lidl), `voucher` or `loyalty_card`. The rule lives in
> `PayoutMethod` and is enforced in `BookingService` and by a CHECK in the database. PASS GO stores no bank data;
> payment details are given at the desk. The machine lookup is unchanged (warning from 80 %, full from 95 %).

> **Revision v3 (18 Dec 2026): what R/Volta really has.** After reading the R/Volta repository, the design below was
> corrected. Where this note and the text further down disagree, **this note wins**.
>
> 1. R/Volta has **no staffed (manual) points**. Its model has `automatic` machines and `kiosk` (large machines); every
>    seeded point is `automatic`. So the API returns only `automatic` and `kiosk`, and PASS GO rejects any other type.
> 2. **Staffed drop-off points belong to PASS GO** (institutions 8 and 9, with time slots). PASS GO is the single source of
>    truth for them. Booking no longer depends on R/Volta at all, so R/Volta being down never blocks a booking.
>    Removed: `institutions.rvolta_point_id`, `rvolta_verified_at` and `DropoffPointCheck`.
> 3. Point `status` is `available`, `full`, `unavailable` (inactive) or `closed` (outside opening hours). A point that is
>    closed is shown as "Closed now" and is never suggested as an alternative.
> 4. `id` is a text (`"12"`), `updated_at` can be `null`, and `busy_level` is an extra field that PASS GO ignores (tolerant reader).
> 5. R/Volta has no backend. Teresa added a thin REST layer (Vercel functions in `api/v1/`) that reads the existing
>    Supabase read functions with the public key. The tables stay closed (RLS, no policies). Details: `docs/api.md` in her repo.
> 6. Authentication: `Authorization: Bearer <RVOLTA_API_KEY>`, the key set only as an environment variable on Vercel and on Render.

Status: DRAFT to agree with the R/Volta side. Items marked **[CONFIRM]** depend on the R/Volta repository
and must be checked with my partner before anything is built on them.

## 1. Why these two products belong together

- **PASS GO**: helps citizens deal with public services (directory, documents, guides, queue tickets).
- **R/Volta**: deposit-return points for bottles/containers. There are two kinds:
  - **Automatic machines**: R/Volta knows how full each one is (percentage, colour band).
  - **Manual (staffed) points**: no live level; a person receives the containers.

The citizen's problem is the same one PASS GO solves for other services: *where do I go, and will it work when I get
there?* The two kinds of point need two different answers, and each product supplies one:

- **Automatic machine → no appointment.** R/Volta supplies the live state; PASS GO presents it as a guided,
  no-appointment service ("go to the nearest machine that still has space").
- **Manual point → appointment.** PASS GO supplies the queue ticket (slot, capacity, cancellation); R/Volta's
  point receives a *planned* delivery with an approximate quantity, so it can prepare.

Neither product could do the other's half alone, and each ends up with something it did not have.

## 2. What the user sees (the demo flow)

1. **Find a machine (no appointment).** PASS GO → service *Find a deposit-return machine*. A panel lists the nearest
   automatic machines with distance, fill level (colour + %), and last update. Full or unavailable machines come
   last and greyed, never hidden silently.
2. **Drop off at a staffed point (appointment).** PASS GO → service *Drop off containers at a staffed point*.
   The user picks a point (data from R/Volta), chooses a time slot, and states the approximate quantity
   (bands: up to 50 · 50–200 · 200–500 · more than 500). They get a queue ticket that shows the point and the quantity.
3. **Suggestion on any ticket.** After booking any appointment, one optional line: "Nearest machine to
   <institution>: …".
4. **If R/Volta is slow or down:** the panel says "Live machine data is unavailable right now" (with last known data
   and its age, if cached). Booking at a point already linked in PASS GO still works. Everything else is unaffected.
5. **R/Volta side [CONFIRM]:** R/Volta calls PASS GO to show, for each staffed point, the **expected deliveries**
   (per slot: how many tickets, quantity bands) and, for citizens, the how-it-works guide.

## 3. Changes to the PASS GO data model

Small and additive (the deployed database keeps its real bookings, so these are migrations, not a reset):

| Change | Why |
|---|---|
| `institutions.latitude`, `institutions.longitude` (nullable NUMERIC(9,6)) | Ask R/Volta for points near an institution. Demo values are illustrative. |
| `institutions.rvolta_point_id` (nullable VARCHAR(40), UNIQUE) | Link a PASS GO institution to a **manual** R/Volta point; its time slots live in PASS GO. |
| `services.integration` (nullable VARCHAR(20), CHECK in ('rvolta_find','rvolta_dropoff')) | Marks which services show R/Volta data / the quantity field. |
| `appointments.units_band` (nullable VARCHAR(10), CHECK in ('0-50','50-200','200-500','500+')) | Approximate quantity for drop-off tickets. Bands, not exact numbers: it is an estimate. |
| New category *Environment*; new services (below) with guide steps | The content. |

New services (seeded, illustrative):
- *Find a deposit-return machine* — `requires_appointment = false`, `integration = 'rvolta_find'`.
- *Drop off containers at a staffed point* — `requires_appointment = true`, `integration = 'rvolta_dropoff'`, one row per
  staffed point for the demo (each tied to that point's institution). A service in PASS GO belongs to one
  institution, so this keeps the existing booking code unchanged. Trade-off: a handful of similar rows; acceptable
  for the demo, and a many-to-many `service_institutions` table would be the next step.

Delivered as `database/migrations/002_rvolta.sql` (idempotent), run by `bin/setup_db.php` on every start.

**Single source of truth:** bookings live only in PASS GO. R/Volta reads them (aggregated); it does not keep a copy.
That avoids two systems disagreeing about a ticket.

## 4. REST contract — R/Volta → used by PASS GO

R/Volta has no backend today (front end on Vercel, data in Supabase). The API is built as **Vercel serverless
functions** reading Supabase on the server side. The Supabase keys never reach the browser or PASS GO.

`GET /api/v1/points`

| Query | Type | Notes |
|---|---|---|
| `type` | `automatic`,`manual` | Optional filter. |
| `lat`, `lng` | number | Optional pair. If given, results include `distance_m` and are sorted by distance. |
| `limit` | int 1–50 | Default 10. |
| `status` | `available`,`full`,`unavailable` | Optional, comma-separated. Applies to automatic points. |

`200 OK`
```json
{
  "data": [
    {
      "id": "m_017", "type": "automatic",
      "name": "Mercado do Bolhão", "address": "Rua Formosa, Porto",
      "latitude": 41.1496, "longitude": -8.6074,
      "fill_percent": 62, "status": "available",
      "distance_m": 480, "updated_at": "2026-12-14T10:32:00Z"
    },
    {
      "id": "p_003", "type": "manual",
      "name": "Junta de Freguesia de Cedofeita", "address": "Largo da Freguesia 3, Porto",
      "latitude": 41.1580, "longitude": -8.6190,
      "fill_percent": null, "status": "available",
      "opening_hours": "Mon–Fri 09:00–17:00",
      "distance_m": 1200, "updated_at": "2026-12-14T08:00:00Z"
    }
  ],
  "meta": { "count": 2, "api_version": "1" }
}
```
`GET /api/v1/points/{id}` returns one `data` object. `GET /api/v1/health` returns `{ "status": "ok" }` (no auth).

Field rules: `fill_percent` is an integer 0–100 for automatic points and `null` for manual ones (and for unknown);
`status` is derived by R/Volta (`unavailable` if offline or unknown, `full` if fill ≥ 95, otherwise `available`)
**[CONFIRM thresholds, the bands used on their site (0–50, 50–80, 80–100, unavailable), and how "manual" is stored]**;
`updated_at` is ISO-8601 UTC.

**Authentication:** `Authorization: Bearer <key>`, server-to-server only. The key lives in PASS GO's environment
(`RVOLTA_API_KEY`, `RVOLTA_BASE_URL`), never in a page.

**Errors** (always JSON, never an HTML page):
```json
{ "error": { "code": "invalid_parameter", "message": "lat must be between -90 and 90", "field": "lat" } }
```
| HTTP | code | When |
|---|---|---|
| 400 | `invalid_parameter` | bad `type`/`lat`/`lng`/`limit`/`status` |
| 401 | `unauthorized` | missing or wrong key |
| 404 | `not_found` | unknown point id |
| 429 | `rate_limited` | too many calls (`Retry-After` header) |
| 502/503 | `upstream_unavailable` | Supabase down or paused |

**Versioning:** version in the path. Additive changes (new optional fields) stay in v1 and PASS GO ignores unknown
fields. Breaking changes → `/api/v2/`, with v1 kept until both sides have moved.

## 5. REST contract — PASS GO → used by R/Volta  [CONFIRM scope]

All under `/api/v1/` on the PASS GO host (Render). Same auth style (key `PASSGO_API_KEY`, held by the R/Volta
serverless function, not by the browser) and same error shape.

| Endpoint | Returns |
|---|---|
| `GET /api/v1/points/{rvolta_point_id}/dropoffs?from=2026-12-14&to=2026-12-20` | Per slot: `starts_at`, `capacity`, `booked`, and `units` = count of tickets per quantity band. **Aggregated: no names, e-mails or ticket codes.** |
| `GET /api/v1/services?category=environment` | Services (id, name, summary, requires_appointment, estimated_minutes). |
| `GET /api/v1/services/{id}/guide` | Ordered guide steps and required documents. |

Read-only on purpose: no personal data crosses the boundary, and R/Volta cannot create or cancel tickets.

Example `dropoffs` item:
```json
{ "starts_at": "2026-12-15T10:00:00+00:00", "capacity": 2, "booked": 2,
  "units": { "0-50": 0, "50-200": 1, "200-500": 1, "500+": 0 } }
```

## 6. PASS GO side: how it calls R/Volta

- One class, `src/Integration/RVoltaClient.php`, used through a small service (pages stay thin).
- **Timeouts:** connect 1 s, total 3 s. No retries on the page path (the page must not hang).
- **Validation:** responses are checked against the contract (types, ranges, required fields). Invalid items are
  dropped and logged; an invalid whole response counts as "unavailable".
- **Fallback:** last good response cached (fresh 60 s; shown as *stale* up to 1 h if R/Volta is down), with its age.
- **Booking a staffed point:** before issuing the ticket, PASS GO checks that the linked point still exists and is
  `manual`. If R/Volta says it no longer is → booking refused with a clear message. If R/Volta is unreachable →
  booking is allowed for a point verified within the last 24 h (the link is stored locally); otherwise refused.
  Decision recorded here because it is a deliberate trade-off between availability and consistency.
- Technical errors go to `error_log`; the user sees a friendly message.
- Location: default is the chosen institution's coordinates (works without JavaScript); an optional
  "Use my location" button (progressive enhancement) sends the browser's coordinates.

## 7. Testing strategy (the central part of the assignment)

Principle: every risk the integration creates gets at least one test that fails when that risk happens.
The detailed, numbered tests (R/Volta down, capacity warning at 80 %, and more) are in `docs/TEST_PLAN_INTEGRATION.md`.

| Risk | How it is tested |
|---|---|
| **Contract drift** (field renamed, type changed) | Contract tests validate real R/Volta responses (and PASS GO's own `/api/v1`) against the schemas above. A deliberate contract break must turn the test red. |
| **Other system slow** | Local R/Volta stub with scenarios (`ok`, `slow` 5 s, `error500`, `malformed`, `empty`, `unauthorized`). The PASS GO page answers within the timeout and shows the fallback. |
| **Other system down / Supabase paused** | Stub returns 503 / refuses the connection → "unavailable" message; rest of the page works; no 500. Booking behaviour follows the rule in section 6. |
| **Inconsistent data** | `fill_percent` 120 or −5, `null` coordinates, duplicated ids, very old `updated_at`, `fill_percent` set on a manual point → dropped or flagged; never a crash or nonsense on screen. |
| **Data on one side only** | Point in R/Volta without a PASS GO institution; institution linked to a point that was deleted, or **changed from manual to automatic**, in R/Volta → clear message, booking refused, no orphan tickets. |
| **Quantity and bookings** | Invalid or missing quantity band is rejected; two users booking the last place at once → exactly one succeeds (existing `FOR UPDATE` rule); cancelling frees the place and updates the aggregate. |
| **Privacy at the boundary** | The `dropoffs` response never contains personal data (checked by asserting on the full JSON, not only on expected fields). |
| **Authentication between systems** | Missing or wrong key → 401 with error JSON and no data, in both directions; the key never appears in HTML, logs or the repository. |
| **Regression** | The existing 83 tests and the browser UX check pass after every change. |
| **End to end** | Smoke test against the live deployments (PASS GO on Render, R/Volta on Vercel) before the demo. |

LLM use: the LLM drafts tests and the stub; I verify each by **mutation** (break the code or the contract on purpose and
confirm the test fails) and by reading failures before accepting them. Results and the mutation checks go in
`docs/TEST_REPORT_INTEGRATION.md` with the commands used.

## 8. Plan (presentation Fri 18 Dec, report Wed 23 Dec 23:59)

| Day | PASS GO (me + LLM) | R/Volta (partner) |
|---|---|---|
| Fri 11–Sun 13 | Agree contract. Migration, new services, find-panel and quantity field against the stub. | `GET /api/v1/points` (+ health, auth, errors, `type`) |
| Mon 14–Tue 15 | Client, validation, fallback, cache. Booking check against R/Volta. PASS GO `/api/v1` endpoints. | Call PASS GO: expected deliveries per point |
| Wed 16 | Integrate with the real R/Volta. Tests, mutation checks, regression. | Same |
| Thu 17 | End-to-end on live URLs, UX check, rehearsal. Wake both servers first. | Same |
| Fri 18 | Presentation + live demo. | Same |
| Sat 19–Wed 23 | Report (rationale, APIs, tests, problems and decisions). | Same |

Demo risks: Render free tier sleeps (~50 s to wake); Supabase free projects can be paused after inactivity. Open
both apps and call `/api/v1/health` shortly before presenting.

## 9. Open questions for the R/Volta side

1. Repository link; what the Supabase tables and columns look like.
2. How is a point marked **automatic vs manual**? Do manual points have opening hours and an address/coordinates?
3. How is "how full" stored (percentage, or count/capacity) and how often does it update?
4. Who builds the Vercel API functions, and what is the production URL?
5. Does the R/Volta app need anything else from PASS GO beyond expected deliveries per point (section 5)?
