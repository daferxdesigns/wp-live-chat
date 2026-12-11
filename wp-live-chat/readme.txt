=== Live Chat for WordPress ===
Contributors: DaferX
Tags: live chat, chat, support, customer service, messaging
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.8.15
License: Proprietary

A self-hosted live chat widget with an agent dashboard. No third-party service, no account, no monthly fee.

== Description ==

Live Chat for WordPress adds a chat bubble to the front of your site and a conversation dashboard to wp-admin, so your team can answer visitors directly from WordPress.

Everything stays on your own server:

* Visitor messages are stored in two custom database tables.
* The widget polls for new messages, so no external service or WebSocket server is required.
* Agents reply from **Live Chat → Conversations** with unread counts, search and open/closed status.

Features:

* **Leads screen**: every chat is stored as a lead with first name, last name, email, phone, the page it started from and a message count, with stage tracking (New, Contacted, Qualified, Won, Lost) and a one-click CSV export.
* **Business hours and auto-replies**: set opening hours per weekday; outside them the widget shows a closed notice with the next opening time and sends an automatic reply to anyone who starts a chat. A second auto-reply can greet visitors during business hours whenever no agent has the dashboard open.
* **Chat button styling**: separate colour for the launcher and for the icon itself, plus four icon choices (chat bubble, headset, question mark, bubble with dots).
* **Pre-chat form control**: switch the form off for a one-click guest chat, or choose exactly which fields (first name, last name, email, contact number) are required before a conversation can start.
* **Agents**: add any existing WordPress user or create a new agent account, rename the name shown on replies, and remove access again.
* Typing indicators both ways, so visitors and agents can see each other composing.
* Quick replies: canned answers that agents insert with one click.
* New-message alerts: a short sound plus the unread count in the browser tab title.
* Satisfaction ratings: visitors rate a closed chat from one to five stars, averaged on the Leads screen.
* Customisable title, greeting, away and closed messages, accent colour and left/right launcher position.
* Live agent presence: the widget shows **Online now** or your away message, depending on whether the Conversations screen is open in wp-admin.
* Serial-number licensing with a one-year term, checked offline with no license server.
* Unread badges in the admin menu and conversation list.
* Flood protection: 20 messages per minute per visitor and 5 new conversations per connection per 10 minutes.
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

= Where do the leads come from? =

Every conversation is a lead. The visitor fills in the pre-chat form (you choose which of first name, last name, email and contact number are required) and those details are stored with the page the chat began on. **Live Chat → Leads** lists them with a stage, a message count and a link to the conversation, and **Export CSV** downloads the current filter selection.

= Can I choose what a visitor must enter before chatting? =

Yes. **Live Chat → Settings → Before the chat starts** has a checkbox per field: first name, last name, email address and contact number. Tick only the ones you need. Switch the pre-chat form off entirely to let visitors start as “Guest” with no details at all. The server enforces the same rules as the form, so a modified browser request cannot skip a required field.

= Can I add other people to answer chats? =

Yes. **Live Chat → Settings → Agents and users** lists everyone who can open the Conversations screen. Add an existing WordPress user by email or username, or create a new account with a username, email and password. Each row has a name field — edit it and press **Save name** to change what the dashboard and replies show. **Remove** takes chat access away again; your own account cannot be removed there, and administrators show “Administrator access” instead because they keep chat access through their role.

= How do the auto-replies work? =

There are two, both optional. The **outside business hours** reply is sent right after the greeting when someone starts a chat while the schedule is closed. The **when no agent is online** reply is sent during business hours whenever no one has the Conversations screen open. Both are off with their checkboxes and send nothing when the message box is empty.

= Does the plugin email me when a chat starts? =

Yes, if **Live Chat → Settings → Alerts and ratings → Email alerts** is on. When a visitor starts a chat while no agent has the Conversations screen open, the site administrator (the address under **Settings → General**) gets an email with the visitor's name, email, phone and the page they started from. Turn the option off if you do not want these messages.

= How do business hours work? =

