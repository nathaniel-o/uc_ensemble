=== UC Words ===
Contributors: nathaniel
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later

Admin-only word cloud / site word inventory and Jargon File lookup for Untouched Cocktails.

== Description ==

UC Words adds a wp-admin menu (capability: manage_options) with:

* Cloud — count words from a URL or file; optional same-host crawl; CSS word viz; PNG via Python when configured
* Define — Jargon File term lookup
* Settings — paths to python3 / uc-words.py / jargon.txt

No public shortcodes or nopriv AJAX. Protected by WordPress admin login.

== Installation ==

1. Copy the `uc-words` folder into `wp-content/plugins/`
2. Activate under Plugins
3. Open **UC Words** in the admin menu
4. Optionally set Python paths under Settings for PNG clouds

Installed on uc.com only in the local LAMPP tree; copy to other sites when ready.
