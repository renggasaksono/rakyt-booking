---
id: 0045
title: Hardening choices — route sweep as coverage proof, trusted proxies, production check, log redaction
status: accepted
date: 2026-12-14
deciders: [Rengga]
related: [F-009, ADR-0016, ADR-0021, ADR-0044]
---

# 0045. Hardening choices — route sweep as coverage proof, trusted proxies, production check, log redaction

## Context

F-009 slice C closes the P0 baseline before the public launch: a review that every seller-owned resource and route has
a policy and a cross-tenant test (C1), a production configuration check with trusted proxies so rate limits see real
client IPs (C2, R8), and the follow-ups left from slice A's reviews (R9–R22). A one-off manual review goes stale as soon
as the next route is added.

## Decision

1. **Coverage is proven by a sweep, not only a document.** `SellerRouteCrossTenantSweepTest` enumerates the router: every
   route behind the `organization` middleware with a parameter is requested as another organization's owner (also with
   the intruder's own trip and a foreign child), and must answer 404 with no row or audit event changed. Every other
   parameterised route must be classified (admin, public, verification) or the test fails. The C1 table in the spec
   records the review; the sweep keeps it true.
2. **Trusted proxies come from `TRUSTED_PROXIES`, with no default.** Trusting `*` by default would let anyone spoof
   `X-Forwarded-For` on a server reached directly and walk past every IP rate limit. Empty means "PHP sees the client";
   the production check warns, because only the operator knows the network.
3. **`php artisan rakyt:production-check`** fails on settings that are unsafe or break customers whatever the hosting
   (debug, non-production env, plain-HTTP URL or cookie, local public host, sync queue, array cache/session, log mailer)
   and only warns on settings that depend on the server (proxies, log level, Sentry, backups). HTTP→HTTPS redirection
   stays with the web server (Forge's Nginx, the self-hoster's proxy); the setup checklist verifies it.
4. **Log redaction (A24) polish:** keys are normalised (camelCase, kebab-case) before matching; an email inside any
   string becomes `[pii]@domain` — the domain is kept because it helps debug delivery and is not personal on its own;
   paginators and API resources log their items as class + key; secret-looking short keys (`pin`, `otp`, `pass`, `pwd`)
   match only as whole key segments so `passenger_count` or `shipping` stay readable; Laravel's emergency logger is
   redacted through a `LogManager` subclass bound in `bootstrap/app.php` (earlier than any provider, which may already
   resolve the logger).
5. **Guards instead of reminders** for follow-ups that only matter later: queued classes may hold only typed ids (R17),
   and no model may soft-delete until `ExistsInCurrentOrganization` handles it (R10).

## Consequences

- Good: a new seller route without tenant protection fails CI; production misconfiguration is caught by one command.
- Bad / costs: the sweep needs a fixture for every new route parameter (it fails with a clear message until added);
  email masking hides the local part even where it would help support (look it up by id instead).
- Follow-ups: run the production check on production (C2); second restore rehearsal (C3).

## Alternatives considered

- A manual C1 review only — accurate for a day.
- Trusting all proxies by default (common in PaaS templates) — unsafe when the server is reachable directly.
- `spatie/laravel-health` / Laravel's `about` command for the production check — they report state, not our
  launch-blocking rules.
