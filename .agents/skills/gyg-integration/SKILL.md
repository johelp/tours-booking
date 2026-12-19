---
name: gyg-integration
description: GetYourGuide Supplier API integration for a booking, reservation or ticketing system. Use when building or extending a GetYourGuide (GYG) connection, implementing any Supplier API endpoint (get-availabilities, reserve, book, cancellations, notify-availability-update), or preparing for Integrator Portal testing, including requests like "connect our system to GetYourGuide" or "sell our tours on GYG via API", even when the Supplier API isn't named.
---

# Build a GetYourGuide Supplier API integration

GetYourGuide (GYG) **calls the user's system** to check availability, reserve and book. The user's system **calls GYG** to report availability changes. You build both directions in the user's codebase.

## Source of truth

Take every field, error code and ticket category from the live docs:

- **Index** of every page, tag and operation: https://integrator.getyourguide.com/llms.txt
- **Rules for every endpoint**: https://integrator.getyourguide.com/documentation/overview.md. This covers the response envelope, errors, auth, datetimes, product types, ticket categories, retries, booking changes and performance limits. Read it in full before step 4.
- **Specs**: the bundled OpenAPI specs. Where the prose and the spec disagree, follow the spec and flag the mismatch to the user.
  - Endpoints the user hosts: https://integrator.getyourguide.com/assets/api_documentation/supplier-api-supplier-endpoints.bundled.yaml
  - Endpoints GYG hosts: https://integrator.getyourguide.com/assets/api_documentation/supplier-api-gyg-endpoints.bundled.yaml

## Workflow

Track progress with this checklist:

```
- [ ] 1. Survey the project
- [ ] 2. Map products
- [ ] 3. Generate code from the specs
- [ ] 4. Shared API layer
- [ ] 5. GET  /1/get-availabilities/
- [ ] 6. POST /1/reserve/ + /1/cancel-reservation/
- [ ] 7. POST /1/book/ + /1/cancel-booking/
- [ ] 8. POST /1/notify-availability-update (call GYG)
- [ ] 9. Go-live readiness
```

### 1. Survey the project

Find out the language, the web framework and how availability, holds, bookings and tickets are modelled. Search for existing GYG code (`getyourguide`, `gyg`, `get-availabilities`, `gygBookingReference`) and extend it in place.

**Done when** you have reported each of steps 2–9 to the user as present, partial or missing. Continue from the first one that isn't present.

### 2. Map products

Use the "General Definitions" section of `overview.md`. For each product, settle with the user:

- what a `productId` is in their system
- whether it is a time point or a time period
- whether it is priced per individual or per group
- how their ticket categories map to GYG's

**Done when** the user has confirmed a mapping table covering every product.

### 3. Generate code from the specs

Generate all request and response code with [OpenAPI Generator](https://openapi-generator.tech). The generated code is the contract with GYG: keep it read-only, in its own directory, and regenerate it whenever a spec changes.

1. Download both bundled specs into the repo (for example `openapi/`) and commit them.
2. Pick the generators for the user's stack (`openapi-generator-cli list`):
   - **Supplier-side spec:** a server generator, or models only (`--global-property models`) when the framework's own routing fits better.
   - **GYG-side spec:** a client generator, used for step 8.
3. Add a generate script to the project's build that runs `openapi-generator-cli generate -i <spec> -g <generator> -o <dir>` for both specs. The CLI needs Java; the `openapitools/openapi-generator-cli` Docker image works without it.

**Done when** the generate script runs cleanly from a fresh checkout and its output compiles. From here on, endpoint handlers and the notify client use only the generated types.

### 4. Shared API layer

Following `overview.md`, build one layer on top of the generated types that every endpoint reuses:

- the Basic Auth check
- the response envelope
- error mapping
- datetimes in the activity's local time

**Done when** tests prove that every error response is HTTP 200 with `errorCode` and no `data`, and that bad credentials return `AUTHORIZATION_FAILURE`.

### 5–7. Supplier-side endpoints

For each operation, fetch its page first. Then implement it, using the page's request and response examples as test fixtures.

| Step | Operation pages                                                                                                                                                                                                 |
| ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 5    | https://integrator.getyourguide.com/documentation/supplier_endpoints/availability/get-get-availabilities.md                                                                                                     |
| 6    | https://integrator.getyourguide.com/documentation/supplier_endpoints/reservations/post-reserve.md, https://integrator.getyourguide.com/documentation/supplier_endpoints/reservations/post-cancel-reservation.md |
| 7    | https://integrator.getyourguide.com/documentation/supplier_endpoints/bookings/post-book.md, https://integrator.getyourguide.com/documentation/supplier_endpoints/bookings/post-cancel-booking.md                |

**Done when** every error code listed on the operation's page has a test that returns it. Step 7 needs two more tests:

- repeating a `book` request returns the same confirmation, as required by "Booking Retries" in `overview.md`;
- a booking change creates a new booking, as required by "API Request Flows" in `overview.md`.

### 8. Notify GYG

Read https://integrator.getyourguide.com/documentation/gyg_endpoints/notify-availability.md for when to push, then https://integrator.getyourguide.com/documentation/gyg_endpoints/notify-availability/post-notify-availability-update.md for the request. Pushes are selective: only the triggers listed there (a slot sells out or is blocked, a slot becomes available, a high-demand slot drops low), and the endpoint is rate-limited, with abuse leading to it being disabled. Send asynchronously, using the credentials GYG issued to the user, and back off on `429`. Read the base URL from config, because the test and production hosts differ.

**Done when** each trigger on the Notify Availability page is wired to the places in the user's system that cause it (other sales channels, manual edits, closures, cancellations on the user's side), and every other vacancy change relies on GYG's scheduled availability pulls. List the wiring for the user.

### 9. Go-live readiness

Check the "Minimum Required implementation" and "Service Level Agreement" sections of `overview.md`. Build optional features from `llms.txt` (redemption, add-ons, deals and so on) only when the user asks for them.

**Done when** every mandatory item in "Minimum Required implementation" is either implemented or reported to the user as a gap.

## Hand-offs

These need the user. When you reach one, stop and ask:

- **Signing up and testing:** an Integrator Portal account at https://integrator.getyourguide.com, plus test and production configuration and the self-testing runs there.
- **Credentials:** the Basic Auth credentials GYG will use to call their API, and the credentials GYG issues for calling GYG.
- **Hosting:** a public HTTPS URL for their API.

## Finish

Summarise:

- which checklist items are done
- any open questions and hand-offs
- the next step, usually configuring the test environment in the Integrator Portal and starting a self-testing run

Point the user to supplier-api@getyourguide.com for questions only GYG can answer.
