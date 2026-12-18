# Test plan — PASS GO ⇄ R/Volta integration

> **Revision v8.** PASS GO: 155 tests. New or changed: 24 real points (all inside the Porto area, no duplicate names, no invented
> points left), SPAR as a chain, search/filter/pages on real data, API order by distance, free places not shown, every theme has
> 5 or more services, first screen = themes only, a theme page, search across themes, guide only where documents are needed
> (and the guide page of a service without one leads back to the service), migrations 003-005 run twice without changes.
> R/Volta: 45 API tests. New: only points up to 3 km (2.99 km in, 3.02 km out), the distance is measured by R/Volta (a wrong
> `distance_m` is ignored), nearest first, limit applied after the 3 km rule, points without coordinates left out, lat/lng required (400).

> **Revision v7.** One drop-off service with 14 points. New tests: slot of a non-point office refused; any point bookable and
> the supermarket of THAT point decides payment; one active drop-off ticket per user whatever the point; point search
> (town/name, `%` and SQL text are plain data), chain filter, A to Z vs nearest first with distance, pages of 8 and out-of-range
> pages, find-by-id only for staffed points; flows for the chooser page, filters, odd parameters (no error, no HTML echo), options
> of the chosen point, ticket at a chosen point; API with 14 points, `&point=` link, default limit 10, full points last.
> Migration 004 checked on a database with the OLD model (service 10 with a ticket): ticket moved, service 10 removed, second
> run changes nothing. Suite total: 150 tests. R/Volta: 39 API tests (link with point id; non-numeric id dropped).

> **Revision v6.** Added tests for themes and filters (`tests/unit/clusters_test.php`, `tests/integration/themes_test.php`,
> `tests/flow/themes_flow_test.php`): grouping and fallback colour, every category has a valid theme, the three R/Volta
> services stay together in the turquoise theme, booking and theme filters, injection in filter values, guides for all 18
> services, migration 003 is repeatable, and the HTML of the menu. Suite total: 136 tests.

> **Revision v5 (R/Volta uses PASS GO).** New tests, all run: PASS GO side (`api_dropoff_test.php`, `api_flow_test.php`):
> key accepted/refused/not configured, query rules, content without personal data, free places and cancelling, order, 401/405/400,
> no cookie. R/Volta side (`tests/api/dropoff.test.js`, `tests/unit/dropoff.test.js`): Bearer key sent, key never reaches the
> browser, own booking link (not copied), tolerant reader, PASS GO 500/502/503/429/401/timeout/HTML/garbage, 80 % limit.
> End to end in a browser (real PHP + PostgreSQL + R/Volta handler): 79 % shows nothing, 80 % and "out of service" show the
> block; PASS GO off shows a message and "Try again", the rest of the page keeps working; coming back and retrying works;
> a wrong key shows the same message and the detail stays in the server log.

> **Revision v4.** New tests (`tests/integration/dropoff_test.php` and three flow tests): quantity and payment are stored;
> cash and transfer everywhere; voucher/loyalty card refused at a point without a supermarket (also checked by mutation:
> breaking the rule makes a test fail); both fields required; invented values (and an SQL-injection string) refused with
> no ticket created; other services never keep these fields; the database CHECK refuses an unknown method; the form shows
> only the allowed options; the ticket shows quantity and payment. Total suite then: 94 tests.

> **Revision v3 (18 Dec 2026).** R/Volta has no staffed points (see `INTEGRATION_RVOLTA.md`, revision v3), so booking a
> staffed point does **not** depend on R/Volta. The rows about "staffed point verified within 24 h" (T-D10, T-D11 and the
> two table rows about it) are replaced by one test: **T-D10 — with R/Volta down, booking a staffed point still works**.
> Added: kiosk is treated like a machine; status `closed` shows "Closed now" and is never suggested as an alternative;
> a point of type `manual` sent by R/Volta is ignored as invalid.

Status: **planned** (nothing below has been run yet). Each test gets an ID so the report can say
"T-D03 passed" and the repository can show which test covers which risk. Items marked **[CONFIRM]** depend on
R/Volta's real data. Add new tests at the end of each group; do not renumber.

## A. Rules the tests check

### R1 — When R/Volta is down or misbehaving

The PASS GO page must stay usable. Never a 500, never a blank page, never a wait longer than the timeout.

| Situation | Cache state | What the user sees |
|---|---|---|
| Live call fails (timeout, refused, 5xx, malformed, 401) | Cached data **≤ 1 h old** | The cached machines, with a banner "Live data unavailable — showing data from *N* min ago". |
| Live call fails | Cache **older than 1 h** or none | "Live machine data is unavailable right now." Plus a link to book a drop-off at a staffed point. No machine list. |
| Live call works but returns an empty list | any | "No machines found near here." (a different message from "unavailable"). |
| Any failure | any | Rest of the page (title, guide, documents, institution details) renders normally. HTTP status 200. |
| Booking a **staffed point** while R/Volta is down | point verified ≤ 24 h ago | Booking works. |
| Booking a staffed point while R/Volta is down | not verified in the last 24 h | Booking refused with a clear message; no ticket created. |

