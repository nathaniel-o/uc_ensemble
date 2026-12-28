=== UC Keywords ===
Contributors: nathaniel
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 0.1.6
License: GPLv2 or later

In-browser n-gram keyword runs with metrics, compare of up to five runs, and a migrate-style run catalogue. URL runs also count inbound links among the pages fetched. Runs can be imported to a grouped .canvas snapshot. Compare canvases put unique keywords in site groups and each overlap in a group such as “Shared by site A and site B”, connected to those site groups. A Spellcheck tab scans published posts, pages, and menu labels with Hunspell. A Volume tab estimates last month’s United States search volume for up to five terms. No Python.

== Description ==

UC Keywords is an admin tool for keyword runs, compare reports, canvases, spellcheck, and approximate search volume.

Open it from the WordPress admin menu: UC Keywords. Access requires `manage_options`.

= Volume =

Google search pages hide monthly counts. The Volume tab estimates United States searches for the previous calendar month.

1. Open UC Keywords → Volume.
2. Enter up to five terms, one per line.
3. Click Estimate last month.

The table shows, for each term:

* Approximate searches last month
* The 12-month average
* CPC, when the source has it
* A note when Trends could not reshape that month

How the estimate is made:

* The 12-month average, CPC, and competition come from the public seodata.dev Keyword Planner-style lookup.
* Google Trends supplies relative interest for the 12 complete months that end with last month.
* Last month’s figure is the 12-month average scaled by last month’s Trends average divided by the 12-month Trends average.
* These figures are estimates. Google rounds Keyword Planner volumes into bands, and Trends reports relative interest.

Limits and storage:

* One lookup accepts one to five terms.
* Each term may be up to 80 characters and 10 words.
* Anonymous seodata.dev use is limited to 20 lookups per day.
* Repeated lookups of the same terms reuse a local cache for two weeks.
* Results and cache files live under `uploads/uc-keywords/volume/`.

== Changelog ==

= 0.1.6 =
* Added a Volume tab that estimates last month’s United States search volume for up to five terms.
