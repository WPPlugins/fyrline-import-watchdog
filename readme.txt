=== Fyrline Import Watchdog ===
Contributors: darknesshasfallen
Tags: monitoring, imports, cron, alerts, dead man switch
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get one email when a scheduled import stops running — and one when it comes back.

== Description ==

Most import monitors wait for an error. The failure that actually bites is silence: the cron job that
triggers your import stops firing, or the import hangs halfway, and nothing reports anything at all.
No error hook runs, so nothing tells you.

Fyrline Import Watchdog is a dead-man's switch. Your site sends a small heartbeat when an import starts and when
it finishes. If a run never reports a finish within the interval and grace you configured, the Fyrline
Import Watchdog service marks the schedule overdue and this plugin emails you once. When the import reports a
finish again, you get one recovery email. No repeated reminders, no noise.

**What it watches**

* WP All Import runs: the plugin hooks `pmxi_before_xml_import` (start) and `pmxi_after_xml_import`
  (finish, with the number of imported records).
* Any other scheduled job: add a row with WP All Import ID `0` and fire
  `do_action( 'import_alarm_manual_ping' )` from your own job or from a WP-Cron event. WP All Import
  does not need to be installed.

**How alerts reach you**

This plugin does the alerting itself. Every five minutes WP-Cron asks the Fyrline Import Watchdog service for the
status of your schedules and, when a schedule is overdue, sends one plain-text email with `wp_mail()`
to the site's administration email address. No third-party email provider, no API keys beyond your
Fyrline Import Watchdog token.

**What leaves your site**

Only the heartbeat: schedule id, `start`/`finish`, the row count on a finish, a UTC timestamp, and
your bearer token. Status checks send the token and nothing else. The plugin does not send post
content, file names, user data or telemetry, and it never modifies imports, posts, terms or inventory.

**External services**

This plugin talks to a separate Fyrline Import Watchdog service so it can tell when an import has gone silent.
That is the only external service it uses.

* **Service address:** `https://watchdog.fyrline.tech` (you may point the setting at your own instance).
* **What is sent:** a schedule id, `start` or `finish`, an optional row count, a UTC timestamp, and your bearer
  token. Nothing from your posts, products, files or users is ever sent, and no telemetry is collected.
* **When it is sent:** on each WP All Import start/finish (or a manual ping), and one `GET /v1/status` every five
  minutes from WP-Cron. Nothing is sent until you paste a token on the settings page.
* **Terms of Service:** https://watchdog.fyrline.tech/terms
* **Privacy Policy:** https://watchdog.fyrline.tech/privacy

**Requirements**

* An Fyrline Import Watchdog account (service URL and token) — the plugin does not create one.
* Working WP-Cron, or a real server cron hitting `wp-cron.php`. Alerts cannot fire if WP-Cron itself
  is dead; that is the one failure this plugin cannot report on its own.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip through *Plugins → Add New*.
2. Activate the plugin.
3. Open *Tools → Fyrline Import Watchdog*.
4. Paste your service URL (the base URL of your Fyrline Import Watchdog service) and your account token.
5. Add one row per watched import: label, WP All Import ID (0 for a manual job), the service schedule
   ID returned when the schedule was created, expected interval in minutes and grace in minutes.
6. Tick *Send heartbeats and check for silent imports* and save.
7. Run an import once (or fire `do_action( 'import_alarm_manual_ping' )`) and confirm the service
   shows a finish heartbeat.

== Frequently Asked Questions ==

= Do I need WP All Import? =

No. The WP All Import hooks are used when that plugin is active. For any other job, use a row with
WP All Import ID `0` and call `do_action( 'import_alarm_manual_ping' )` when your job completes, or
pass a service schedule id to ping a single row:
`do_action( 'import_alarm_manual_ping', 42 );`

= How do I get a token? =

Create an account on the Fyrline Import Watchdog service; it returns the token once. Paste it into the settings
page. The plugin never displays the token again — leaving the field blank keeps the stored one.

= Where do the alert emails come from? =

From your own site, via `wp_mail()`, to the address in *Settings → General → Administration Email
Address*. Deliverability therefore depends on your host's mail setup; if your site cannot send mail,
the alert cannot arrive. The service is the watchdog, your site is the messenger.

= Does the plugin change my imports or content? =

No. It only listens to two action hooks and makes outbound HTTPS requests. It never edits posts,
terms, files or import settings.

= What happens when the service is unreachable? =

Nothing is sent and nothing is retried in a loop. The error is stored and shown under *Tools → Fyrline Import
Watchdog*, and the next five-minute check tries again.

= Why does the plugin need administrator access? =

The settings page holds an account token. It is only visible to users with `manage_options`, and every
save is nonce-checked.

= Does it work on multisite? =

Yes, per site: each site stores its own settings and sends its own heartbeats.

= Will the service email me as well? =

Only if its account channel is set to email. For site-side alerting, create the account with channel
`null` so the service stays the watchdog and your site is the only sender. Otherwise you get two
emails for the same episode.

== Changelog ==

= 1.1.0 =
* Renamed to Fyrline Import Watchdog (display name, slug, main file and text domain `fyrline-import-watchdog`).
* Author, plugin URI and service URL moved to the Fyrline domains (`fyrline.tech`, `watchdog.fyrline.tech`).
* Settings: the nonce is sanitised with `sanitize_text_field()` before `wp_verify_nonce()`.
* Readme: external-service disclosure (what is sent, when, terms and privacy URLs).

= 1.0.0 =
* First release.
* Start/finish heartbeats on `pmxi_before_xml_import` and `pmxi_after_xml_import`.
* Manual pings for jobs that are not WP All Import, via `import_alarm_manual_ping`.
* Five-minute status check with one alert per silent episode and one recovery email.
* Settings under Tools with nonce and capability checks; token is write-only in the UI.
* Uninstall removes all options and cron events.