Open **Live Chat → Settings → Business hours**, enable the schedule and set the opening and closing time for each weekday, or mark a day closed. Times use the WordPress timezone from **Settings → General**. Outside the schedule the widget shows the closed message with the next opening time, no visitor is told an agent is online, and the offline auto-reply is sent automatically when someone starts a chat. A closing time earlier than the opening time means the window runs past midnight, e.g. 18:00–02:00.

= Can I change the chat button colour and icon? =

Yes. **Live Chat → Settings → Chat button** sets the button colour and the icon colour separately from the accent colour, and offers four icons: chat bubble, headset, question mark and a bubble with dots.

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

= Can I hide the chatbox or show it only on certain pages? =

Yes. **Live Chat → Settings → Where to show** lets you show the chat on all pages, only on the pages you tick, or on every page except the ones you tick. To hide the chatbox everywhere, uncheck **Show the chat widget on the site** at the top of the settings.

== Screenshots ==

1. The chat widget on the front end.
2. The agent dashboard.

== Changelog ==

= 1.8.15 =
* Fix: the chat button keeps its hover lift while the attention animation runs. The hover now uses translate, so the animation transform no longer cancels it.

= 1.8.14 =
* New: chat button animations (ring, up and down, jiggle, shake) with a setting to choose or turn them off.
* New: the settings screen uses tabs, so only one section shows at a time and the page is much shorter.

= 1.8.13 =
* New: close button colour setting.
* New: auto-open delay setting. The chat opens itself after the set number of seconds.

= 1.8.12 =
* Fix: the close button hover is forced with higher-specificity CSS and JavaScript, so a theme cannot keep it purple.

= 1.8.11 =
* Cleanup: simplified the front-end hover and icon-colour code. Removed duplicated blocks, dead variables and repeated inline styles. Forced colours are kept.

= 1.8.10 =
* Fix: the chat button no longer turns purple when clicked or while the chat is open. The plugin forces its background and icon colour on every state.
* Fix: the close button colour is forced, so a theme cannot recolour it.

= 1.8.9 =
* Fix: the icon hover colour setting now changes the icon colour on hover. Added a CSS fallback so it works even if JavaScript is blocked.

= 1.8.8 =
* Fix: the chat button shape now follows the setting (circle or rounded) even when the theme sets its own border radius.
* Fix: the close button and the chat button hover no longer show a theme colour such as purple. The plugin forces its own colours with JavaScript.

= 1.8.7 =
* Fix: starting a new chat now resets the badge count, the typing indicator and the polling state, so the old conversation cannot leak into the new one.

= 1.8.6 =
* New: when a chat is closed, a **Start a new chat** button shows in the chat window. It clears the old conversation and starts a fresh one.

= 1.8.5 =
* Fix: the chat button hover no longer shows a theme colour (such as purple). The plugin now sets its own hover background.
* New: **icon hover colour** for the chat button, so the icon colour can change on hover too.

= 1.8.4 =
* New: **hover colour** for the chat button. Turn it on and pick a colour, or leave it off to darken the button colour on hover.

= 1.8.3 =
* New: change an agent's password from the Agents and users card. Pick the agent, type the new password twice. The new password must have at least 8 characters.

= 1.8.2 =
* New: **button border** setting — pick a width from 0 to 8 px and any colour for the chat button. Width 0 removes the border.
* Fix: the chat button border is now set by the plugin, so a theme can no longer add its own ring around it.
* New: the border shows in the live preview on the settings screen.

= 1.8.1 =
* New: **License** tab on its own — current plan with status, serial, expiry, days left, history window, agent places and archive access, plus the activation form and the three plans.
* Fix: the **Full leads** and **License** screens now load the plugin styles, so they no longer show as plain unstyled HTML.
* Fix: every “See plans” and “Manage license” link now opens the License tab.

= 1.8.0 =
* New: **Team inbox** — a plain page outside wp-admin where agents read and answer chats. Sign-in is required, and only chat agents (or administrators, if you choose) can open it.
* New: inbox settings — on/off, page address, page name, empty screen text, who can open it, and the lead stage menu.
* New: the inbox page has the conversation list, search, open and closed filters, quick replies, sound, live typing, lead stage, open and close, and a clean mobile layout.

