# Waypoint: Product & Technical Specification

Rebuild-from-scratch spec, derived from the existing codebase (Laravel + Inertia/Vue app, branch `waypoint-design-system`) plus product decisions confirmed with the owner.

Legend: **[EXISTS]** implemented today · **[NEW]** required in the rebuild, not in the current code · **[FIX]** exists but is broken, incomplete or insecure, so rebuild it properly · **[DROP]** do not carry over.

---

## 1. Product overview

A **mobile-first web app (installable PWA)** for organizing **orienteering competitions**. Everything (organizing, registering, running, watching results) must work comfortably on a phone.

An organizer creates a competition, defines its checkpoints (GPS point + clue + printable QR code), and registers kids. On race day, each kid logs in on their phone (via QR card, no password), starts the race, and scans QR codes placed at the checkpoints. The server records timestamps and produces a live leaderboard.

### Competition types (two at launch)

| Type | Key | Rule | Status |
|---|---|---|---|
| **Sequential** ("one by one") | `sequential` | Checkpoints must be found in the defined order. The clue for checkpoint N+1 is revealed only after checkpoint N is scanned. Out-of-order scans are rejected. | Logic **[EXISTS]** but type is implicit. Make it an explicit field **[NEW]**. |
| **Free order** ("all points, any order") | `free_order` | All checkpoints are listed (clue and location) from the start. The runner scans them in any order. | **[NEW]** |

The model must make adding a third type cheap: the type is an enum plus a strategy class holding the scan-validation and visibility rules (see §8).

### Roles

| Role | Can do |
|---|---|
| `administrator` | Everything an organizer can, plus the "General" settings area (currently an empty placeholder) and managing organizers. |
| `organizer` | Manage competitions, checkpoints, competitors, and user accounts (including generating login QR cards). Currently organizers see **all** competitions, not only their own (see Open Questions). |
| `competitor` (default) | Browse competitions, register, run races, view results and own history. |

`administrator` implies organizer rights (`isOrganizer()` is true for admins).

---

## 2. Tech stack (use latest stable at project start; verify versions on kickoff)

- **Backend:** PHP (latest stable), **Laravel** (latest major), Eloquent, Form Requests for validation, Policies for authorization, backed enums.
- **Frontend:** **Inertia.js** (latest, v2+) with **Vue 3** (`<script setup>`), **Vite**, **Tailwind CSS** (latest). The current repo mixes Bootstrap, SCSS and inline styles, and uses the deprecated `@inertiajs/inertia-vue3` package. Don't carry that over.
- **PWA:** `vite-plugin-pwa` (manifest, service worker, install prompt, offline shell).
- **QR:** server-side generation with `endroid/qr-code` (or `bacon/bacon-qr-code`); client-side scanning with `vue-qrcode-reader` (or `qr-scanner`).
- **Maps:** Leaflet + OpenStreetMap tiles (**use HTTPS tiles**; the current code uses `http://`). `leaflet-routing-machine` is only used to draw a route between checkpoints in the organizer view; optional.
- **Auth:** Laravel Breeze/Fortify-style email+password, **plus** QR-token login (see §5.2). Sanctum only if an API for a native app is later needed.
- **Realtime (required [NEW]):** Laravel Reverb + Echo push updates instead of the current 10-second polling. Events: `ScanRecorded` (leaderboard, matrix and organizer race-control views update), `CompetitionStatusChanged` (runners see the race go live or finish, mass start fires), `RunFinished`. Public-to-authenticated channel per competition (`competition.{id}`), authorized for registered competitors and organizers. Polling remains as a reconnect fallback. The repo has Reverb installed but only a `TestEvent` wired.
- **i18n:** `lang/*.json`; **Bulgarian (`bg`) and English (`en`)** at minimum. Locale is a URL prefix `/{locale}/...` (2-letter) and sets app locale and URL defaults.
- **DB:** MySQL or PostgreSQL, UUID primary keys, soft deletes on users and competitions.
- **Ops:** Docker (Sail for dev, FrankenPHP/Octane for prod), queue worker (for welcome emails), scheduler. Optional Laravel Pulse for monitoring.
- **Tests:** Pest/PHPUnit feature tests for every rule in §7 and §8, plus browser tests for the runner flow.
- **Dropped from the current stack:** Socialite (installed, unused), Horizon (referenced in `start.sh`, not installed), the duplicate Bootstrap admin theme, and the `TestEvent`/`TestChannel` scaffolding.

