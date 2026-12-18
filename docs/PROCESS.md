# How this MVP was built (me + an LLM assistant)

I built this MVP together with an LLM assistant (Claude). The product idea (Assignment 1) and the decisions are mine; the assistant did most of the technical work and explained each step to me. This file is an honest log of what happened.

## 1. Preparation
- **What I provided:** the two assignment briefs and my Assignment 1 deck (PASS GO).
- **Prepared with the assistant, before the build:** stack and architecture (`docs/ARCHITECTURE.md`), `SPEC.md` (14 user stories with acceptance criteria derived from my deck's four pillars: find services, required documents, step-by-step guides, queue tickets) and `CLAUDE.md` (project rules).
- **Stack:** PHP + PostgreSQL (the course stack), server-rendered HTML, one CSS and one JS file.

## 2. Verification of the build (14 Nov)
- The assistant ran the automated suite (`php tests/run.php`) against a local PostgreSQL 16: **83 tests, 0 failures** (unit, database integration, HTTP flows).
- A browser check (`tests/ux/screens_check.py`) at 375 px and 1280 px: no horizontal scroll, controls >= 44 px, images with alt text. The assistant also reviewed the screenshots visually.
- Small fix after the review: slot label "16 times free" became "16 times available".

## 3. Additions for hosting
I could not use the FEUP servers, so the assistant added: `DATABASE_URL` + SSL support, `bin/setup_db.php` (creates tables and demo data once, then only tops up time slots), `Dockerfile`, `render.yaml`, `docs/DEPLOY.md`, `docs/DEMO_SCRIPT.md`, and the PDF report.

## 4. Deployment on Render + Neon (22 Nov, step by step with the assistant)
| Problem | How we found it | Fix |
|---|---|---|
| `failed to read dockerfile` | Render build log | Files were not at the repository root |
| `cp: cannot stat 'docker/apache-passgo.conf'` | Render build log | My browser upload had lost folders; I created two files by hand, then pushed the whole project again with GitHub Desktop, keeping the folder structure |
| Booking returned HTTP 500, `SQLSTATE 25P02` in `SlotRepository.php` | Render application logs | Cause: Neon's pooled connection; fix: use the direct (non-pooled) connection string in `DATABASE_URL` |

Result: the app runs online and a ticket can be booked end to end (data stored in Neon PostgreSQL).

## 5. My own checks
I check every screen by hand in the deployed app and compare it with my Assignment 1 mockups, and I present the live demo myself.