= 1.7.0 =
* New: **plan limits**. Without an active license you can change the basic look and text only. Advanced settings, agent changes and the full archive stay locked, and every save keeps the stored values for the locked fields.
* New: **history window**. An expired license shows the last 30 days for 30 days after expiry, then 15 days. Old chats and leads are still stored, only hidden.
* New: **Full leads** screen. Growth and Pro plan holders see the complete archive; other sites see a clear upgrade panel with every plan and the purchase contact.
* New: **three plans** — Starter, Growth and Pro — with prices, features and a buy button that emails the license contact.
* New: serial numbers now carry a plan. Serials issued before this version keep full access.
* New: the license panel shows the current plan, its history length and agent places, and the purchase contact (Daryl Impang, darl132@gmail.com).
* New: agent adds are capped by the plan.

= 1.6.0 =
* New: settings screen rebuilt as a clean card layout with a section menu, switches instead of checkboxes and a live preview of the chat button.
* New: eight launcher icons (chat, headset, question, dots, envelope, phone, sparkle, heart) and a circle or rounded-square button shape.
* New: **alert email address** — send chat alerts to the live chat inbox, or keep the site administrator address.
* New: **new message email** — email the team when a visitor writes while no agent is online. One email per conversation every five minutes.
* Fix: the log-in link in the alert email now opens the right conversation.

= 1.5.0 =
* New: **Before the chat starts** settings — switch the pre-chat form off for one-click guest chats, or choose which of first name, last name, email and contact number are required. The start endpoint enforces the same rules.
* New: separate **icon colour** for the chat launcher, alongside the existing button colour.
* New: **when no agent is online** auto-reply for business hours, separate from the out-of-hours auto-reply; both now have their own on/off switch.
* New: **Agents and users** panel to add an existing WordPress user, create a new agent account, rename an agent and remove access.
* New: editable pre-chat form introduction text.
* Settings screen regrouped into General, Appearance, Before the chat starts, Business hours and auto-replies, Agent tools, and Alerts and ratings.

= 1.4.0 =
* New: the name is required, and it is now a first name **and** a last name. Conversations cannot start without them.
* New: **Leads** screen listing every captured lead with name, last name, email, phone, source page, creation time, message count and chat link, plus search, filters and pagination.
* New: CSV export of the filtered lead list (UTF-8 with a byte order mark, so Excel opens it cleanly).
* New: lead stages — New, Contacted, Qualified, Won, Lost — editable from the Leads table and from the conversation header.
* New: business hours per weekday in the site timezone, including windows that run past midnight.
* New: offline auto-reply, sent automatically when someone starts a chat outside business hours, and a closed message with the next opening time.
* New: chat button colour setting, separate from the accent colour, and four launcher icons.
* New: typing indicators for both visitor and agent.
* New: quick replies (canned answers) in the dashboard.
* New: new-message sound and unread count in the tab title, with a mute toggle.
* New: one-to-five-star satisfaction rating after a chat is closed, averaged on the Leads screen.
* New: new-conversation rate limit per IP address to cut down on junk leads.
* New: “View chat” links jump straight to the conversation from the Leads screen.
* Database upgrade adds `visitor_last_name`, `lead_status` and `rating` columns automatically.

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

= 1.8.0 =
Adds the Team inbox page: a clean, mobile-ready reply screen on the front of the site that needs a login and chat access. No database changes.

= 1.7.0 =
Adds plan limits, a history window that shrinks after the license expires, a Full leads screen, three subscription plans and purchase contact details. No database changes.

= 1.6.0 =
Rebuilds the settings screen with a cleaner layout, adds more button icons and shapes, and adds a choice of alert email address plus an email for each new visitor message. No database changes.

= 1.5.0 =
Adds per-field pre-chat requirements (or no form at all), a launcher icon colour, a during-hours away auto-reply, and agent management. No database changes.

= 1.4.0 =
Adds the Leads screen with CSV export, required first and last name, business hours with an offline auto-reply, chat button styling, typing indicators, quick replies and ratings. The database upgrades automatically.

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
