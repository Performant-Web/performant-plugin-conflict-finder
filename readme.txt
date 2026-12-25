=== Performant Plugin Conflict Finder ===
Tags: plugin conflict, troubleshooting, debug, deactivate plugins, find problem
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find which plugin causes a problem by switching plugins off in halves, for your own session only. Nothing is saved, so visitors never see it.

== Description ==

Find which plugin causes a problem on your site. Conflict Finder switches your plugins off in halves, for your own session only, and asks you each time whether the problem is still there.

**How a test works**

1. Open Tools → Conflict Finder and start a test.
2. The plugin switches off half of your optional plugins, for you only.
3. Look at your site. Choose "Still broken" or "Fixed".
4. It narrows the list in halves until it names the plugin, or tells you the cause is not a single plugin.
5. The result comes with a plain-text note you can copy and send to the plugin's author or your host.

**The loader file**

To switch plugins off for one person, the plugin puts one small must-use file in your mu-plugins folder. It runs before other plugins load. It is added when you press "Install the loader" on Tools → Conflict Finder, and it stays while the plugin is active, serving every test. It is removed when you deactivate the plugin and when you uninstall it.

**Who sees what**

Only you. Visitors and other administrators see the site as it always is. A short-lived cookie in your browser tells the loader the test is yours.

**What it never does**

* It never changes the saved list of active plugins.
* It never switches your theme or changes any of your data.
* It never sends anything to another site.
* It never accepts a plugin list from the browser.
* It never starts a test while a plugin update or a database upgrade is waiting.
* It never leaves a test running: every test ends by itself after one hour.

== Installation ==

1. Upload the plugin to the `/wp-content/plugins/` folder, or install it from the Plugins screen.
2. Activate it.
3. Go to Tools → Conflict Finder.

== Frequently Asked Questions ==

= What is the file in mu-plugins? =

It is the loader, described above. It is added when you press "Install the loader" on Tools → Conflict Finder. It stays until you deactivate or uninstall the plugin. Some security plugins report a new file in that folder; this is expected and it is ours.

= How do I end a test if I can't reach the screen? =

Visit `/?perfconflict_end=1` on your site, or log out. A test also ends by itself after one hour.

= What does "Needs two plugins together" mean? =

The problem went away only when one plugin from each half was switched off, so two plugins are involved. The note lists the plugins in each group.

= What does "Not a plugin" mean? =

The problem stayed with every optional plugin off. Likely causes are your theme, WordPress core, the server, a plugin you kept on, or a must-use plugin.

= Why can't I start a test? =

You may see one of these messages:

* "End the test first." A test is already running.
* "The must-use folder can't be written to." The loader file can't be added. Ask your host to make the folder writable.
* "The loader is out of date." Press "Update the loader" on Tools → Conflict Finder to replace it.
* "Not safe to test: updates pending". Finish the plugin updates or database upgrade first.

= Does it work with page caches and CDNs? =

Every test request is sent with `Cache-Control: no-store` and defines `DONOTCACHEPAGE`, so page-cache plugins serve no stored copy and store none. A CDN that ignores both can still serve a stored page, so exclude the pages you check from the CDN, or bypass it while you test.

= Does it work on multisite? =

Yes, for a super administrator, from a site's own Tools → Conflict Finder screen, with the plugin network-activated. A test covers that site and the network-active plugins, for you only.

= Does it work with WooCommerce? =

Yes. It declares compatibility with high-performance order storage and block checkout.

== External services ==

None.

== Privacy ==

When an administrator runs a test, the site stores a cookie in that administrator's browser and a record holding their user ID. Both are removed when the test ends, and after one hour at the latest. Visitors are not affected. Nothing is sent to any other site.

== Changelog ==

= 0.1.0 =
* First release.
* Suggested privacy-policy text, and a compatibility declaration for WooCommerce order tables and block checkout.
* A banner shows the running test and lets you end it.
* Deactivating ends every running test and removes the loader file. Uninstalling removes the loader and all stored data, except the last result when "keep data" is ticked.
* The Tools → Conflict Finder screen shows each step with "Still broken" and "Fixed", then the result with a plain-text note to copy.
