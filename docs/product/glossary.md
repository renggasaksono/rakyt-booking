# Glossary

Use these words in code (English column) and UI copy (Bahasa column) consistently.
Source of UI wording: [design mockup](../design/README.md).

| Code / English | UI (Bahasa Indonesia) | Meaning |
|---|---|---|
| organization | usaha | The seller's business. Tenant boundary — every seller-owned record belongs to one. |
| organization time zone | zona waktu (WIB/WITA/WIT) | Used to compute and show deadlines. All storage in UTC ([ADR-0014](../decisions/0014-timezones-utc-storage.md)). |
| plan | paket | `free` / `pro` / `business`; limits live in config (ADR-0010). No limits enforced in P0; free-tier limits not decided yet (ADR-0019). |
| email verification | verifikasi email | Confirms the seller's email; reminder only in P0, never blocks onboarding or publishing ([ADR-0012](../decisions/0012-email-password-authentication.md)). |
| onboarding | — (Langkah n dari 4) | Guided first run: Usaha → Trip → Jadwal → Pembayaran → publish. |
| seller, operator | operator | Person running the organization. |
| customer | pelanggan, pemesan | Person booking a trip. No account required. |
| trip | trip | Reusable offering (description, photos, base price, booking mode). E.g. "Karimunjawa 3H2M Open Trip". |
| trip status | draf / terbit | `draft` (not public) or `published` (on the public page). |
| publish / unpublish | terbitkan / sembunyikan | Make a trip public, or hide it again. |
| publish checklist | siap terbit n/5 | What a trip needs before it can be published. |
| inclusions / exclusions / terms | termasuk / tidak termasuk / ketentuan | Trip detail sections. |
| meeting point | kumpul & jadwal | Where and when participants gather. "Sampai hari keberangkatan" closes 1 h before this time. |
| base price | harga dasar | A trip's default price per person; used by departures without a price override. |
| price override | harga (per keberangkatan) | Price set on one departure; empty = base price. |
| effective price | harga / orang | `price_override ?? base_price`. Copied onto a booking when it is created (ADR-0005). |
| trip type | jenis trip | A label + creation-time preset only (behaviour keys off booking mode + duration, never off type): `open_trip` (jadwal tetap, gabung — 1 hari atau lebih) → scheduled, `private` (pelanggan ajukan tanggal) → request_date. Day Trip was dropped 2026-10-22; a day trip is an Open trip with a 1-day duration. |
| booking mode | cara pesan | `scheduled` (jadwal tetap) or `request_date` (pelanggan ajukan tanggal). |
| departure | keberangkatan, jadwal | A specific bookable occurrence of a trip: dates, seats, optional price override, booking deadline, open/closed. |
| duration | durasi | Days + nights, e.g. 3H2M = 3 hari 2 malam. End date is derived from it. |
| capacity / seats | kapasitas / kuota | Total seats on a departure. UI copy says "kuota", not "kursi", so it fits activities too (ADR-0037). |
| seats taken | terisi | Seats held + paid on a departure. |
| seats left | sisa kuota | capacity − seats taken. |
| full | penuh | Departure is open but seats taken = capacity. |
| departure status | buka / tutup pemesanan | `open` or `closed` (`closed_reason`: `manual` or `deadline`). |
| booking deadline | tutup pemesanan / tutup pesan | When a departure stops accepting bookings, e.g. H-3 = 3 days before, 23.59. |
| H-n | H-n | n days before departure date. |
| booking deadline preset | tutup pesan | `same_day`, `h1`, `h3`, `h7`, `custom`. |
| date request | ajukan tanggal | Customer asks about a date for a request-date trip. P0 (F-004, "Option B"): the "Ajukan tanggal →" CTA hands off to WhatsApp (`whatsapp.date_request`); there is no in-app request record or inbox — that is deferred to P1. |
| booking | pesanan | A customer's reservation on a departure. |
| booking form | data pemesan | The customer's form (Nama lengkap, Nomor WhatsApp, Jumlah peserta, Catatan) at `/<slug>/<trip>/pesan` (F-005). |
| participants | peserta, jumlah peserta | Number of people on one booking; each takes one seat. |
| unit price | harga / orang (pada pesanan) | The departure's effective price copied onto a booking when it is created; later price changes never alter it (ADR-0005, ADR-0026). |
| booking total | total | `participants × unit price`, integer rupiah. |
| booking code | kode usaha | 3–4 upper-case characters identifying a seller inside booking references (`BRM`), derived from the slug at sign-up, unique, fixed in P0 (ADR-0026). |
| booking reference | kode pesanan | Human-readable ID, e.g. `RKB-BRM-1024-0142`: seller's booking code, `MMDD` = departure start date, `NNNN` = the seller's own booking counter; unique across the platform (ADR-0026). Display only — never grants access. |
| booking access token | — (in link) | Unguessable token in the customer's booking/payment link ([ADR-0017](../decisions/0017-customer-booking-access-token.md)). |
| customer booking page | halaman pesanan | `rakyt.id/<slug>/pesanan/<token>` — the customer's page for one booking: reference, status, hold countdown, payment (F-005, F-006; ADR-0027). |
| seat hold | kuota ditahan | Seats reserved for an unpaid booking for 2 hours; uploading payment evidence stops the clock until the seller reviews it (ADR-0006). |
| hold expiry | waktu pembayaran habis, kuota dilepas | An `awaiting_payment` booking reaching `hold_expires_at`: it becomes `cancelled` with reason `hold_expired` and its seats return (F-005). |
| holding statuses | — | Booking statuses that take seats: `awaiting_payment`, `needs_review`, `paid`. `seats_taken` = their participants summed (ADR-0026). |
| payment record | pembayaran | Amount due/paid, evidence, verification for a booking. |
| payment evidence | bukti transfer | Photo/screenshot uploaded by the customer. |
| payment instructions | instruksi pembayaran, rekening | Seller's bank / e-wallet / QRIS details shown to customers. |
| payment method | rekening / metode pembayaran | One bank or e-wallet account, or a QRIS image (F-006), in the payment instructions; belongs to the organization. Cash / pay-on-arrival is P1 (ADR-0030). |
| deposit | DP (uang muka) | Partial payment (P1). |
| public page | halaman publik | `rakyt.id/<slug>` — the seller's shareable booking page. |
| seller page / trip page | halaman usaha / halaman trip | The two public pages: `rakyt.id/<slug>` lists published trips; `rakyt.id/<slug>/<trip-slug>` shows one trip and its departures (F-002). |
| from-price | mulai Rp… | Lowest effective price among a trip's bookable departures, else its base price. Shown on trip cards and the F-003 preview. |
| bookable | bisa dipesan / tidak bisa dipesan | Departure that accepts bookings now: trip published and scheduled, departure open, before its deadline, seats left, not started (F-003 rule). |
| link preview | pratinjau link | Title, text and photo WhatsApp/IG show for a shared link, from Open Graph tags (ADR-0024). |
| booking link / slug | link booking | The `<slug>` in `rakyt.id/<slug>`; lowercase, 3–30 chars; locked after first publish in P0. |
| audit event | riwayat perubahan | Append-only record of an important change (who, what, before/after, when, and for admin actions why). Not shown to sellers in P0; the platform admin reads them in "Log audit" (`/admin/audit`, F-015). |
| quick edit | edit cepat | Mobile sheet to change price, seats, open/closed in < 30 s. |
| today | hari ini | Seller dashboard home. |
| action needed | perlu tindakan | Bookings the seller must act on: `needs_review`, and `awaiting_payment` with an active hold. Listed first on Hari ini; its count is the nav badge (F-007). |
| seat bar | lunas · ditahan · kosong | A departure's seats split into paid, held (`awaiting_payment` + `needs_review`) and empty, with a text summary (F-007). |
| seller cancellation | batalkan pesanan | The seller cancels a holding booking: `cancelled` with `cancel_reason = seller`, seats returned; refunds stay outside Rakyt (F-007, ADR-0003). |
| last activity | aktivitas terakhir | In the admin seller directory: when the organization's owner last signed in successfully (`users.last_login_at`); "Belum pernah masuk" until the first sign-in. F-012. |
| platform admin | admin | Rakyt operator (the product owner in the MVP) with access to `/admin` across organizations. Not a member of any organization. ADR-0011. |
| suspended (organization) | ditangguhkan | Organization blocked from new activity by the platform admin (with a required reason; reactivated the same way): its link shows "tidak tersedia", no new bookings, payment instructions or evidence uploads, its members cannot sign in. Data, existing bookings and holds' expiry are unchanged. F-014, ADR-0040. |

