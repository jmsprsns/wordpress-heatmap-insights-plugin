=== WHIP (WordPress Heatmap Insights Plugin) ===
Contributors: contentpowered
Author: Content Powered
Author URI: https://www.contentpowered.com/wordpress-plugins/
Plugin URI: https://www.contentpowered.com
Tags: heatmap, click tracking, scroll map, analytics, privacy
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Click heatmaps, scroll maps and most-clicked elements for your pages, stored on your own site with no cookies and no personal data.

== Description ==

See where visitors click and how far they scroll, drawn right over your own pages. WHIP records clicks and scrolling on your posts and pages and shows them as a heatmap in WordPress, with no third-party service, no monthly fee and no cookies.

= Click heatmaps =

Every click shows as a soft spot, from blue (a few clicks) to red (lots), over the page exactly as visitors see it. Switch between desktop, tablet and mobile: each is recorded and shown at its own width.

= Scroll maps =

The page is coloured by how many visitors scrolled at least that far, with lines where 75%, 50% and 25% of them stopped. Spot the point where people give up, and move your call to action above it.

= Most clicked =

A list of the elements people click most, with their text ("Request a Sample Box", "Harbor House Blend") and share of all clicks. Click one to outline it on the page. It also flags:

* **Rage clicks**: quick repeated clicks in one spot, a sign something is frustrating.
* **Not a link**: things people click that don't do anything, like a product heading or an image.

= Pages overview =

Content Powered > WHIP Heatmaps lists your pages with views, clicks and average scroll depth for the last 7 days, 30 days, 90 days or year. A "Heatmap" link also appears in the admin bar on your pages and under each post in your lists.

= Private by design =

* No cookies, nothing stored in the visitor's browser, no visitor IDs and no IP addresses (they aren't even looked at).
* Only totals are stored: clicks per spot, scroll depth and clicked elements, added up per page and day.
* Nothing typed into forms is ever read.
* Visitors whose browser sends Global Privacy Control or Do Not Track are skipped (you can switch that off).
* Logged-in users aren't recorded unless you choose to, so your team doesn't skew the heatmaps.
* Everything stays in your own database, and old data is deleted after the period you choose (90 days by default).

= Light and safe =

* One small script (about 3 KB) that sends its data when the visitor leaves the page. It works on cached pages, and it's kept out of "delay JavaScript" features (WP Rocket, Interaction-Delayed Scripts) so the first click isn't missed.
* Record a sample of page views (say 25%) on busy sites.
* The endpoint that receives data only accepts it from your own pages, checks and caps everything it gets, ignores bots, and has daily limits per page and per site, so it can't be used to fill up your database.
* Only administrators can see heatmaps.

Find it under Content Powered > WHIP Heatmaps in the admin menu.

Found a bug or have an idea? Use Content Powered > Report a Bug or Content Powered > Submit Feedback to send it straight to us.

= Credits =

* Icons by [Lucide](https://lucide.dev), used under the ISC License. Icons derived from [Feather](https://feathericons.com) are under the MIT License. The full license text is in `icons/LICENSE`.
* Updates delivered by [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) by Janis Elsts, MIT License.

== Installation ==

1. Upload the `wordpress-heatmap-insights-plugin` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen in WordPress.
3. That's it: posts and pages are recorded from now on. Heatmaps appear under Content Powered > WHIP Heatmaps as visitors browse.

Updates arrive through the normal WordPress Updates screen, and you can turn on auto-updates from the Plugins screen.

== Frequently Asked Questions ==

= Do I need a cookie banner for it? =

WHIP sets no cookies and stores nothing in the visitor's browser or about the visitor, only page totals. Privacy rules differ by country, so check with your own advisor, but there's no tracking cookie to ask consent for.

= Why don't I see my own clicks? =

Logged-in users aren't recorded by default. Visit the page in a private window, or switch on "Also record logged-in users" under Settings.

= My page looks different in the heatmap. =

Heatmaps are drawn over the page as it is today. If the page changed a lot since the clicks were recorded, older spots won't line up; delete the data and start fresh under Settings.

= Will it slow my site down? =

No. The script is about 3 KB, waits for clicks without doing any work, and sends one small request when the visitor leaves.

== Changelog ==

= 1.0.0 =
* First release.

See https://github.com/jmsprsns/wordpress-heatmap-insights-plugin/releases for the full release history.
