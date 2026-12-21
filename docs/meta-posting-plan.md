# Posting to Facebook and Instagram from the site

Research notes, December 18, 2026. Meta changes these APIs often, so check the linked pages again before building.

## Goal

A **Social media coordinator** site role. Anyone with the role gets a page in the admin tools where they:

1. pick a photo (one already on the server, or upload one),
2. write the text,
3. tick Facebook, Instagram or both,
4. post it.

Who may post is controlled on the site (Site roles page), not in Meta. The site posts with one stored Meta key that belongs to the club, so the person posting never needs Meta access.

## How Meta allows this

Current Graph API version: **v27.0** (released November 4, 2026). [Changelog](https://developers.facebook.com/docs/graph-api/changelog/)

### Facebook Page photo post

- `POST https://graph.facebook.com/v27.0/{page-id}/photos`
  - `url`: a public photo address. Alternatively, upload the file itself as multipart form data.
  - `caption`: the post text. The older `message` field is deprecated for photos.
- Files: JPEG, PNG, GIF, BMP or TIFF, up to 10 MB.
- Permissions: `pages_manage_posts`, `pages_read_engagement`, `pages_show_list`.
- Key: a **Page access token** from someone (or a system user) who can do the `CREATE_CONTENT` task on the Page.
- Scheduling: Facebook can hold a post and publish it itself, 10 minutes to 30 days ahead (`published=false` plus `scheduled_publish_time`). For a photo, upload it unpublished first, then make a scheduled feed post that attaches it.

Sources: [Page photos reference](https://developers.facebook.com/docs/graph-api/reference/page/photos/), [Pages API: posts](https://developers.facebook.com/docs/pages-api/posts/)

### Instagram photo post

Instagram publishes in two steps:

1. `POST /{ig-user-id}/media` with `image_url` and `caption`. Meta returns a container id.
2. Check `GET /{container-id}?fields=status_code` until it says `FINISHED`. Meta suggests checking once a minute for up to 5 minutes; a single photo is usually ready within seconds.
3. `POST /{ig-user-id}/media_publish` with `creation_id={container-id}`.

Requirements:

- The account must be an Instagram **professional** account (Business or Creator).
- For the "Instagram API with Facebook Login" route, which uses the same Page key as Facebook, the account must also be linked to the club's Facebook Page.
- Permissions: `instagram_basic`, `instagram_content_publish`, `pages_read_engagement`.
- **The photo must be at a public web address.** Instagram downloads it from the URL. It can't be uploaded directly.
- Photo rules:
  - JPEG only, up to 8 MB.
  - Shape between 4:5 (portrait) and 1.91:1 (wide).
  - Width between 320 and 1440 pixels. Meta scales it if needed.
  - sRGB colour. Meta converts other colour spaces.
- Caption limits: 2,200 characters, 30 hashtags and 20 @-mentions. Alt text up to 1,000 characters.
- Publishing limit: Meta's own pages say 100 posts in a rolling 24 hours in one place and 50 in another. Either is far more than the club needs. `GET /{ig-user-id}/content_publishing_limit` reports the actual limit.
- **No scheduling.** The Instagram API has no "publish later" option. To schedule, the site would keep the post and publish it at the right time with a timed job (cron).

Sources: [Content publishing](https://developers.facebook.com/docs/instagram-platform/content-publishing/), [IG user media reference](https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-user/media)

### App review

- A Meta app in **Development mode** can use these permissions for people who have a role on the app. [App modes](https://developers.facebook.com/docs/development/build-and-test/app-modes/)
- Posting to Pages and accounts the club itself owns needs only **Standard Access**. Several developer guides report that this needs no App Review.
- App Review and business verification are needed only to post to other people's Pages, which we never do.
- Meta's docs don't say outright that Page and Instagram posting works in Development mode. This gets confirmed during setup, with one test post that is deleted afterwards.

## Which key to use

This decides how well the plan survives coordinators coming and going.

| | Page key from a Page admin | System user key (recommended if Meta allows it) |
|---|---|---|
| What it is | A Page key made from one real person's login | A key for a "system user", a non-person account in the club's Meta business portfolio |
| Expires | Never, if made from a long-lived login | Can be set to never expire. Meta recommends 60-day keys, but those need renewing |
| Breaks when | That person changes their Facebook password, loses their Page role, or removes the app | Nothing to do with a person. Only a business admin revoking it |
| Setup | Simpler | The club's Meta business portfolio must own the app. Meta's docs say generating system-user keys may need extra access or verification for some permissions |
| Limits | None | A business gets 1 system user and 1 admin system user on Standard Access |

Sources: [System users](https://developers.facebook.com/docs/business-management-apis/system-users/), [System user types](https://developers.facebook.com/docs/marketing-api/businessmanager/systemuser/types), [Generating system user tokens](https://developers.facebook.com/docs/marketing-api/businessmanager/systemuser/install-apps-and-generate-tokens)

**Recommendation:** try the system user first, because no person's account change can break it. If Meta won't issue that key without review, use a Page key from a long-standing board member who is a Page admin, and note in the site's setup check whose login it depends on.

## What we'd build

1. **Role:** `social_media` ("Social media coordinator") in `SiteRoles::ROLES`, plus a `can_post_social()` helper that returns true for overlords and web masters as well.
2. **Config** (in `config.local.php`, never committed):
   ```php
   'meta' => ['page_id' => '…', 'ig_user_id' => '…', 'page_token' => '…', 'app_secret' => '…'],
   ```
   Every call also sends `appsecret_proof`, so a stolen key alone is less useful. The key is never shown in the site.
3. **Photo library:** `public/assets/img/social/`. It's public because Instagram must be able to download the photos. Uploads are checked as real images, then converted with PHP GD to an sRGB JPEG, at most 1440 px wide and under 8 MB. Instagram's shape rule is applied by cropping to the nearest allowed shape, with a preview showing exactly what each platform will get.
4. **Page `/admin/social`** (coordinator role):
   - photo picker (library or upload)
   - text box with a live count against the 2,200-character Instagram limit, plus a hashtag count
   - Facebook and Instagram checkboxes
   - preview
   - **Post now** button
5. **Posting:** Facebook `/{page-id}/photos`, then Instagram's create, check status and publish steps. Each platform is reported separately ("Posted to Facebook ✓, Instagram failed: …").
6. **History:** an `nsxca_social_posts` table recording who posted, when, the text, the photo, and each platform's post id or link and any error. It's shown under the form.
7. **Setup check row:** "Meta posting key works", which calls `GET /{page-id}?fields=name` and the Instagram account.
8. **Later, if wanted:** scheduled posts with a cPanel cron job, which covers Instagram too.

## One-time club setup (someone who is an admin of the Facebook Page)

1. **Instagram:** in the app, Settings → Account type and tools → switch to a professional account (Business), then link it to the club's Facebook Page.
2. **Business portfolio:** confirm the club's Page (and Instagram account) belong to a Meta business portfolio the club controls, and that this person is an admin of it.
3. **Meta developer app:** at developers.facebook.com, create an app of type Business, owned by the club's business portfolio. It stays in Development mode.
4. **Key:** create the system user (Business settings → Users → System users), give it the Page and the Instagram account with content-creation access, and generate a never-expiring key with the permissions listed above. If Meta refuses, use the Page-admin key route.
5. **Hand-off:** put the key, Page id, Instagram user id and app secret in the server's `config.local.php` yourselves. **Never paste them into chat or email.**
6. **Test:** make one test post from the site, check it on both platforms, then delete it.

## Open questions

- Who is an admin of the club's Facebook Page and Meta business portfolio?
- Is the club's Instagram already a professional account linked to the Page?
- Is scheduling needed in the first version, or is "post now" enough?
