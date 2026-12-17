# Deploying to Bluehost (https://nsxmeetup.com/nsxca)

Goal of this first deploy: log in with a real NSXCA (Wild Apricot) account and
see your profile built from what Wild Apricot returns. Events, levels and page
content stay on sample data for now.

> The old Beta lives at `/NSXCA` (uppercase). This is `/nsxca` (lowercase).
> On Bluehost's Linux servers those are two different folders.

## 0. One-time prep

- **Wild Apricot:** the authorized app the Beta uses already trusts
  `nsxmeetup.com`, so the new callback `https://nsxmeetup.com/nsxca/auth/callback`
  is covered. If login errors with a redirect problem, check that app's
  *trusted redirect domains*.
- **Client secret:** recommended: create a new secret for that app (the old one
  is in plain text in the Beta files) and update the Beta's `fredconfig.php` /
  `includes/constants.php` at the same time so it keeps working.
- **Bluehost → PHP:** MultiPHP Manager → set nsxmeetup.com to **PHP 8.1+**.
- **Bluehost → SSL:** make sure nsxmeetup.com has its free SSL certificate on.

## 1. Put the code on the server

### Option A: SSH + git (recommended)

Keeps code, config and uploads **outside** the web folder; only `public/` is exposed.
`~/nsxca-app` is just the folder name used here for the clone, in your home
directory next to `public_html` (not inside it). The symlink makes
`https://nsxmeetup.com/nsxca` serve that clone's `public/` folder.

```bash
ssh <you>@nsxmeetup.com
git clone <your-repo-url> ~/nsxca-app
ln -s ~/nsxca-app/public ~/public_html/nsxmeetup/nsxca
```
Later updates: `cd ~/nsxca-app && git pull`.

### Option B: no SSH (File Manager / FTP)

Upload the whole project into `~/public_html/nsxmeetup/nsxca/`. The root
`.htaccess` routes every request into `public/` and blocks `config/`, `src/`,
`storage/` etc. (tested with Apache). Don't upload `Beta/`.

## 2. Config on the server (never in git)

Paths below use `~/nsxca-app`, the folder from Option A (any name works).
For Option B, use `~/public_html/nsxmeetup/nsxca` instead.

```bash
cp ~/nsxca-app/config/config.local.php.example ~/nsxca-app/config/config.local.php
chmod 600 ~/nsxca-app/config/config.local.php
```
Edit it: fill in `client_id` and `client_secret`. Leave `base_url` as
`https://nsxmeetup.com/nsxca`, `members => 'wildapricot'`, `setup_check => true`,
`debug_profile => true`.

Make sure `storage/` subfolders are writable by PHP (usually already true on
Bluehost): `chmod 750 ~/nsxca-app/storage/*`.

## 3. Check, then log in

1. Open **https://nsxmeetup.com/nsxca/setup-check**: everything should be ✅.
2. Open **https://nsxmeetup.com/nsxca/login** → *Log in with your NSXCA account*
   → sign in on nsxca.org → you land on **My account**.
3. With `debug_profile` on, the account page shows a **Raw Wild Apricot profile**
   panel (only to you). Send Claude the field names / system codes (not the
   values) and we'll map them into the profile (region, cars, etc).

## 4. After it works

In `config.local.php`: set `setup_check => false` and `debug_profile => false`.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| 404s on every page but the home page | `mod_rewrite` path: uncomment `RewriteBase /nsxca/` in `public/.htaccess` (and the root `.htaccess` for option B) |
| 500 error, blank page | Check `storage/logs/php-error.log`, then Bluehost's error log. Often PHP < 8.1 |
| WA says redirect URI not allowed | Add `nsxmeetup.com` to the app's trusted redirect domains |
| "Login didn't complete" after signing in | `storage/logs/php-error.log` has the WA error (bad client secret, etc) |
| Logged out immediately | Site not on https while `base_url` is https (cookie is secure-only) |
