# FastComments Joomla — test environment

A throwaway Joomla 5 + MariaDB stack (Docker) for manually verifying the package.

## 1. Build the package

From the repo root (`fastcomments-joomla/`):

```
node packaging/build.mjs
```

This writes `dist/pkg_fastcomments.zip` (stable name, used by the compose file) plus
versioned copies of the package and every individual extension.

## 2. Start Joomla

```
docker compose -f test/docker-compose.yml up -d
```

- Site: <http://localhost:8087>
- Admin: <http://localhost:8087/administrator> (user `admin`, password `AdminPass123456`)

The official `joomla` image runs an **unattended** install (no web wizard) because
`JOOMLA_DB_*`, `JOOMLA_SITE_NAME` and `JOOMLA_ADMIN_*` are set, and installs
`pkg_fastcomments.zip` on first boot via `JOOMLA_EXTENSIONS_PATHS`. First boot takes
a minute or two while Joomla extracts. Watch progress with:

```
docker compose -f test/docker-compose.yml logs -f joomla
```

### If the extension did not auto-install

`JOOMLA_EXTENSIONS_PATHS` only runs on the **first** boot (empty `joomla-data`
volume). To reinstall manually via the Joomla console, first copy the package to a
**writable** path inside the container - the `/opt/extensions` mount is read-only,
and the installer extracts the zip next to the source file:

```
docker compose -f test/docker-compose.yml exec joomla sh -c \
  'cp /opt/extensions/pkg_fastcomments.zip /var/www/html/tmp/ \
   && php /var/www/html/cli/joomla.php extension:install --path=/var/www/html/tmp/pkg_fastcomments.zip'
```

(Or admin UI → **System → Install → Extensions → Upload Package File**.)

### Seed test content automatically

Instead of clicking through the admin UI, run the provided seed script. It enables
and configures the plugin (Tenant ID `demo`, counts on), creates a category with
three articles, and publishes a Recent Comments module:

```
docker compose -f test/docker-compose.yml cp test/seed.php joomla:/var/www/html/seed.php
docker compose -f test/docker-compose.yml exec joomla php /var/www/html/seed.php
```

## 3. Configure

1. **System → Manage → Plugins**, search "FastComments", open it, **enable** it.
2. Set **Tenant ID** (`demo` works for a quick look, or a real tenant + **API Secret**
   for Secure SSO), choose a **Commenting Style**, and toggle **Show Comment Counts
   in Listings** on.
3. **Content → Categories** → create a category (e.g. "Blog").
4. **Content → Articles** → create 2-3 articles in that category.
5. **Menus → Main Menu → New** → a *Category Blog* menu item pointing at the category
   (so you have a list view to test counts + the double-render fix).

## 4. Verify

- **Single article view**: open one article — the comment widget renders once below
  the content.
- **List view (double-render fix)**: open the Category Blog — the full widget must
  **not** appear under every teaser; only a `fast-comments-count` badge under each
  title (with counts enabled). Confirm `embed-widget-comment-count-bulk.min.js` loads
  exactly once (Network tab).
- **Commenting styles**: switch the plugin's style to Live Chat / Collab Chat / Image
  Chat and confirm the correct CDN script loads (`embed-live-chat` / `embed-collab-chat`
  / `embed-image-chat`) and mounts (collab/image attach to the article body).
- **Secure SSO**: log in as a Joomla user; with a real tenant + API secret the signed
  identity should appear in the widget. Verify against the tenant in the FastComments
  dashboard.
- **Modules**: **Content → Site Modules → New** → pick "FastComments: Recent Comments"
  (and Recent Discussions / Top Pages), set Tenant ID + position, publish, assign to
  all pages. Confirm each renders in the sidebar and loads its widget script.

## 5. Reset

```
docker compose -f test/docker-compose.yml down -v
```

Removes the containers and the `joomla-data` / `db-data` volumes so the next `up`
re-runs the unattended install and re-installs the package fresh.
