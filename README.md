# WHIP (WordPress Heatmap Insights Plugin)

Click heatmaps, scroll maps and most-clicked elements for your pages, with no cookies and no personal data.

By [Content Powered](https://www.contentpowered.com/wordpress-plugins/).

## What it does

- **Tracker** (`assets/tracker.js`, ~3 KB, no dependencies) on published, public posts and pages: click spots (x from the page's centre, y from its top), the clicked element's CSS path and short visible text, rage clicks, and the deepest scroll point. Sent with `sendBeacon` when the page is hidden or left. Skips logged-in users (setting), GPC/Do Not Track (setting) and anything outside the sample rate. Marked `nowprocket` / `data-no-delay` so delay-JS features don't hold it back.
- **Storage**: daily totals only, per page and device, in `{prefix}whip_views|clicks|scroll|elements`. No cookies, IP addresses, visitor IDs or form input. Older days are deleted by a daily cron (`whip_daily_cleanup`, retention setting).
- **Viewer** (Content Powered > WHIP Heatmaps > View heatmap): the page in an iframe at the device's width (1366/820/390), with `?whip_view=1` loading `assets/overlay.js`, which draws the click heatmap or scroll map over the page and outlines elements from the "Most clicked" list. Administrators only; links are paused inside it and the tracker never runs there.

## How it's built

- `POST /wp-json/whip/v1/collect` is public by design (cached pages, no nonce). It only accepts same-site requests (Origin, else Referer; `Sec-Fetch-Site` not cross-site), tracked posts, a 16 KB body, at most 50 clicks and 10 elements, clamped coordinates, CSS paths reduced to a safe character set and labels to plain text. Bots are ignored. Daily caps per page (100,000 beacons) and per site (1,000,000) are filterable: `whip_page_daily_cap`, `whip_site_daily_cap`. It never reads the visitor's IP address, so it can't rate-limit per visitor; the caps bound what a flood can do instead.
- `GET /wp-json/whip/v1/report/<post>?device&days` feeds the overlay: `manage_options` only.
- Everything that stores data adds to counters with `INSERT ... ON DUPLICATE KEY UPDATE`, so tables hold totals, never visits.

## Automatic updates

Updates come from https://github.com/jmsprsns/wordpress-heatmap-insights-plugin through the bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) (PUC). Every 12 hours each site checks the repo's latest GitHub release. When there's a newer version, it appears in Dashboard > Updates like any other plugin, with one-click updates and auto-updates.

The repo URL is the `Update URI` header in `wordpress-heatmap-insights-plugin.php`. That header also stops WordPress.org from offering a same-slug plugin as an "update" that would overwrite this one.

### Releasing an update

1. Bump `Version:` in the `wordpress-heatmap-insights-plugin.php` header. It's the only place the version lives.
2. Commit and push to `main`.
3. Tag that version and push the tag (or publish a GitHub release for it):

   ```bash
   git tag -a v1.0.1 -m "1.0.1" && git push origin v1.0.1
   ```

Sites pick it up on their next check. To check right away, use "Check for updates" on the plugin's row in the Plugins screen, or the button on its settings page. The release notes become the changelog in the "View details" popup. The description, requirements and "Tested up to" come from `readme.txt`.

If the tag and the `Version:` header disagree, sites will keep being offered the same update, so bump the header before you tag.

If a repo has no releases, PUC falls back to the highest version tag, then to the `Version:` header on `main`.

### Development copies

Installing an update replaces the whole plugin folder, so update checks are off in any copy with a `.git` folder. That stops an update from wiping your working tree. To test updates in a checkout anyway, or to turn them off somewhere without git, add this to `wp-config.php`:

```php
define( 'WHIP_DEV_MODE', false ); // false = check for updates, true = never check
```

### Private repos

Public repos need nothing extra. For a private repo, create a fine-grained GitHub token limited to that one repo with **Contents: Read-only** access, and add it to each site's `wp-config.php`:

```php
define( 'WHIP_GITHUB_TOKEN', 'github_pat_...' );
```

Never put a token in the plugin's own code: every site that installs the plugin would get a copy. For plugins sold or shipped to customers, use a public repo, or serve updates from your own server the way HighGround does.

Unauthenticated GitHub API requests are limited to 60 an hour per server IP. Each check makes a few requests every 12 hours, so this only matters when many sites share one IP. A token raises the limit.

## Structure

```
wordpress-heatmap-insights-plugin.php   Plugin header, constants, boot, activation/deactivation
uninstall.php                           Drops the tables, options and cron (every site of a network)
readme.txt                              WordPress readme; feeds the "View details" popup
includes/
  class-whip-plugin.php                 Main singleton, settings, which pages are tracked
  class-whip-install.php                Tables (dbDelta), schema version, daily clean-up
  class-whip-store.php                  Adding to and reading the totals
  class-whip-collect.php                Public collect endpoint and its checks
  class-whip-reports.php                Admin-only report endpoint for the overlay
  class-whip-tracker.php                Tracker, viewer overlay, admin bar and row "Heatmap" links
  class-whip-admin.php                  Content Powered > WHIP Heatmaps (Pages, viewer, Settings)
  class-whip-menu.php                   Shared top-level "Content Powered" menu
  class-whip-feedback.php               Shared Submit Feedback and Report a Bug pages
  class-whip-updater.php                GitHub update checks (PUC wiring)
  class-whip-icons.php                  Inline Lucide icon helper
assets/
  tracker.js                            Front-end tracker
  overlay.js, overlay.css               Heatmap and scroll map drawn over the page in the viewer
  admin.css, admin.js                   The admin page
  icon.svg                              Icon on the update screens
  content-powered.svg                   Sumo logo for the Content Powered menu
icons/                                  The Lucide icons the plugin uses (plus LICENSE)
plugin-update-checker/                  Plugin Update Checker 5.7 library
```

## The Content Powered menu

Every plugin made from this skeleton puts its settings page under one shared top-level **Content Powered** menu, so several installed plugins line up as Content Powered > Link Fixer, Content Powered > Fast Social Share Buttons, and so on.

Each plugin carries the same `class-whip-menu.php`. Whichever plugin loads first registers the menu (slug `content-powered`, sumo logo from `assets/content-powered.svg`); the others find it already there and only add their own page. The top-level link opens the first plugin's page. Keep the slug as it is, or plugins made from older copies would end up in a second menu.

The logo needs a single fill colour, because WordPress repaints menu icons to match each user's admin colour scheme.

## Feedback and bug reports

Every plugin also carries `class-whip-feedback.php`, which adds **Submit Feedback** and **Report a Bug** to the bottom of the Content Powered menu. The links appear once however many Content Powered plugins are active: each plugin adds itself to a shared list, and only the newest copy of the class (by its `VERSION` constant, the first loaded on a tie) adds the pages. With more than one plugin active, the form asks which plugin the message is about.

Messages go from the site's server to `https://www.contentpowered.com/wp-json/contentpowered/v1/plugin-feedback/` and show up on contentpowered.com under Our Plugins > Bug Reports and Our Plugins > Feedback. Each message carries a single-use secret, and contentpowered.com fetches its hash back from the site's `admin-ajax.php` to confirm the site really sent it. A site can send one message every 24 hours, and the page shows how long until the next one. The sidebar lists exactly what gets sent.

When you change the file, bump `VERSION` and copy it into the other plugins (with the names swapped), so the newest copy is the one that runs. To send messages to a local copy of contentpowered.com instead, add this to `wp-config.php`:

```php
define( 'CONTENT_POWERED_FEEDBACK_ENDPOINT', 'http://contentpowered/wp-json/contentpowered/v1/plugin-feedback/' );
```

## Update screen icon

To use your own icon on the update screens, replace `assets/icon.svg`. PNGs work too: delete the SVG and add `assets/icon-128x128.png` and `assets/icon-256x256.png`.

## Icons

The plugin bundles the [Lucide](https://lucide.dev/icons) icons it uses in `icons/`. Print one inline with:

```php
echo WHIP_Icons::get( 'package', 20 );           // name, size in px
echo WHIP_Icons::get( 'shield-check', 16, 'my-class' );
```

Icons use `currentColor`, so they take on the text colour around them. The name is the file name in `icons/` without `.svg`.

## Credits and licenses

This plugin uses these third-party assets under their own licenses:

- **[Lucide](https://lucide.dev) icons** (`icons/`): ISC License, Copyright (c) 2026 Lucide Icons and Contributors. Icons derived from [Feather](https://feathericons.com) are under the MIT License, Copyright (c) 2013-present Cole Bemis. Both licenses require their copyright and permission notice to ship with every copy, so keep `icons/LICENSE` alongside the icons.
- **[Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker)** (`plugin-update-checker/`): MIT License, Copyright (c) Janis Elsts. See `plugin-update-checker/license.txt`.

The plugin itself is licensed under GPL-2.0-or-later. See `LICENSE`.
