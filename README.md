# Waypoint

Free, open-source, mobile-first PWA for organizing orienteering competitions. Organizers print QR codes for the
checkpoints; runners scan them with their phones (works offline), and the leaderboard updates live. The interface is
available in Bulgarian and English. Full product and technical specification: [SPEC.md](SPEC.md).

[MIT licensed](LICENSE) · [Contributing](CONTRIBUTING.md) · [Security policy](SECURITY.md)

## Stack

Laravel 13, Inertia 3 + Vue 3, Vite 8, Tailwind 4, Laravel Reverb (realtime), vite-plugin-pwa, Leaflet, vue-qrcode-reader, endroid/qr-code. MySQL 8 under Sail (dev and tests); any database Laravel supports in production.

Note: Reverb currently requires Guzzle 7, so `guzzlehttp/guzzle` is held at 7.x until Reverb supports Guzzle 8.

## Quick start (Laravel Sail)

You only need Docker. From this folder:

    cp .env.example .env          # skip if .env already exists
    ./vendor/bin/sail up -d       # first run builds the image (a few minutes)
    ./vendor/bin/sail artisan key:generate    # only if .env was just created
    ./vendor/bin/sail artisan db:seed      # demo data (the tables are created automatically on start)

`vendor/` must exist first. If you have no PHP locally, create it once with
`docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app composer:latest composer install`.

`sail up` starts everything in one go: the web app, MySQL, the **queue worker**, **Reverb** (realtime), the **scheduler**
and the **Vite dev server** with hot reload (it runs `npm install` itself on first start, so give it a minute). It also **applies any new
migrations on every start**, so after pulling new code you only need `sail up -d`.

| What | Where |
|---|---|
| The app | http://localhost:8085 |
| Emails (welcome and verification links) | http://localhost:8025 (Mailpit) |
| Realtime websocket | localhost:8080 (`REVERB_FORWARD_PORT`) |
| Vite dev server | localhost:5173 |

Sign in with `organizer@example.com` or `admin@example.com` (password `waypoint-demo-2026`), or as a kid with
`ivan@example.com` / `maria@example.com`. The seed also creates a live race ("City Dash") with runners part-way round, a
finished one, an open one and a draft. Useful commands:

    ./vendor/bin/sail logs -f           # all processes (queue, reverb, vite, web)
    ./vendor/bin/sail artisan test      # PHP tests, on MySQL
    ./vendor/bin/sail npm test          # JS unit tests
    ./vendor/bin/sail down              # stop (add -v to also wipe the database)
    ./vendor/bin/sail artisan migrate:fresh --seed    # reset the demo data

**Trying it on a phone.** The camera scanner needs HTTPS (or `localhost`), so a phone on your Wi-Fi opening
`http://<your-ip>:8085` can use everything except the scanner. For the scanner either expose the app over HTTPS
(`sail share`) or open the competition page that a printed QR points to with the phone's own camera.

## Time zone

The app runs on **Europe/Sofia** (`APP_TIMEZONE`). Competition and scan times are exact moments, shown to everyone in their
own phone's time zone, and the editor converts what an organizer types. The app's zone decides what "today" means on the
dashboard and how any server-written time reads. Times are stored as plain datetimes in that zone, so **choose it before
real data exists**: changing it later shifts every stored time by the difference.

## Where things live

- `app/Enums` - roles, competition status/type/start mode, location visibility, scan failures
- `app/Competitions/Rules` - one class per competition type (`SequentialRules`, `FreeOrderRules`)
- `app/Actions/RegisterScan.php` - the scan guard chain (SPEC.md section 5.5)
- `database/migrations` - competitions, checkpoints, competitors, runs, scans, location reveals, login tokens

## Authentication (done)

All routes live under `/{locale}/...` (`bg`, `en`; `/` redirects by `Accept-Language`). Controllers are in
`app/Http/Controllers/Auth`, and every endpoint that takes input has a FormRequest in `app/Http/Requests`.