Limits: connect timeout 1 s, total timeout 3 s, no retry on the page path.

### R2 — Capacity warning for visits without an appointment

An automatic machine has no booking: people just turn up. If it is almost full, a visit may end with the person
unable to deposit anything. The page must say so *before* they go.

| `fill_percent` | Level shown | Message |
|---|---|---|
| 0–79 | normal | none |
| **80–94** | **warning** | "Almost full (*xx*%). If you go without booking you may not be able to return your containers. Try a machine with more space, or book a drop-off at a staffed point." |
| 95–100, or `status = full` **[CONFIRM threshold]** | full | "Full — don't go now." Listed after the others. |
| `status = unavailable` | unavailable | "Out of service." Greyed. |
| `null` (unknown) | unknown | "Level unknown." Not treated as "free". |

- 80 exactly **is** a warning (≥ 80). The threshold is one constant, `CAPACITY_WARNING_PERCENT = 80`.
- The rule lives in PASS GO (service layer, unit-tested); it does not depend on R/Volta's own `status` label.
- The warning offers two alternatives: the nearest machine **below 80 %**, and a link to the staffed-point booking.
- If the data is stale (R1), the warning also says "Level may have changed since *N* min ago".

## B. Group D — R/Volta down (tests use a local stub that can behave in each way)

| ID | Scenario (stub) | Expected | Kind |
|---|---|---|---|
| T-D01 | Connection refused | Page 200 within 4 s; "unavailable" message; guide still shows | integration |
| T-D02 | Stub answers after 5 s (slow) | Call aborted at 3 s; same fallback; page ≤ 4 s | integration |
| T-D03 | HTTP 500 | Fallback; error logged; no stack trace on the page | integration |
| T-D04 | HTTP 503 `upstream_unavailable` (Supabase paused) | Fallback as T-D03 | integration |
| T-D05 | HTTP 401 (wrong key) | Fallback; error logged with "auth failed"; key not printed anywhere | integration |
| T-D06 | 200 with invalid JSON / HTML body | Treated as unavailable; no PHP warning shown | integration |
| T-D07 | Down, cache 10 min old | Cached list with "from 10 min ago" banner | integration |
| T-D08 | Down, cache 2 h old | "Unavailable" message, no list | integration |
| T-D09 | Down, then back up | Next page load shows live data and no banner (recovery) | integration |
| T-D10 | Down, book a staffed point verified 2 h ago | Ticket issued | integration |
| T-D11 | Down, book a staffed point never verified | Refused; no row in `appointments` | integration |
| T-D12 | Down; run the existing regression suite | All 83 existing tests still pass | regression |

## C. Group C — capacity warning (unit tests for the rule + page tests)

| ID | Input | Expected | Kind |
|---|---|---|---|
| T-C01 | fill 0 | normal, no message | unit |
| T-C02 | fill 79 | normal | unit (boundary) |
| T-C03 | fill 80 | **warning** | unit (boundary) |
| T-C04 | fill 94 | warning | unit (boundary) |
| T-C05 | fill 95 / 100 | full | unit (boundary) **[CONFIRM]** |
| T-C06 | `status = unavailable` with fill 10 | unavailable wins over fill | unit |
| T-C07 | fill `null` | unknown, **not** treated as free | unit |
| T-C08 | fill 120 or −5 (invalid) | item dropped, logged; others still shown | unit + integration |
| T-C09 | List with 85 %, 40 %, 99 % | Order: 40 first, then 85 (warning), then 99 (full); warning offers the 40 % machine | integration |
| T-C10 | Only machines ≥ 80 % nearby | Warning shown; link to staffed point shown; no "alternative machine" claim | integration |
| T-C11 | Warning machine + stale cache | Both messages (warning + "may have changed") | integration |
| T-C12 | Machine goes 79 → 80 between two page loads (stub changes) | Second load shows warning | integration |
| T-C13 | Warning text contains the percentage and no HTML injection (name `<script>`) | Escaped output | integration |

## D. More tests (to add)

Further tests from the strategy in `INTEGRATION_RVOLTA.md` section 7 will get IDs here: contract (T-K), data on one
side only (T-S), quantity and bookings (T-Q), privacy at the boundary (T-P), authentication in both directions (T-A),
end to end on the live deployments (T-E).

## E. How the results are recorded

- Run commands and raw output are saved in `docs/TEST_REPORT_INTEGRATION.md` with date and commit.
- **Mutation check** for each rule: break it on purpose (for example change the threshold from 80 to 90, or remove the
  timeout) and confirm at least one test turns red. A test that never fails proves nothing. Mutations tried and their
  outcome are listed in the report.
- Because an LLM drafts these tests, nothing counts as done until I have read each one, seen it fail for the right
  reason, and seen it pass after the fix.
