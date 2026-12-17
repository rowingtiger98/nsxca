# NSXCA website (mockup)

A modern replacement front end for nsxca.org. Wild Apricot stays the system of
record for **members, membership levels, events, registrations and payments**;
this site owns design and content.

## Run it

```bash
php -d upload_max_filesize=16M -d post_max_size=40M -S 127.0.0.1:8080 -t public public/index.php
```
(The `-d` flags raise PHP's default 2 MB upload limit so phone photos fit.)

Open http://127.0.0.1:8080. Demo member login: any email + password `nsx`.

Requires PHP 8.1+ (curl extension for live Wild Apricot mode). No Composer, no build step.

## Layout

```
public/            web root (index.php front controller, assets/)
src/
  Router.php       tiny path router
  helpers.php      e(), url(), asset(), render(), csrf, flash, icons
  Services/
    EventService.php / MemberService.php    interfaces the templates use
    Mock/                                   JSON-backed implementations (default)
    WildApricot/                            WA API v2.2 client + implementations
    ContentRepository.php                   non-WA content (data/content/*.json)
templates/         layout.php, partials/, pages/
data/mock/         sample events, membership levels, member
data/content/      regions, board, benefits, FAQ, news, NSXPO history, classifieds
config/config.php  settings; put secrets in config/config.local.php (git-ignored)
```

## Deploying

See **DEPLOY.md** (Bluehost, https://nsxmeetup.com/nsxca).

## Going live with Wild Apricot

1. In WA admin → Authorized applications:
   - a *server application* API key (events, levels, full member profiles);
   - the *WordPress / authorization-code* app already used by `Beta/` (client id
     and secret) for member login. Add the new site's domain to its **trusted
     redirect domains**; the callback is `<base_url>/auth/callback`.
2. Create `config/config.local.php`:
   ```php
   <?php return [
       'base_url'    => 'https://new.nsxca.org',
       'data_source' => 'wildapricot',
       'wildapricot' => ['api_key' => '...', 'client_id' => '...', 'client_secret' => '...'],
   ];
   ```
3. Tag WA events with `slug:`, `type:`, `region:`, `image:` so the site can
   style them (see `WaEventService`).

## Member login (ported from `Beta/fred*.php`)

- `/login` → `/login/start` sends the member to the WA-hosted login page
  (`/sys/login/OAuthLogin`) with a one-time `state`. Members type their
  password on Wild Apricot, never on this site.
- `/auth/callback` checks `state` (single use, 10 min), swaps the code for a
  member token, calls `contacts/me` to prove who they are, then starts a fresh
  session.
- `POST /logout` also ends the WA session (logout nonce), so checkout pages on
  nsxca.org don't stay logged in.
- Idle members are signed out after `session_idle` seconds (default 30 min).
- Members-only features check `is_active_member()` (status Active /
  PendingRenewal / PendingUpgrade), not just "has a WA login".
- In mock mode the demo password form is used instead.

## NSX Driver photo submissions (replaces `Beta/UPLOADFunctions.php`)

Account page → *Send photos to NSX Driver*. Drag-and-drop with per-file status;
works as a plain form without JS.

- Stored outside the web root: `storage/uploads/<WA contact id>/<id>.<ext>`
  with a `photos.json` manifest (member name/email, original filename, caption,
  size, date) for the editors.
- File content is checked (real JPG/PNG/GIF/WebP), size-limited
  (`uploads.max_bytes` and php.ini), capped per member, random file names.
- Members see and can remove their own submissions; nobody else can view them.
- Production PHP must allow the upload size: set `upload_max_filesize` /
  `post_max_size` (e.g. `public/.user.ini` on PHP-FPM hosting).
- TODO: an editor screen to browse/download all submissions (for now, the
  files on disk).

### Open questions / TODO
- **Payments**: the WA API doesn't take card payments. Join, renewal and paid
  event registration hand off to WA-hosted checkout pages (`registration.url`).
  Confirm the cleanest handoff (or WA "widgets") before building the real join flow.
- WA custom field names (region, cars, member since) need mapping in `WaMemberService`.
- `WildApricot/*` is written but **not yet tested against the live account**.
  The login flow mirrors the working Beta; event/level reads still need a test.
- `Beta/` holds the original working code. Its credentials, session files and
  member photos are git-ignored; rotate the client secret if it was ever shared.
- Placeholders: board names, bylaws PDF, recap video embed, charity partner,
  social links, NSXPO 2027 dates/host, regional event dates.
- Contact form doesn't send mail yet.
- Content editing: JSON files for now; a small admin screen or headless CMS later.