- Email + password: register (always creates a `competitor`), login (5 attempts/min per email+IP), logout,
  forgot/reset password (same answer whether or not the address exists), email verification, password confirmation
- QR login for kids: organizers issue a code via `POST /{locale}/users/{user}/login-tokens` (`printed=true` for a
  90-day reusable card, otherwise a single-use code valid 5 minutes) and revoke with `DELETE` on the same URL.
  Scanning shows a "sign in as NAME?" page; only the POST signs in. Only a hash of the token is stored.
  Organizers can issue codes for competitor accounts only; administrators for anyone.
- Welcome link (`WelcomeNotification`, signed, 24 h) for accounts created by an organizer; works once.
- Accounts without an email (QR-only kids) count as verified.
- Middleware aliases `organizer` and `administrator`. Admin routes also use `password.confirm`.

## Race HTTP layer (done)

Under `/{locale}`, all behind `auth` + `verified`; every endpoint has a FormRequest. JSON clients get
`422 {message, code}` for refused actions (`code` is a stable `ScanFailure` value); page requests are sent back
with an error under `race`.

| Endpoint | Purpose |
|---|---|
| `GET competitions?tab=live\|open\|past&search=` | list (drafts are never listed) |
| `GET competitions/{id}` | detail page; drafts answer 404 to non-organizers |
| `POST competitions/{id}/register` | register (open competitions only, before `registration_closes_at`) |
| `POST competitions/{id}/start` | start my run; sets the `device` cookie (httpOnly, 1 year) that binds the run to this phone (see *Device binding*) |
| `GET competitions/{id}/progress` | my checkpoints; locked clues/locations are stripped server-side |
| `GET competitions/{id}/ranking` | leaderboard (score, then checkpoints, then time; names only) |
| `GET scans/{token}`, `POST scans` | preview / record a checkpoint scan from its QR token |
| `POST checkpoints/{id}/reveal-location` | pay points to see a location (`location_visibility = on_request`) |
| `PUT competitions/{id}/status` | organizer: inactive <-> active -> started -> finished; started -> active undoes a start while nobody has started a run (password confirm required) |

Runner screen: `GET /{locale}/run` (the user's live race: start/join, live timer with server-clock correction,
next clue or remaining checkpoints, reveal location, camera scanner). A checkpoint QR encodes
`{APP_URL}/{locale}/scan/{qr_token}`, which also opens a confirm page from a phone's native camera. The in-app
scanner (`components/QrScanner.vue`, `lib/qr.js`) recognises checkpoint and QR-login codes. Browsers only allow
the camera on HTTPS or `localhost`.

Logic lives in `app/Actions` (`RegisterForCompetition`, `StartRun`, `RegisterScan`, `RevealLocation`,
`ChangeCompetitionStatus`, `BuildProgress`, `BuildRanking`).

## Organizer admin (done)

Under `/{locale}/administration`, organizers only, password re-confirmation required. Everything works on a phone.

- **Competitions** (`competitions`): searchable list, create/edit (general info, rules, ordered checkpoints, status
  buttons, runners), delete, and a printable **QR sheet** per competition. Checkpoints are placed by tapping a map
  (Leaflet/OpenStreetMap) or with "Use my location". Saving updates checkpoints **in place by id**, so printed QR codes
  and scans survive edits. Once a race has started its type, start mode, time limit, location rules and course are
  frozen (names, clues and dates can still be fixed); live races cannot be deleted; runners who have raced cannot be removed.
  **Copy** (any status) makes a new draft with the same settings and course, fresh checkpoint ids and QR tokens (so old
  printed codes never count in the new race), and no runners, runs or scans.
- **Users** (`users`): list/search, create, edit, delete. With an email the person gets a welcome link to choose a
  password; without one they are a QR-only account. A **login QR** per user (single use, 5 minutes) and bulk-printable
  **login cards** (reusable, 90 days, revocable). Organizers manage competitor accounts only; administrators manage everyone.
