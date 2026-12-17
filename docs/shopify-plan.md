# NSXCA Shop on the site: research notes (Dec 17, 2026)

Shopify stays the store of record (products, stock, orders, payments), the way
Wild Apricot is for members. The site shows the products in its own design,
adds members-only items, and gives web admins an editor. Checkout happens on
Shopify's own checkout pages.

## The store

- `nsxca.myshopify.com`. Its public info says "NSXCA Shop", Saukville WI, USD.
  Its permanent internal address is `e52d0b-3e.myshopify.com`, which is the one
  the API calls should use.
- The product list wasn't readable from outside: the public feed refused the
  requests as too frequent. We'll read it through the API once we have keys.

## How the site connects (current Shopify docs)

| Job | Shopify API | Key |
|---|---|---|
| Show products, cart, send buyer to checkout | Storefront API (GraphQL), via the free **Headless** sales channel | Headless storefront **private** token, used on our server only |
| Create / edit / delete products, photos, visibility | Admin API (GraphQL) | **Dev Dashboard custom app**: client ID + secret, traded for a token that lasts 24 hours |

- **API version:** 2026-10 is the current stable version. A new version comes
  out every quarter, and each one is supported for at least 12 months.
- **Custom apps:** these can no longer be created in the Shopify admin (that
  ended Jan 1, 2026). They're made in the **Dev Dashboard** (dev.shopify.com)
  instead. The site asks Shopify for a token with its client ID and secret
  (`POST https://{shop}.myshopify.com/admin/oauth/access_token`,
  `grant_type=client_credentials`). The token expires after 24 hours, so the
  site caches it and asks again. Apps made on or after Dec 1, 2026 must use
  expiring tokens anyway.
- **Headless channel:** gives a public and a private Storefront token. The
  private one is a secret and stays on our server. A product only shows
  through the Storefront API if it's **published to the Headless channel**.
- **Product editing:** `productSet` creates or updates a product, its variants
  (size and colour) and its images in one call. Photos go up through
  `stagedUploadsCreate` first. `productDelete` deletes, and
  `publishablePublish` / `publishableUnpublish` control which channel shows a
  product. Since 2026-07, single variants can be published on their own.
- **Cart:** created on our server. When the buyer is ready to pay, the site
  reads `checkoutUrl` and sends them to Shopify's checkout. Requests made from
  the server should pass the buyer's IP address
  (`Shopify-Storefront-Buyer-IP`).

## Members-only items

Shopify has no built-in "members only" product, so the site enforces it:

1. Tag the product `members-only`.
2. Publish it to the **Headless** channel only, not the Online Store, so it
   can't be bought by browsing the Shopify storefront.
3. The site shows it only to logged-in active members, and checks membership
   again on the server before adding it to a cart. The Storefront token
   never reaches the browser.

**Remaining gap:** a member could share the checkout link they get. Those
links expire, and for club merchandise this is usually acceptable.

**Stronger option:** B2B catalogs, which are now on every plan, with up to 3
catalogs below Plus. They're built for wholesale customers and would need
every member set up as a B2B customer, which is too heavy for this.

**Member pricing** (members pay less) is easy instead: the site adds a member
discount code to the cart on the server.

## MCP

- **Shopify Dev MCP:** Shopify's documentation and API schemas, for Claude
  while it builds. It runs locally, needs no login and holds no store data.
  It's optional. To add it:
  `claude mcp add shopify-dev-mcp -- npx -y @shopify/dev-mcp@latest`
- **Storefront MCP:** its catalog and cart tools moved to Shopify's newer
  commerce protocol (UCP). It's meant for AI shopping agents, not for our
  site, so it isn't needed.

## Setup steps (club side, before building)

1. **Developer access.** Sign in at dev.shopify.com/dashboard with your
   Shopify login. If it says "No developer access yet", the store owner needs
   to give you the **App developer** role. Staff access alone may not be
   enough.
2. **Headless channel.** In the Shopify admin, add the free **Headless**
   sales channel from the Shopify App Store and click **Create storefront**.
   Keep the **private** token for step 4.
3. **Custom app.** In the Dev Dashboard: Apps, then **Create app**, then
   **Start from Dev Dashboard**, and name it "NSXCA website".
   - Create a version with these scopes: `read_products`, `write_products`,
     `read_publications`, `write_publications`, `read_inventory`,
     `write_inventory`. Leave the redirect URLs empty, then click
     **Release**.
   - Click **Install app** and install it on the NSXCA store.
   - Copy the **Client ID** and **Client secret** from Settings.
4. **Server config.** On the server, add the keys to `config/config.local.php`
   yourself. They're secrets, so don't paste them into chat. Claude will
   provide the exact block to fill in.

## Decisions for the club

- Does the Shopify storefront (nsxca.myshopify.com) stay open for buying, or
  does the site become the only shop?
- Members-only items, member pricing, or both?
- Who edits products: web admins only (like NSX Driver issues), or others too?
- Which Shopify plan is the club on? It affects the B2B option only.

## Sources

- https://shopify.dev/docs/apps/build/dev-dashboard/create-apps-using-dev-dashboard
- https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens
- https://shopify.dev/changelog/posts/expiring-offline-access-tokens-required-for-new-custom-apps-as-of-december-1-2026
- https://shopify.dev/docs/apps/build/dev-dashboard/user-permissions
- https://help.shopify.com/en/manual/apps/install-setup-apps
- https://shopify.dev/docs/storefronts/headless/building-with-the-storefront-api/manage-headless-channels
- https://shopify.dev/docs/storefronts/headless/building-with-the-storefront-api/cart/manage
- https://shopify.dev/docs/api/usage/authentication
- https://shopify.dev/docs/api/usage/versioning
- https://shopify.dev/docs/api/admin-graphql/latest/mutations/productSet
- https://shopify.dev/docs/api/admin-graphql/latest/mutations/stagedUploadsCreate
- https://shopify.dev/docs/apps/build/sales-channels/product-publishing
- https://shopify.dev/docs/apps/build/devmcp
- https://shopify.dev/docs/apps/build/storefront-mcp/servers/storefront
- https://help.shopify.com/en/manual/b2b/getting-started/plan-features
- https://www.shopify.com/pricing