---

## 3. Domain model

All IDs are UUIDs (ordered UUIDs). Timestamps in UTC; display in the competition's/user's timezone **[NEW: the current code is timezone-naive]**.

### 3.1 `users`
| Field | Notes |
|---|---|
| `id` uuid PK | |
| `name` string(255) | required |
| `email` string, unique | required today. **[NEW]** Make it **nullable** for kid accounts that log in only by QR (see Open Questions). |
| `email_verified_at` | |
| `phone` string nullable | |
| `password` | for QR-only accounts, a random 16-char password is set and never shown |
| `role` enum `administrator\|organizer\|competitor`, default `competitor` | |
| `remember_token`, `welcome_valid_until`, timestamps, `deleted_at` | |

API representation of role/status enums is `{id, name}` where `name` is the translated label (a pattern used by selects in the UI). Keep this, or expose enum + translate on the client.

### 3.2 `competitions`
| Field | Notes |
|---|---|
| `id`, `name` (255, required), `description` (text, ≤2500 in validation) | |
| `date` timestamp | race date/time |
| `status` enum `inactive\|active\|started\|finished`, default `inactive` | see lifecycle below |
| `type` enum `sequential\|free_order` **[NEW]** | |
| `start_mode` enum `per_runner\|mass` default `per_runner` **[NEW]** | `per_runner`: the runner taps Start and their clock begins. `mass`: everyone's clock begins at the same moment; the organizer triggers the start (status → `started` sets `started_at`), and runners' clocks use that timestamp. |
| `time_limit_minutes` nullable int **[NEW]** | Optional. When set, a run ends automatically after this many minutes (from the runner's start, or from the mass start). Scans after the limit are rejected. |
| `location_visibility` enum `with_clue\|on_request\|never` **[NEW]** | `with_clue`: map location is shown together with the clue. `on_request`: the runner sees only the clue text and must tap "Show location" to see it, which costs points (see §5.4). `never` (the default for a new competition): runners never see coordinates, not even after scanning; the clue is all they get and nothing can be bought. |
| `location_penalty_percent` int 0–100, default 50 **[NEW]** | Share of a checkpoint's own points deducted when the runner reveals its location (rounded to whole points). Only used when `location_visibility = on_request`. |
| `hint_penalty_percent` int 0–100, default 50 | Share of a checkpoint's own points deducted when the runner reveals its extra hint. A percentage, so a penalty can never exceed what the checkpoint gives. |
| `started_at` nullable timestamp **[NEW]** | Set when an organizer moves the competition to `started`. |
| timestamps, `deleted_at` | |

**Status lifecycle** (changed manually by an organizer via the edit form today; **[NEW]** add explicit actions and guards):

```
inactive (draft, hidden from runners)
   → active   (open for registration, shown as "open/upcoming")
   → started  (live: registered runners can start and scan)
   → finished (results are final, read-only)
```

UI naming in WAYPOINT: `started` = **live**, `active` = **open**, `finished` = **done**.

### 3.3 `checkpoints`
| Field | Notes |
|---|---|
| `id`, `competition_id` FK (cascade delete) | |
| `name` (255), `description` (text, ≤2500, the clue) | |
| `lat`, `lon` | **[FIX]** current migration uses `float(8,6)`, which loses precision. Use `decimal(9,6)` or `double`. |
| `order` smallint | 1-based. Set by array index on save. Enforced for `sequential`; informational for `free_order`. |
| `points` smallint, default 10 **[NEW]** | Score for scanning this checkpoint (organizer can vary per checkpoint). |
| timestamps | |

### 3.4 `competitors` (registration pivot)
`competition_id`, `user_id`, `date` (registration time); unique (`competition_id`,`user_id`). **[FIX]** The current migration declares the foreign keys incorrectly (`->foreign('id')->on()` on a plain column), so no FK is actually created. Create real FKs with cascade delete.

### 3.5 `ranking` (a run + scans in one table)
**[NEW]** Whichever structure is used, each scan also carries `location_revealed` (bool, default false) and `points_awarded` (checkpoint points minus the penalty if the location was revealed before scanning). Reveals are recorded when the runner taps "Show location", not only at scan time, so reveal-then-never-scan can't be used to peek for free: a `location_reveals` record (run, checkpoint, revealed_at) is the source of truth.

One table stores both the start of a run and every checkpoint scan:

| Field | Notes |
|---|---|
| `competition_id`, `user_id` | |
| `checkpoint_id` nullable | `NULL` = the **start record** for this runner. Non-null = a checkpoint scan. |
| `date` timestamp | server time of start/scan |
| `device` uuid | device token issued at start (see §7.4) |

Unique (`competition_id`,`checkpoint_id`,`user_id`). **[FIX]** In MySQL a unique index doesn't dedupe `NULL` checkpoint IDs, so a runner could be started twice. In the rebuild, prefer two tables, `runs` (competition, user, started_at, finished_at nullable, device) and `scans` (run_id, checkpoint_id, scanned_at) with a unique (`run_id`,`checkpoint_id`), or enforce a partial unique index on the start row.

### 3.6 Relationships
`Competition` hasMany `Checkpoint` (ordered by `order`); `Competition` belongsToMany `User` via `competitors` (pivot `date`); `Competition` belongsToMany `User` via `ranking` (pivot `date`); `Checkpoint` belongsToMany `User` via `ranking`.

---

## 4. Information architecture / screens

Target UI is the **WAYPOINT** design language (dark "Race Control" theme with light/dark toggle), **redesigned mobile-first** for both organizers and kids. Bottom tab bar on phones. Sidebar or top nav only on larger screens, as an enhancement.

### 4.1 Design system (WAYPOINT) **[EXISTS as desktop comps]**
- **Tokens:** CSS custom properties for two palettes (dark default, light variant); fonts: a display face and a mono face for clocks/CP codes; radii; keyframes (`ori-pulse`, `ori-slide`). Status colors via variables (`--wp-green`, `--wp-blue`, `--wp-gold`, `--wp-purple`, …), not hard-coded hex, so both themes stay legible.
- **Theme:** preference stored in `localStorage.theme`; applied via `data-theme`/class on the root. Sun/moon toggle in the top bar. Default follows the OS (`prefers-color-scheme`).
- **Components:** `Shell` (top bar and nav), `Icon` (Lucide-style SVG set), `Badge` (status pill), `StatCard` (KPI tile), `SectionHeader` (title, count, "view all", live dot), `CompetitionCard` (grid and wide variants), `Leaderboard` (ranked rows with medals for top 3), `CheckpointMatrix` (runner × checkpoint grid), `RunnerPhone` (the field-app screen).
- Typography/spacing must follow the tokens; no inline styles in the rebuild.

### 4.2 Screens

**Public / auth**
- Login (email+password), Register, Forgot/Reset password, Verify email, Confirm password. **[EXISTS]**
- **QR login** (scan card → confirm "Login as {name}" → signed in). **[EXISTS, FIX]**
- **Welcome / set-password page** for a newly created user, opened from the emailed link (valid 24h). **[EXISTS: the controller renders `Welcome/Index`, but that Vue page is missing from the repo; build it.]**
- Locale switch (bg/en).

**Competitor**
1. **Home / Dashboard:** KPI tiles (see §6.1) and Active & Upcoming competitions (top 3) and Past competitions preview (5). **[EXISTS in WAYPOINT]**
2. **Competitions list:** Live and open competitions as cards (name, date, status badge, checkpoint count, runner count, registration closing date). Separate **Past** list (latest 50) showing winner and finisher count. **[EXISTS]** Add search/filter **[NEW]**.
3. **Competition detail:** header, description, status, date, tabs:
   - **My progress** (only if registered and not `active`)
   - **Competitors** (registered list)
   - **Ranking / Leaderboard** (+ checkpoint matrix); auto-refresh every 10 s while live **[EXISTS]**
   - **Register** button when status is `active` and the user isn't registered (confirm modal). Tab is deep-linkable via URL hash. **[EXISTS]**
4. **Runner (field mode):** the core screen, see §5.4. **[EXISTS as mockup + partial logic]**
5. **QR scanner** (camera, full screen on phones): detects checkpoint QR or login QR and routes to the matching confirm step. **[EXISTS]**
6. **Profile:** general info; "My competitions" (competitions I'm registered in; currently only `started` ones are listed). **[EXISTS]** Add history of past runs with times and ranks **[NEW]**.

**Organizer / Administrator** (gated by role + password-confirmation prompt, see §5.1)
7. **Competitions admin list:** searchable (name/description), paginated (10), columns name/status/date/counts, actions edit/delete. **[EXISTS]**
8. **Competition editor** (full screen, 3 tabs):
   - *General:* name, description, date (datepicker), status, **type [NEW]**.
   - *Checkpoints:* ordered list (name, lat, lon, drag to reorder **[NEW]**, today order = insertion order); add/edit modal with name, clue, lat/lon inputs **and a tap-on-map picker** (map click sets lat/lon; new checkpoints start near the previous one); remove with confirm; **print QR sheet** per checkpoint (QR + name + clue, opens browser print); **map overview** of all checkpoints with route line.
   - *Competitors:* add/remove registered users from the user list.
   Checkpoints and competitors are edited locally and saved with the competition in one request; each modal validates server-side before adding to the local list. **[EXISTS]**
9. **Users admin:** list (paginated, 10, sorted by name), add/edit (name, email, phone, role), delete (soft), **show login QR** for a user, welcome email on create. **[EXISTS]**
10. **General settings** (administrator only): empty placeholder today. **[EXISTS as stub]**

**Global**
- Top bar: logo, QR-scan button, theme toggle, user menu (profile, my competitions, sign out).
- Flash messages (success/error toasts), breadcrumbs (optional on mobile).
- **PWA install prompt** (shown once, dismissal remembered in `localStorage`). **[EXISTS]**
- Fallback route redirects to the dashboard with the current locale.

---

## 5. Feature specifications

### 5.1 Authentication & authorization
- **Registration** (public): name, email (unique), password (confirmed, framework default strength rules) → creates a `competitor`, fires `Registered`, logs in. **[EXISTS]** Decide whether public registration stays open or invite-only (Open Questions).
- **Login:** email + password (with "remember me"); throttled; session regenerated; sets `auth.password_confirmed_at` so the user isn't immediately asked to confirm their password. **[EXISTS]**
- **Password reset** by emailed link; **email verification** with signed link, throttled `6,1`. **[EXISTS]** All app routes require `auth` + `verified`.
- **Password confirmation:** every `/administration/*` route requires a recently confirmed password. **[EXISTS]**
- **Role gates:** `organizer` middleware on the whole `/administration` tree (403 otherwise); `administrator` middleware on General settings. Use Policies/Gates in the rebuild.
- **Throttling:** the `web` rate limiter wraps the app routes.
- **Account creation by an organizer:** a random password is set; the user receives a **welcome notification** (link valid 24h) to set their own password. **[EXISTS]** Via `spatie/laravel-welcome-notification` or an equivalent signed-link flow.

### 5.2 QR login for kids **[EXISTS → FIX]**
Purpose: kids without email/password log in by scanning a card shown or printed by an organizer.

Current behavior: the admin screen renders a QR encoding `…/auth/login?id=<encrypted user id>&time=<encrypted unix time>`. On scan, the client calls `GET auth/details` to display the account name ("Login as {name}"), then `POST auth/login` which logs the user in with "remember me".

Rebuild requirements:
- **[FIX]** Enforce the `time` check (today a TODO; QR codes never expire) and prefer a **server-stored, single-use or revocable login token** over an encrypted id. Short TTL when shown on screen; a longer-lived, revocable token for printed cards.
- **[FIX]** `POST` login must validate the token and **only expose the name** (never the whole user record) on the details call.
- **[FIX]** Rate-limit both endpoints.
- Organizers can regenerate/revoke a user's QR.
- **[NEW]** Printable "login cards" for many users at once (name + QR).
- Must work when the scanner is the same phone that will then run the race: after login, redirect to the Runner screen.

### 5.3 Competition browsing & registration
- Lists by status: live (`started`), open (`active`), past (`finished`). `inactive` competitions are hidden from competitors **[NEW: today inactive items are only visible in admin]**.
- Each card shows: name, date, status, number of checkpoints, number of registered runners, and registration closing date (**currently the day before the race date, which is hard-coded**; make it an explicit `registration_closes_at` field **[NEW]**).
- Registering: `POST` a confirm; idempotent (already registered → no-op). **[FIX]** Today the controller doesn't check that the status is `active`; add this rule server-side.
- Competitor list on a competition shows only `id` and `name` (privacy: never expose email/phone to other competitors). **[EXISTS]**
- Competitors may also be added/removed by an organizer in the editor.

### 5.4 Running a race (field mode): the core flow
1. **Precondition:** competition `started` and the user is registered.
2. **Start run:** (`per_runner` mode; in `mass` mode the run records are created for all registered runners when the organizer starts the race, and each runner's device token is issued the first time they open the Runner screen.) `POST competitions/{id}/start` creates the start record (`checkpoint_id = NULL`, `date = now`) and a new **device token** (ordered UUID), stored on the row and sent to the client as an **encrypted cookie `device`, lifetime 1 year**. Errors: not started; not registered. **[FIX]** Reject a second start for the same user (today it silently creates duplicate/ambiguous rows).
3. **Runner screen** shows (all **[EXISTS]** unless noted):
   - Competition name, runner name, "ON COURSE" pulse badge
   - **Elapsed time:** big mono clock, counted live in the client from the server's start timestamp, frozen when the course is complete
   - **Last cleared** checkpoint (e.g. `CP3`) and **progress** `done / total`
   - Segmented progress bar (done = green, current = amber, remaining = dim)
   - **Next objective:** `CPn` label and its **clue text** (checkpoint description). In `sequential`, only the next clue is shown; in `free_order`, **[NEW]** the full list of remaining checkpoints with clues, and the map, is shown.
   - **Show location [NEW]** (when `location_visibility = on_request`): the clue is shown first; a "Show location (−N pts)" button asks for confirmation, then `POST checkpoints/{id}/reveal-location` records the reveal and returns lat/lon. After that the map pin and bearing/distance appear for that checkpoint. The penalty is applied to that checkpoint's score.
   - Bearing / distance to next checkpoint: placeholders (`—`) today **[NEW]**: compute from device geolocation → checkpoint lat/lon (compass bearing and meters), opt-in permission. Only available once the location is visible.
   - **Countdown [NEW]:** if `time_limit_minutes` is set, show remaining time; at zero the run ends and the screen shows the final result.
   - **Mass start [NEW]:** with `start_mode = mass`, the runner screen shows a "Waiting for start" countdown until the organizer starts the race; there is no Start button.
   - Feedback banner for success ("CP3 confirmed") or error (auto-dismiss after 3.5 s for success)
   - **Scan** button opens the camera scanner
   - **Skip/out-of-order** button: today it's a **fake** that only displays "Out-of-order scan blocked". **[DROP]** In `sequential`, remove it; in `free_order`, it makes no sense.
   - Progress polling every 10 s **[EXISTS]** (replace with realtime push if Reverb is adopted).
4. **Scan flow:** camera scans QR → payload is the checkpoint's `…/checkpoints/{uuid}/register` URL → the client fetches checkpoint + competition name and shows a **confirmation** ("Competition: X / Checkpoint: Y / Register") → `PUT checkpoints/{id}/register`.
   - **[FIX]** The current Runner screen **bypasses the QR and just registers "the next checkpoint" by id when the Scan button is pressed**, so any QR scan isn't actually verified. In the rebuild the scan must come from the actual QR payload.
   - Checkpoint QR payload should be an **opaque, non-guessable token** (not just the checkpoint id) **[NEW]**, so a kid can't forge the URL from the clue.
5. **Finish:** the run is complete when all checkpoints are scanned (sequential: last in order; free order: all). **[NEW]** Store `finished_at`, show a "Course complete" screen with total time and current rank. Today the finish is only inferred.
6. **Resilience [NEW]:** poor connectivity in the woods. Queue scans offline (service worker / IndexedDB) with the **client timestamp** and device token, then sync; the server accepts scans within a tolerance and orders by client time. Show a clear "pending sync" state.

### 5.5 Scan validation rules (server-side, in order) **[EXISTS]**
A checkpoint scan is accepted only if all pass; each failure returns HTTP 400 with a message:
1. Competition status is `started` → "Competition is not started"
2. User is registered in the competition → "You are not registered for this competition"
3. User hasn't already scanned this checkpoint → "You have already registered on this checkpoint"
4. A `device` cookie exists → "Device not found"
5. The decrypted device token matches the **start record** for this user/competition → "The device used is not the same" (**anti-cheating: one kid, one phone per run**)
6. **Type-specific rule:**
   - `sequential`: every checkpoint with a lower `order` already has a scan by this user → "You have to register on previous checkpoints"
   - `free_order`: no ordering check
7. **[NEW]** If `time_limit_minutes` is set and the run's elapsed time exceeds it → "Time limit exceeded"; the run is closed.
8. On success: insert scan with `date = now`, `device` = token, `points_awarded` (checkpoint `points` minus `location_penalty_percent` and `hint_penalty_percent` of those points for whatever was revealed on this checkpoint, each rounded to whole points, never below 0).

Also **[NEW]**: reject scans from a user whose run has `finished_at` set; optional **geofence check** (device location within N meters of the checkpoint) as a configurable anti-cheat.

### 5.6 Progress ("my progress")
`GET competitions/{id}/progress` returns for the current user: the ordered checkpoints with `id, name, order, date` (scan time or null), and `time` (seconds from start to latest scan). Returns `[]` if the user hasn't started.

Clue visibility (**sequential**): `description`, `lat`, `lon` are returned only for checkpoints up to and including the next unscanned one (the current implementation reveals `done + 1` checkpoints, which includes the target of the next scan). Everything after is stripped server-side. In **free order**, all fields are returned from the start.

**[DROP]** The Progress tab contains a hard-coded, fake "activity timeline" (lorem ipsum). Replace it with the real list of scans (checkpoint name, scan time, split time since previous scan).

### 5.7 Ranking / leaderboard
`GET competitions/{id}/ranking` returns, per competitor with any ranking rows: scanned checkpoints (sorted by time), total `time` (seconds from the run's first record to its latest record), `start` time (HH:mm); plus lookup maps of competitors and checkpoints (names only).

**[NEW] Scoring:** a runner's score is the sum of `points_awarded` over their scans. **Sort order: higher score first, then more checkpoints, then lower total time.** With default settings (equal points, no location penalty) this equals the original "more checkpoints, then less time". The leaderboard shows score alongside `done/total`.

**Original sort order (current code):** more checkpoints first; ties broken by lower total time. **[FIX]** For ranking, "time" should be start → last scan (or `finished_at`) per run; make that explicit. Runners who started but scanned nothing appear at the bottom with 0 checkpoints.

UI: leaderboard rows (rank, medals for 1-3, name, `done/total`, time, start time) with a tap-through to that runner's list of scans (checkpoint, time); and a **checkpoint matrix** (rows = runners, columns = CP1…n, cell = scanned time/blank). The viewing user's own row is highlighted. Polls every 10 s while the competition is live. **[NEW]** In `free_order` the matrix also shows the order each runner took.

### 5.8 Dashboard & statistics (WAYPOINT) **[EXISTS]**
KPI tiles:
- **Total competitions** (all)
- **Active runners:** count of registrations in `started` competitions
- **Races completed today:** `finished` competitions dated today, "of N" competitions today
- **Avg finish time:** mean, over all (competition, user) pairs with scans, of (last scan − first scan), formatted `m:ss`; `—` if none

Active & upcoming: live first, then open, each ordered by date. Past preview: 5 latest finished with winner name (most checkpoints, then lowest time) and finisher count. **[FIX]** "Finisher count" today is just the registered count; make it the number of runners who actually completed the course.

### 5.9 Competition administration **[EXISTS]**
- List: search `LIKE %q%` on name + description; paginate 10; sorted by name; eager-load competitors and checkpoints.
- **Create/Update** validation: `name` required ≤255; `description` nullable ≤2500; `date` required date; `status` required and a valid enum (the select posts `{id, name}`); checkpoints each `name` required, `description` ≤2500, `lat`/`lon` numeric, `order` numeric; competitors each an existing user id. **[FIX]** The current `_rules()` builds nested rules with malformed strings (`"checkpoints.*.name => required|..."`), so nested validation doesn't actually run; use proper rule arrays.
- **Save strategy today:** delete-all-and-recreate checkpoints on every save. **[FIX]** This destroys checkpoint IDs and therefore breaks already-printed QR codes and existing scans. Upsert by id, only delete removed ones, and **block structural edits (add/remove/reorder checkpoints) once a competition is `started`**.
- Competitors are synced from the supplied list (pivot `date` preserved or set to now).
- Delete = soft delete with confirm modal.
- **Separate async validate endpoints** (`validate/{checkpoint|competitor}`) back the modal forms.
- **[NEW]** Duplicate a competition (copy checkpoints without scans); bulk-add competitors by CSV or by pasting names (creating kid accounts + QR cards).
- **[NEW]** Organizer "race control" view: live matrix of all runners with who's stuck, manual correction (add/remove a scan with audit note), force-finish, DNF/disqualify flag.

### 5.10 Users administration **[EXISTS]**
- List (10/page, sorted by name), add/edit (name, email, phone, role), soft delete with confirm.
- Create flow: random password, save, send welcome notification valid 24h.
- Show login QR modal ("Scan and login as {name}") per user.
- Validation: `name` required ≤255; `email` required email ≤255 (**[FIX]** no uniqueness rule on admin create/update; add it); `phone` nullable ≤255.
- **[NEW]** Role changes restricted to administrators; organizers can only create `competitor` accounts.

### 5.11 Checkpoint QR codes & printing **[EXISTS]**
- Per checkpoint, the server renders a PNG QR (1000 px, error correction **High**, UTF-8) returned as a data URI; the payload is the checkpoint register URL.
- Print modal shows QR + checkpoint name + clue and calls `window.print()` in a new window with the app's stylesheets. **[NEW]** Print all checkpoints of a competition on one sheet (A4, cut-out cards with CP number); include a "do not remove" notice and an optional short code fallback in case the camera fails.

### 5.12 Internationalization **[EXISTS]**
- `lang/bg.json` (translations for UI strings, status/role labels, durations such as second/minute/hour/day, and validation text) and an English baseline.
- Locale in the URL (`/bg/...`, `/en/...`); middleware sets locale and default URL param. Server-side `__()` and client-side `__()` helpers share the same JSON.
- Dates formatted per locale (`M j, Y` in the WAYPOINT pages today).
- **[FIX]** Several UI strings aren't wrapped in translation functions (e.g. install prompt, registration confirm text, table headers); the rebuild must translate every user-visible string.

### 5.13 PWA **[EXISTS]**
- Manifest: name from env, `display: standalone`, `start_url`/`scope` from env, icons 64/192/512 + maskable 512, theme/background `#ffffff` (**[FIX]** match the dark theme).
- Auto-updating service worker; install prompt toast (once; `localStorage['prompt-for-install']`).
- **[NEW]** Offline shell, cached competition data for the current run, and the offline scan queue from §5.4.

---

## 6. API / route surface (reference)

Current routes, all under `/{locale}/` and `auth` + `verified` unless noted. Rebuild as Inertia pages + a small JSON API for polling/scanning.

| Method | Path | Purpose |
|---|---|---|
| GET | `/` | dashboard |
| GET | `/waypoint`, `/waypoint/runner`, `/waypoint/competitions`, `/waypoint/past`, `/waypoint/competitions/{id}` | WAYPOINT pages |
| GET | `/competitions/{started\|futured\|passed}` | legacy lists |
| GET | `/competitions/{id}/details` | detail page |
| GET | `/competitions/{id}/progress` | JSON: my progress |
| GET | `/competitions/{id}/ranking` | JSON: leaderboard |
| POST | `/competitions/{id}/register` | register myself |
| POST | `/competitions/{id}/start` | start my run (sets `device` cookie) |
| GET | `/checkpoints/{id}/qrcode` | QR data URI |
| GET | `/checkpoints/{id}/details` | checkpoint + competition (used by scanner confirm) |
| PUT | `/checkpoints/{id}/register` | scan checkpoint |
| GET | `/profile`, `/profile/general`, `/profile/competitions` | profile |
| GET/POST | `/auth/details`, `/auth/login` | QR login (unauthenticated) |
| standard | `/register /login /forgot-password /reset-password /verify-email /confirm-password /logout` | Breeze-style auth |
| GET/POST | `/welcome/{user}` | welcome / set password |
| `administration/*` (organizer + password confirm) | `competitions` (list/add/update/delete/validate), `users` (list/add/update/delete/validate/qrcode), `general` (admin only) | admin |

**[FIX]** Several current endpoints are unprotected beyond login, e.g. any logged-in user can fetch any checkpoint's details and QR (`checkpoints/{id}/qrcode|details`). In the rebuild, checkpoint details/QR must be organizer-only (or visible only to a runner who has just scanned the real QR).

### 6.1 Statistics definitions
Defined in §5.8. Winner of a competition: most scanned checkpoints, then least time.

---

## 7. Business rules summary

1. Only `active` competitions accept registration; only `started` ones accept starts and scans.
2. One run per user per competition; one device per run (anti-cheat).
3. `sequential`: strict order; later clues hidden from the runner and from the API. `free_order`: any order; everything visible.
4. Ranking = higher score (points minus location-reveal penalties), then more checkpoints, then less time. Time = start → last scan.
4a. Optional time limit closes a run; `start_mode` decides whether the clock is per runner or shared.
5. A competitor sees other competitors' name and id only.
6. Organizers must re-confirm their password to enter the admin area.
7. Checkpoint identities are stable once QR codes are printed. Never recreate them on edit.

---

## 8. Architecture notes for the rebuild

- `CompetitionType` enum + `CompetitionRules` interface with implementations `SequentialRules` and `FreeOrderRules`, each answering: `canScan(run, checkpoint)`, `visibleCheckpoints(run)`, `isComplete(run)`. The scan controller and progress/ranking endpoints depend only on the interface. A new type = one new class + enum case.
- Controllers stay thin; scan registration lives in an action class (`RegisterScan`) with the validation chain from §5.5 as explicit, individually tested guards returning typed failures (translated messages, stable error codes for the client).
- Form Requests for all validation; Policies for competition/user management; enums with `label()` for translations.
- Resource classes to shape JSON; never return raw models (the current code returns whole `User`/`Checkpoint` models, leaking fields like phone and email, and hides columns ad hoc with `makeHidden`).
- Seeders and factories: admin user, N kid users, competitions of both types in every status, with runs and scans. (The current seeders already do this, except the status cast in `Status::Draft` doesn't exist and would throw on null.)
- CI: build + tests (existing `.github/workflows/build.yml`).

---

## 9. Known defects in the current code (do not replicate)

- Foreign keys declared incorrectly in migrations (`competitors`, `checkpoints`, `ranking`): no real FK or cascade.
- `lat`/`lon` `float(8,6)` is too low in precision.
- Competition save validates nothing nested (malformed rule strings) and deletes/recreates all checkpoints (new IDs, breaking QR codes and scans).
- Runner "Scan" button doesn't scan a QR, and "Skip" is a fake message.
- Progress tab shows hard-coded placeholder activity; map tiles load over HTTP.
- QR login has no expiry and exposes the full user model via `auth/details`; checkpoint details and QR endpoints are readable by any authenticated user.
- Unique index on `ranking` can't prevent duplicate start rows (NULL `checkpoint_id`).
- Past-competition "finishers" counts registrations, not finishers.
- `Status` cast `set()` references a non-existent `StatusEnum::Draft`.
- Welcome page component is missing; i18n coverage incomplete; registration open statuses aren't validated server-side.
- Stray tooling: Horizon referenced but not installed, Socialite unused, a `house-manager` package name and `BuildingTest` leftovers from another project.

---

## 10. Decisions (confirmed by the owner)

1. **Registration:** both. Public self-registration, and organizers can create accounts (including QR-only kid accounts).
2. **Kid data / safety:** no age categories, teams, consent flow or retention rules for now. Names visible to logged-in users only.
3. **Team/pair runs:** not supported. One account = one runner.
4. **Time limit:** optional per-competition setting (`time_limit_minutes`). Free-order ranking uses the same scoring as sequential.
5. **Clock start:** per-competition setting `start_mode` (`per_runner` or `mass`).
6. **Admin on phone:** yes, all organizer tasks, including placing checkpoints on a map, work on a phone.
7. **Organizer scoping:** all organizers see all competitions.
8. **Status changes:** manual by an organizer (explicit buttons) for now.
9. **Location visibility:** a per-competition setting. When set to `on_request`, the runner sees only the clue and may reveal the location with an extra action, which reduces the points for that checkpoint.
10. **Languages:** Bulgarian and English only.
11. **Realtime:** Laravel Reverb from day one.

12. **Penalty size:** configurable per competition as a percentage of each checkpoint's own points (`location_penalty_percent`, `hint_penalty_percent`), default 50%. A percentage rather than a fixed number, so a penalty can never exceed a small checkpoint's points while the button promises more.
13. **Time-limit overrun:** scans after the limit are ignored; earlier scans keep their score and the run is closed.
14. **Mass start trigger:** the organizer presses "Start race" (status → `started`); the competition `date` does not start it automatically.
15. **Location reveal in `free_order`:** `location_visibility` is independent of competition type; a new competition of either type starts at `never`, and `with_clue` or `on_request` can be chosen.
16. **Late registration:** organizers can add a runner after the competition has started.

## 11. Remaining open questions

None.