- Printed checkpoint QRs encode `{APP_URL}/{default locale}/scan/{token}`, so **set `APP_URL` to the public HTTPS
  address before printing**.

Try it: `php artisan migrate:fresh --seed` creates `admin@example.com`, `organizer@example.com`, two kids with emails
(`ivan@example.com`, `maria@example.com`) and two QR-only kids, all with password `waypoint-demo-2026`, plus an open and a draft
competition (never seeded in production).

## Offline and installable app (done)

Kids lose signal in the woods, so the runner screen is built to keep working without it.

- **Scans are queued on the phone.** If the server cannot be reached (or the phone knows it is offline), a scanned QR is
  saved with the time it was made and uploaded automatically later (when the connection returns, when the app is
  reopened, and every 15 s). A chip shows "N waiting to upload". Scans upload oldest first, so a sequential course is
  replayed in order. Code: `resources/js/lib/offlineQueue.js` (unit tested).
- **The server accepts them safely** (`RegisterScan`): each scan carries an id, so re-sending it records it once; the time
  is clamped if the phone's clock is ahead; a scan before the run started, or older than `RACE_MAX_OFFLINE_MINUTES`
  (default 180), is refused; the time limit is judged at the time of the scan, not the upload; and a scan made before an
  organizer closed the run still counts when it syncs afterwards. Such scans are flagged `offline` and show a clock icon in
  race control. The device-binding rule still applies.
- **The service worker** (`/sw.js`, production build only) precaches the app, the fonts and the QR decoder, and keeps the
  last copy of the runner page and its progress, so a reload with no signal still opens. Cached pages are dropped when the
  signed-in user changes or signs out; unsent scans stay and upload when that person signs in again.
- **The QR decoder is bundled** (`lib/qrDecoder.js`). By default the scanner library downloads it from a public CDN on
  first use, which fails offline and sends every phone to a third party.
- The app is installable: manifest, icons (generated from the compass mark) and a standalone display mode.

**Trust trade-off.** A queued scan carries the phone's own clock, so a determined kid could backdate one by up to the offline
window. The window is short, scans cannot predate the run, the device is bound to the run, and organizers can see which
scans were offline. A scan also cannot predate what the runner needed before they could find it: in a sequential race
the scans of the earlier checkpoints, and in any race the location or hint they paid to see (the server saw those
happen). An earlier claimed time is moved up to that moment. A free-order scan with no reveal is the one case only the
offline window limits. If that is not enough, set `RACE_MAX_OFFLINE_MINUTES` lower.

## Geofence (optional, done)

A competition can require scans to be made near the checkpoint: set "Only accept scans within this many meters" in the
editor (10 to 1000 m, empty = off; frozen once the race starts). It stops the obvious cheat of scanning from a photo of the QR
code sent to a friend.

- The phone sends its position with each scan. The server refuses a scan with no position, or too far away, saying how far
  ("You are about 400 m from the checkpoint"). The check runs after the device and order checks.
- Phone GPS drifts under trees, so the phone's own accuracy estimate is forgiven, **capped at 100 m**
  (`race.max_gps_allowance_meters`): 80 m away with a 40 m error counts as 40 m, but claiming a 5 km error gets no extra.
  Use a radius of at least 30-50 m.
- **Privacy:** only the distance ("scanned 12 m away") is stored, never coordinates. Race control shows it when you open a
  scan. A queued offline scan keeps its position in the phone's storage until it uploads, then it is gone.
- **Works offline:** GPS needs no signal, so the position is taken at scan time and travels with the queued scan.
- Organizers correcting a run in race control are not subject to it.
- **Limit:** the phone reports its own position, so this stops casual cheating, not someone faking their GPS on purpose.

## Organizations (optional multi-tenant mode, done)

By default one site belongs to one organization (`WAYPOINT_ORGANIZATION`, default "Waypoint"), and nothing about
organizations shows in the app. Set `WAYPOINT_MULTITENANT=true` to let several clubs share one site:

- Every race belongs to one organization. A person can belong to many, with a role in each (competitor, organizer,
  administrator). Rights are always checked against the race's own organization.
- Signing up can create a new organization, with the new account as its administrator. Someone who joins a race through
  its link joins that organization as a competitor. `php artisan app:create-organization "Name" admin@example.com` does
  the same from the command line.
- A person in several organizations switches between them in the top bar. Race lists and the profile show races from all
  of them. The admin pages show only the current one.
- Administrators edit the name and the contact (email, phone) of their organization. Competitors see that contact on the
  race page and the join page.
- An organizer cannot change the account (name, email, phone) of someone who also belongs to another organization, only
  their role here, or remove them from this organization. The last administrator cannot be removed or demoted.

Switching modes needs no migration. Existing users and races are already in the default organization.

## Profile (done)

`/{locale}/profile` (the person icon in the top bar): who you are, a "Coming up" list (registered, not started), and every
race you ran with your place, score, checkpoints and time (disqualified runs show DNF). Sign out lives here.

## Race control (done)

`/{locale}/administration/competitions/{id}/race-control`: the organizer's live board for a started or finished race
(updates over Reverb). Every runner with a tappable chip per checkpoint:

- tap an empty chip to **add a scan** (for a dead phone or a torn QR code; course order is ignored, an optional arrival
  time can be given, and it is flagged `manual`), tap a done chip to **remove** it (a run that was finished by
  completing the course is reopened; one closed by the time limit, a DNF, the end of the race or an organizer's
  **Finish run** stays closed. Every run records why it was closed (`finish_reason`: `course`, `time_limit`,
  `organizer`, `race_closed`, `disqualified`), and race control shows it under an "ended" badge;
- **Finish run** (keeps their scans), **DNF** (ranked last, unranked, cannot scan) and **Reinstate**;
- **Reset phone** (see below);
- **Reinstate** sends a runner back out only if the DNF itself closed their run (and the race is live, the course not
  done and the time limit not passed).

A start pressed by mistake can be undone (**Undo the start**, back to open) as long as nobody has started a run; the
start time is cleared, so a mass start later uses the real one. Once one run exists, the race can only be finished.

The ranking is built once per change and shared by every viewer (cached, and replaced as soon as any race event or
course edit happens). Pages refresh at most every 1.5 s however busy the race, and a runner's phone only reloads its
own progress when the change was about its own run.

Every change needs a reason (3 to 500 characters) and is written to `run_corrections` (who, what, which checkpoint, why)
and shown in the corrections log. Actions: `app/Actions/RaceControl`.

### Device binding

A run is bound to the phone that races it (the `device` cookie), so one account cannot scan on two phones at once. The
binding is deliberately forgiving, because a kid who changes browser mid-race must not be locked out:

- Until the run has a **real scan** (one an organizer added by hand does not count), a scan from any other phone simply
  takes the run over, and that phone is handed the cookie. After the first scan the run is locked to that phone.
- If a kid does change phone or browser later (on iOS the installed app and Safari do not share cookies), an organizer
  taps **Reset phone** in race control. The next scan from any phone binds the run to that phone. Scans already made stay,
  and it is written to the corrections log.
- A scan refused for the wrong phone stays in the phone's offline queue (it is not dropped), and the kid is told to ask an
  organizer. After the reset it uploads with the time it was made.

### Time limits

When a race has a time limit, a run is closed at `started_at + limit` by the scheduler (`race:close-expired-runs`, every
minute, run by the `scheduler` container), whether or not the runner scans again. Without the scheduler a run would only
close when a scan arrived after the deadline. A scan made before the deadline and uploaded afterwards is still accepted.

## Layout: phone first, desktop too

The same screens adapt rather than just stretching:

| | Phone (< 768 px) | Tablet | Desktop (>= 1024 px) |
|---|---|---|---|
| Navigation | bottom tab bar | links in the top bar | left sidebar (brand, navigation, organizer group, language, theme, signed-in user) |
| Dashboard | 2 stat cards a row | 4 across | 4 across, live competitions in a grid with past results beside them |
| Competition | stacked | stacked | race and my progress on the left, ranking and checkpoint grid on the right |
| Ranking | list | table | table (a start-time column appears from 1536 px) |
| Runner screen | one column | one column | clock and stats left, next clue and scan button right |
| Editor | stacked | stacked | settings left; checkpoints, a live course map and runners right; checkpoint dialog is form + map side by side |
| Users | cards | table | table |
| Race control | cards | cards | grid of runners with the corrections log beside it |
| Dialogs and the scanner | bottom sheets / full screen | centered | centered |

`AppLayout` takes `width="narrow"` for single-purpose forms. The login page gets a brand panel beside the form on desktop.

## Design system: WAYPOINT (done)

Phone-first, dark by default with a light theme. Everything reads CSS custom properties, so switching themes needs no
rebuild.

- **Tokens** live in `resources/css/app.css` (`--wp-*` for dark; `:root[data-theme='light']` overrides). They are exposed
  to Tailwind as `bg-surface`, `text-heading`, `text-accent-strong`, `border-line`, `bg-field`, `text-on-accent`,
  `text-danger`, etc. Use these names, never raw hex, so both themes stay legible.
- **Theme**: `lib/theme.js` + `components/ThemeToggle.vue`. The saved choice (`localStorage.theme`) or the OS preference is
  applied by a small script in `app.blade.php` before first paint, so there is no flash.
- **Fonts** (self-hosted through the Vite fonts plugin, rendered by `@fonts` in `app.blade.php`): Hanken Grotesk (text),
  Space Grotesk (`font-display`, headings), JetBrains Mono (`font-mono`, clocks and checkpoint codes).
- **Components** (`resources/js/components`): `Icon` (set in `lib/icons.js`), `Badge`, `StatCard`, `SectionHeader`,
  `CompetitionCard`, `Leaderboard` (medals, YOU tag), `CheckpointMatrix`, `BrandMark`, plus the form fields.
  Status colours and labels come from `lib/status.js`.
- **Layout** (`layouts/AppLayout.vue`): top bar with language and theme switches, and a bottom tab bar on phones that
  becomes header links from `md` up. Organizers get extra Manage and Users tabs.

## Realtime (done)

Reverb pushes updates on the private channel `competition.{id}` (authorized by `CompetitionChannel`: anyone who
may see the competition). Events carry ids only, and pages re-fetch through the normal endpoints, so
authorization and clue-hiding stay in one place:

| Event (`broadcastAs`) | Fired when |
|---|---|
| `run.started` | a runner starts or joins |
| `scan.recorded` | a checkpoint is registered |
| `run.finished` | the last checkpoint is scanned, or the time limit closes a run |
| `status.changed` | an organizer moves the competition to another status |

Broadcasts are queued (a Reverb outage can never fail a scan) and sent after the DB commit. Pages
(`lib/realtime.js`) also refresh on reconnect and when the tab becomes visible, and poll every 15 s while the socket
is down or Reverb is not configured, so a missed push never leaves stale data.

Running it needs three processes besides the web server (PHP needs `pcntl` for Reverb):

    php artisan reverb:start
    php artisan queue:work
    npm run dev

## Deploy

You can host it yourself on any machine with Docker: `deploy/docker-compose.yml` runs everything (see the services below).
Build the images, write `deploy/.env` from `.env.example` with production values, then `docker compose up -d`.

| Service | What it is |
|---|---|
| `nginx` | Public entry (`APP_PORT`, default 8085). Serves `/build/` (hashed assets, the QR decoder `.wasm`) itself, proxies `/ws/` to Reverb and everything else to `app`. TLS is terminated in front of it (`X-Forwarded-Proto` is honoured). |
| `app` | FrankenPHP (`frankenphp php-server`, classic mode), runs as `www-data`; caches config/routes/events/views on start. |
| `queue` | `queue:work`. Required: broadcasts are queued, so without it the live ranking never updates (pages fall back to polling). |
| `scheduler` | `schedule:work`. Runs `race:close-expired-runs` every minute so a run that passes its time limit is closed even if the runner never scans again. Without it such runs stay "on the course" until a scan arrives or the organizer ends the race. |
| `reverb` | WebSocket server. Browsers connect to `wss://HOST/ws`. |
| `mysql` | MySQL 8.4, data in the `mysql` volume. |

CI (`.github/workflows/build-and-deploy.yaml`) runs the JS and PHP tests first; the image is only built and deployed when
they pass. It writes the production `.env` from repository **secrets** `APP_KEY`, `DB_PASSWORD`, `REVERB_APP_KEY`,
`REVERB_APP_SECRET` (generate each with `openssl rand -hex 24`; the build refuses the example Reverb values) and
**variables** `APP_URL` (the WebSocket host and scheme are derived from it), `APP_PORT` and, optionally, `TRUSTED_PROXIES`.

`TRUSTED_PROXIES` lists the reverse proxies in front of the app (comma separated IPs/CIDRs). The default is the private
ranges, which covers the nginx container and a proxy on your LAN. Do not set it to `*`: that trusts only the proxy that
connects directly (nginx), so behind a second proxy every visitor gets that proxy's IP and they all share each per-IP rate
limit (login, guest join).

Production settings: `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY` and `DB_PASSWORD`, `APP_URL` (the public https URL), your own `REVERB_APP_KEY`/`REVERB_APP_SECRET`, and the `VITE_REVERB_*` values for the browser (host = your domain, port 443, scheme https, path `/ws`). The `VITE_*` values are baked into the image at build time, so rebuild after changing them. After each update run `php artisan migrate --force` in the `app` container.

First deploy, create the first administrator (there are no demo accounts in production):

```bash
docker compose --file deploy/docker-compose.yml exec app php artisan app:create-admin you@example.com "Your Name"
```

Things to know:
- The camera scanner, geolocation and the service worker all need **HTTPS**, so put it behind your TLS proxy.
- Mail is `log` for now, so welcome and password-reset emails are only written to the logs until a mail provider is configured (`MAIL_*`).
- `package-lock.json` must resolve from `registry.npmjs.org` (pinned in `.npmrc`), not a private registry, or the image build gets a 401.

**Map tiles.** The checkpoint editor loads map tiles straight from OpenStreetMap's servers. That is fine for a handful of
organizers, but OSM's [tile usage policy](https://operations.osmfoundation.org/policies/tiles/) forbids heavy use and
requires the visible attribution. For a busy instance use another tile provider (or your own tile server) through
`VITE_MAP_TILE_URL` and `VITE_MAP_TILE_ATTRIBUTION`, then rebuild. Runners' phones never load map tiles.

## Tests

    ./vendor/bin/sail artisan test    # PHP, against MySQL
    ./vendor/bin/sail npm test        # JS unit tests (QR parsing, time helpers)

Without Sail, the PHP suite also runs on in-memory SQLite:
`DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test`.

## Privacy and responsibility for self-hosters

The app stores personal data, and many users will be children: names, email addresses (optional), race results and,
only as a distance, how far from a checkpoint a scan was made (never coordinates). Whoever runs an instance is the data
controller and is responsible for complying with the privacy laws that apply to them (for example GDPR): get parental
consent where required, publish a privacy notice, keep the server and backups secure, serve it over HTTPS, and delete
data on request. Use real passwords in production (`app:create-admin`, never the demo seed) and set `APP_DEBUG=false`.

## Contributing

Bug reports and pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md). To report a security problem, follow
[SECURITY.md](SECURITY.md).

## License

Released under the [MIT License](LICENSE). The software is provided "as is", without warranty of any kind.

## Next steps (in SPEC.md order)

All items in SPEC.md are implemented. Candidates: sealed next-clue prefetch for offline sequential races, a live mini-leaderboard on the desktop runner screen, bulk-adding runners (CSV or pasted names).
