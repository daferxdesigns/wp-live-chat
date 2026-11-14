=== Live Chat for WordPress ===
Contributors: DaferX
Tags: live chat, chat, support, customer service, messaging
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.0
License: Proprietary

A self-hosted live chat widget with an agent dashboard. No third-party service, no account, no monthly fee.

== Description ==

Live Chat for WordPress adds a chat bubble to the front of your site and a conversation dashboard to wp-admin, so your team can answer visitors directly from WordPress.

Everything stays on your own server:

* Visitor messages are stored in two custom database tables.
* The widget polls for new messages, so no external service or WebSocket server is required.
* Agents reply from **Live Chat → Conversations** with unread counts, search and open/closed status.

Features:

* Customisable title, greeting, accent colour and left/right launcher position.
* Required email address and contact number before a conversation can start, so every chat has a way to reply off-site.
* Live agent presence: the widget shows **Online now** or your away message, depending on whether the Conversations screen is open in wp-admin.
* Serial-number licensing with a one-year term, checked offline with no license server.
* Unread badges in the admin menu and conversation list.
* Flood protection (20 messages per minute per visitor).
* Nonce-protected, capability-checked AJAX endpoints and escaped output.
* Esc on the widget closes the panel; Enter sends, Shift+Enter adds a new line.

== Installation ==

1. Upload the `wp-live-chat` folder to `/wp-content/plugins/`, or upload the ZIP under **Plugins → Add New → Upload Plugin**.
2. Activate the plugin. The database tables are created automatically.
3. Visit **Live Chat → Settings**, paste your serial number under **License** and press **Activate**, then enable the widget and adjust the design.
4. Open **Live Chat → Conversations** to answer visitors.

== Frequently Asked Questions ==

= Does this need a third-party account? =

No. Messages are stored in your own WordPress database and delivered by AJAX polling.

= How often do open chats refresh? =

Every 5 seconds by default. Change it under **Live Chat → Settings → Refresh interval** (2–30 seconds). Both the widget and the dashboard honour the setting.

= Who can see conversations? =

Anyone with the `wplc_manage_chats` capability. Administrators receive it on activation. Grant it to other roles with a role editor, or with a small snippet:

`add_action( 'init', function () { get_role( 'editor' )->add_cap( 'wplc_manage_chats' ); } );`

= How does the online / away status work? =

The Conversations screen sends a heartbeat every 30 seconds while it is open in an agent's browser. When no agent has checked in for 75 seconds, the widget switches to **Away** and shows the away message from the settings. Everything runs inside WordPress; there is no cron job and no external service.

= Is the chat available when no agent is online? =

Yes. Visitors can leave messages at any time and the unread badge tells your team to reply, so the away message only sets expectations.

= My site uses full-page caching. Does that break the status? =

The widget prints a status on page load, so a long page cache can serve a stale one for a moment. It corrects itself on the next refresh (5 seconds by default). If pages are cached aggressively, keep the away message generic and the widget will still settle quickly.

= Why is the widget hidden after activating the plugin? =

The plugin needs a serial number. Open **Live Chat → Settings → License**, paste the serial you received and press **Activate**. Each serial is valid for one year from its issue date; once it expires the widget hides again until a new serial is entered. Validation is offline — the site never contacts a license server.

= How do I get more serial numbers? =

Run `node tools/generate-serials.mjs` with the serial generator that ships with the plugin source. It mints signed, one-year serials and writes them to `wp-live-chat-serials.txt`. Use `--count` for how many, `--days` or `--expires` for the term, and `--check <serial>` to test one. The generator and `includes/class-wplc-license.php` must share the same secret.

= What licence is this plugin released under? =

This is proprietary, commercial software, not open source. One serial number activates one WordPress site for one year. You may not redistribute, resell or publish the code or the serial generator. The plugin validates the serial locally and switches the widget off when it is missing or expired, which is why the licence is stated as proprietary rather than GPL.

= What happens when I delete the plugin? =

Nothing is removed unless you enable **Delete all conversations and settings when the plugin is deleted** in the settings. With that option on, `uninstall.php` drops both tables and the options.

= Can I hide the widget on specific pages? =

Use the `wplc_should_display` filter:

`add_filter( 'wplc_should_display', function ( $show ) { return is_page( 'checkout' ) ? false : $show; } );`

== Screenshots ==

1. The chat widget on the front end.
2. The agent dashboard.

== Changelog ==

= 1.3.0 =
* New: visitors must enter an email address and a contact number before a conversation starts. A pre-chat step collects them; the name stays optional.
* Conversations are only created by the new `wplc_start` endpoint — `wplc_poll` no longer creates one, so contact details are always captured first.
* Phone numbers are stored with each conversation and shown with the email in the dashboard list and conversation header.
* New `visitor_phone` column; the database upgrades automatically on load.
* The old "ask visitors for their email" toggle is gone: email is now always required.

= 1.2.2 =
* Fix: the launcher did nothing at all on real sites. WordPress prints footer scripts at `wp_footer` priority 20 but the widget markup was printed at priority 100, so `widget.js` ran first, found no `#wplc-root`, and returned silently. The markup now prints at priority 5 and the script also waits for `DOMContentLoaded`.

= 1.2.1 =
* Fix: the chat window could stop opening when a caching or optimisation plugin stripped the inline `WPLC_WIDGET` data — the launcher stayed visible but clicks did nothing. The widget now falls back to `data-ajax-url`, `data-nonce`, `data-poll` and `data-email` attributes printed on the widget root.

= 1.2.0 =
* Serial-number licensing: each serial is valid for one year, validated offline with an HMAC signature.
* License panel on the settings screen with activation, expiry date and days remaining.
* Admin notice while the plugin is unlicensed or the serial has expired.
* The widget and its endpoints switch off when no valid serial is present.
* Author set to DaferX; ZIP packaging fixed so WordPress accepts the upload.

= 1.1.0 =
* Live agent presence: heartbeat from the Conversations screen, **Online now** / **Away** in the widget header.
* New Away message setting, shown in the widget while no agent is at the dashboard.
* Agent status indicator in the dashboard toolbar.

= 1.0.0 =
* Initial release: widget, dashboard, settings, uninstall handling.

== Upgrade Notice ==

= 1.3.0 =
Adds a required email and contact number before a chat starts, plus a phone column (automatic database upgrade).

= 1.2.2 =
Fixes the chat button doing nothing because the script ran before the widget markup existed.

= 1.2.1 =
Fixes the chat window not opening when an optimisation plugin removes the inline widget settings.

= 1.2.0 =
Adds serial-number licensing. Activate a serial under Live Chat → Settings to keep the widget visible.

= 1.1.0 =
Adds live agent presence and an away message. No database changes.

= 1.0.0 =
First public version.