## Booking & payment statuses

| Code | UI | Glyph | Meaning |
|---|---|---|---|
| `awaiting_payment` | Menunggu pembayaran | ◷ | Seat held, no proof yet |
| `needs_review` | Perlu dicek | ◐ | Proof uploaded, seller to verify |
| `paid` | Lunas | ✓ | Paid and confirmed |
| `rejected` | Ditolak | ✕ | Proof rejected; terminal and does not hold seats — the seats are released and the customer re-books (F-006, ADR-0030) |
| `cancelled` | Dibatalkan | – | Cancelled or hold expired (`cancel_reason`: `hold_expired`, later `seller`) |
| `completed` | Selesai | ☑ | Trip has happened |

> The blueprint names booking statuses *pending, confirmed, cancelled, completed*; the mockup refines payment states.
> Decided 2026-10-19 ([F-005 Q3](../features/F-005-customer-booking-and-seat-hold.md#open-questions),
> [ADR-0026](../decisions/0026-booking-record-and-lifecycle.md) §1–2): this one set lives on `bookings.status`;
> *pending* (`awaiting_payment`, `needs_review`) and *confirmed* (`paid`) are UI groupings.
| core | — | The open-source app: the whole booking product, tenancy and the admin area (ADR-0043). Never references the cloud package. |
| cloud package | — | `rakyt/cloud` (`packages/cloud` until launch): rakyt.id-only code — the marketing landing, later billing and plan entitlements (ADR-0043). |
| install mode | — | `RAKYT_MODE`: `single` = one seller per install (self-hosted; sign-up closes once the seller exists, no admin area), `multi` = the platform (rakyt.id). F-018. |
| self-hosted install | — | A copy of core run by an operator on their own server, set up with `php artisan rakyt:install` ([self-hosting guide](../self-hosting.md)). |
| heartbeat | — | A "last ran at" timestamp the scheduler, the queue worker and the daily backup write; the health endpoint `/up` reports `degraded` (503) when one is stale (F-009 B3/B7, ADR-0044). |
| health endpoint | — | `GET /up`: `ok` / `degraded` per check (database, cache, scheduler, queue, backup), polled by the uptime monitor (F-009 B6). |
| staff-assisted recovery | pemulihan akun | `php artisan account:recover`: Rakyt staff move a seller who lost their email to a new verified one, after the identity checks in [account-recovery.md](../operations/account-recovery.md) (F-009 B11c). |
