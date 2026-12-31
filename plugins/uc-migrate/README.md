# UC Site Migrate

WordPress plugin that exports one install to a `.zip` and imports that archive into another install. The archive contains a SQL dump of every table with the site prefix, a copy of `wp-content/`, and `manifest.json`. Import replaces the destination database, optionally overlays `wp-content/`, then rewrites URLs to the destination address.

Version `0.2.1`. Requires WordPress 6.0+, PHP 8.0+, `ZipArchive` for import extraction, and `manage_options` for every admin and AJAX entry point.

The plugin is a study tool. Import is destructive: it drops and reloads the destination tables.

## Layout

| Path | Role |
| --- | --- |
| `uc-migrate.php` | Bootstrap, constants, activation |
| `includes/class-uc-migrate-export.php` | Stepped SQL dump and zip build |
| `includes/class-uc-migrate-zip-stream.php` | Append-only STORE zip writer |
| `includes/class-uc-migrate-import.php` | Extract, SQL replay, URL rewrite, file overlay |
| `includes/class-uc-migrate-url-replace.php` | Serialized-safe replace across tables and files |
| `includes/class-uc-migrate-chunk-upload.php` | 4 MiB upload assembly |
| `includes/class-uc-migrate-admin.php` | `wp-admin` screens, README renderer, and admin-post handlers |
| `admin/views/readme.php` | README tab |
| `README.md` | Technical notes shown on the README admin screen |
| `includes/class-uc-migrate-compat.php` | Installs the must-use Page Optimize loader |
| `compat/uc-migrate-compat.php` | Source copied to `wp-content/mu-plugins/uc-migrate-compat.php` |
| `includes/class-uc-migrate-storage.php` | Paths under `uploads/uc-migrate/` |
| `bin/export-cli.php` | Blocking CLI export |
| `bin/smoke-test.php` | Non-destructive CLI checks |

Storage root is `wp-content/uploads/uc-migrate/`:

- `exports/` finished archives and completed chunk uploads
- `staging/` in-progress export work directories and import extract trees
- `chunks/` partial upload `.part` files

`.htaccess` in that tree denies `.sql`, `.zip`, and `.json`. Directories get an `index.php` stub.

## Admin UI

Menu: **UC Migrate** (`admin.php?page=uc-migrate`), with submenu items **Export / Import** and **README** (`admin.php?page=uc-migrate-readme`).

The same screen has Export, Import, and README tabs. The README tab reads `README.md` from the plugin directory and renders headings, lists, tables, fenced code, inline code, and bold text.

Export tab starts a job, polls AJAX ticks, and lists archives in `exports/` for download or delete. Download streams the file in 1 MiB reads. `readfile()` on a multi-gigabyte zip allocates a 2 GiB buffer and fatals under the 512 MiB memory limit used during migrate work.

Import tab:

- Chunked upload, then automatic import
- Import of a zip already sitting in `exports/`
- Old URLs, one per line. The form defaults to `https://untouchedcocktails.com` and `http://untouchedcocktails.com`
- New URL, defaulting to the current request URL from `UC_Migrate_Import::install_url()`
- Checkbox to restore `wp-content/` from the archive

After a path or upload import, the handler redirects with `install_url()`, not `admin_url()`. During import `siteurl` still holds the archive address, and `wp_safe_redirect()` would send the browser to the source site.

## Archive format

```
manifest.json
database.sql
wp-content/...
```

`manifest.json` fields written by export:

- `plugin`, `version`, `created_at`
- `source_url` = `home_url('/')`
- `siteurl` = `site_url('/')`
- `request_url` = `install_url()` when `HTTP_HOST` is present
- `table_prefix`, `wp_version`, `php_version`
- `includes`, `file_count`, `bytes_added`, `sql_bytes`, `status`

Import reads `source_url`, `siteurl`, and `request_url` and merges them into the old-URL list from the form.

## Export

Browser export never packs the site in one request. Each AJAX tick runs for at most 20 seconds (`STEP_SECONDS`) and, during the file phase, at most 256 MiB (`STEP_BYTES`). Database ticks dump at most two tables (`TABLES_PER_TICK`). Row batches are 200 (`BATCH_ROWS`). The job record lives in option `uc_migrate_export_job`. A lock file serializes overlapping ticks.

Phases:

1. `database_init` — list tables matching `$wpdb->prefix`, write dump header (`SET NAMES utf8mb4`, `SET FOREIGN_KEY_CHECKS=0`)
2. `database` — `SHOW CREATE TABLE` plus batched `INSERT INTO`
3. `zip_sql` — append `database.sql` to the archive
4. `files` — breadth-first walk of `wp-content/`
5. `finalize` — write `manifest.json`, close the zip, move it into `exports/`

The zip is built in the work directory and moved to `exports/` only at finalize, so a partial archive is not offered for download.

Files are stored uncompressed (`STORE`). `ZipArchive::close()` rewrites every existing entry, so reopening a multi-gigabyte zip on each tick is quadratic. `UC_Migrate_Zip_Stream` appends each file once and writes the central directory at the end. ZIP64 is used when offsets or sizes require it. Tick state records the committed prefix; a killed request rewinds to that prefix so a partial local header cannot corrupt the archive.

The file queue is a disk file. Keeping the queue in the job option rewrote a large serialized array on every tick, and `array_shift` on that array is quadratic.

SQL string escaping uses `mysqli_real_escape_string`. `$wpdb->_real_escape()` also replaces every `%` with a per-request placeholder that is undone only when that same request executes the SQL. A dump written through `_real_escape()` would store permalink structures as `{64 hex}postname{64 hex}`. Import still restores that pattern with `preg_replace('/\{[a-f0-9]{64}\}/', '%', $sql)` so older archives remain replayable.

### Export exclusions

Directory names skipped anywhere under `wp-content/`:

- `node_modules`, `.git`, `.svn`, `.cache`, `cache`
- `uc-migrate`, `ai1wm-backups`, `all-in-one-wp-migration`

`uploads/uc-migrate/` is always skipped. The export checkbox **Exclude All-in-One WP Migration plugin folders** also skips any relative path containing `all-in-one-wp-migration`. CLI default matches the checkbox; pass `--include-aio` to keep those folders.

### CLI export

```bash
php wp-content/plugins/uc-migrate/bin/export-cli.php
php wp-content/plugins/uc-migrate/bin/export-cli.php --include-aio
```

The CLI script derives the WordPress root as four directories above `bin/`. On this LAMPP tree, PHP CLI must use `/var/lib/lampp/var/mysql.sock`; the script sets that when the socket exists. CLI still runs the same stepped job loop, without an HTTP gateway timeout.

## Import

`UC_Migrate_Import::run()` sequence:

1. Reject a missing, unreadable, empty, or non-zip path. An empty download can still open as a zip with zero entries.
2. Write `.maintenance` with an `uc-migrate` marker and refresh the timestamp during long work. WordPress ignores a maintenance file older than ten minutes. Shutdown always removes a marker this plugin wrote.
3. Block loopback `wp-cron` HTTP requests so cron cannot insert option rows while those tables are reloading.
4. Extract under `staging/import-YYYYMMDD-HHMMSS/`. Reject absolute paths and `../` zip-slip names. Require `database.sql`.
5. Replay SQL. Statements are split on `;` outside single-quoted strings, with backslash escapes. On MySQL error 1062 for an `INSERT`, retry as `REPLACE` so a concurrent request that inserted the same unique key does not abort the load.
6. Resolve the destination URL, pin `home` and `siteurl` immediately, and register a shutdown callback that writes those two options again.
7. Build the old-URL set from the form, the manifest, and `url_variants()`. Run database replacement, then force `home` and `siteurl` again.
8. If file restore is enabled, overlay archive `wp-content/` onto the live tree, then run file URL replacement.
9. Pin `home_url()` / `site_url()` to the new URL, delete `rewrite_rules`, flush permalinks, then rewrite `.htaccess` `RewriteBase` and the front-controller rule from the new URL path. Unpin the filters and force the two options again.
10. Delete `uc_migrate_export_job` so a source-site job with foreign filesystem paths cannot resume on the destination.
11. Copy `compat/uc-migrate-compat.php` into `mu-plugins/`.
12. Issue a new auth cookie for the account that started the import. The dump replaced session tokens, so the browser cookie from before import is no longer valid. If the install path differs from `COOKIEPATH`, the same cookies are also set on that path.

`install_url()` uses the current scheme, `HTTP_HOST` (including port), and the path of `ABSPATH` relative to `DOCUMENT_ROOT`. It does not read `home` or `siteurl`, which still describe the source site until rewrite finishes. Fallback path comes from `SCRIPT_NAME` when the document-root comparison is unavailable.

`keep_request_port()` restores the request port when the New URL is `localhost` or `127.0.0.1` with no port and the browser host includes a port. Apache on this tree listens on `127.0.0.1:8080`. A rewrite onto port 80 would produce a site that does not answer.

### Paths skipped on file restore

- `uploads/uc-migrate/**`
- `plugins/uc-migrate/**` so the destination keeps the plugin that is performing the import
- `mu-plugins/uc-migrate-compat.php`
- drop-ins `object-cache.php`, `advanced-cache.php`, `db.php` (a live Memcached object cache takes this PHP down on the next request)
- `.git` files and directories

Restore uses `copy()`. If the destination file exists and is not writable, but the directory is writable, the old file is unlinked and copied again.

## URL rewrite

Replacement is serialized-safe. A cell that `unserialize()`s is walked recursively and serialized again so string length prefixes stay correct. A cell that looks like a JSON object or array is decoded, walked, and re-encoded with `wp_json_encode()`. Other strings use the tokenized replacer.

The replacer:

1. Holds the destination URL aside under a NUL token, including the JSON slash-escaped form `http:\/\/host\/path`. `http://localhost/uc.co` is a prefix of `http://localhost/uc.com`; protecting the destination first prevents a later search from turning `uc.com` into `uc.comm`.
2. Builds search/replace pairs for each old URL and its slash-escaped form.
3. Sorts pairs by search length descending so `https://` wins over `http://`, and a URL with a path wins over the same host without that path.
4. Replaces each remaining search with a unique token, then writes the destination (or its escaped form) back.

Searches equal to the destination are dropped. Other searches that are prefixes of the destination are kept, because a move from `/uc.co` to `/uc.com` needs the shorter host+path form, while destination text itself is protected.

### Variant expansion

For each old URL the importer adds:

- `http` and `https`
- `www.` and bare host
- `localhost` and `127.0.0.1` as aliases of each other
- the request port when the old URL has one
- the same local host without a port, so a dump that stored `http://localhost/uc.com` still matches a site that now uses `:8080`
- protocol-relative `//host/path`

Ports are kept on the authority. Dropping `:8080` made scheme and alias variants miss the URLs this install actually stores.

### Database scope

Every `BASE TABLE` in the current database is scanned. String columns (`char`, `varchar`, `*text`, `json`) are rewritten. Primary keys, including composite keys, identify the row for `UPDATE`. Columns named `user_pass`, `user_activation_key`, `url_hash`, or ending in `_hash` are left unchanged.

This includes plugin tables such as `wp_aioseo_posts` and `wp_aioseo_blc_links`. A core-only scan left Open Graph image URLs on the source host after `home` and `siteurl` had already moved.

After the scan, `home` and `siteurl` are written with a direct `UPDATE`. `update_option()` can no-op when the options cache filled at the start of the request already equals the destination, which would leave the imported source URL in the table.

### File scope

After `wp-content/` is restored, text files under `WP_CONTENT_DIR` are rewritten with the same search list. Extensions: `php`, `js`, `css`, `html`, `htm`, `json`, `txt`, `svg`, `xml`, `md`, `scss`, `map`. Files larger than 8 MiB are skipped. Directories skipped: `.git`, `node_modules`, `uc-migrate`, `cache`, `upgrade`, `ai1wm-backups`.

Bare hostnames and email addresses are not search strings. `information@untouchedcocktails.com` stays an email. A theme header `Theme URI: untouchedcocktails.com` is not rewritten unless it is a full URL that appears in the search list.

## Page Optimize compatibility

Page Optimize concatenates CSS and JS. Two of its assumptions break a subdirectory install such as `http://localhost:8080/uc.com`:

1. It intercepts concat requests only when `REQUEST_URI` starts with `/_static/`. This site requests `/uc.com/_static/??…`. WordPress then 301s the URL, the second `?` is lost, and the bundle 404s. Login and wp-admin CSS are served almost entirely through that bundle.
2. For a single leftover stylesheet it prints `site_url() + parse_url(src, PHP_URL_PATH)`. `site_url()` already contains `/uc.com`, and the path is already `/uc.com/wp-content/...`, so the href becomes `/uc.com/uc.com/wp-content/...`.

UC Migrate works around both, and leaves Page Optimize active.

On every `plugins_loaded`, and on activation and import, the plugin copies `compat/uc-migrate-compat.php` to `mu-plugins/uc-migrate-compat.php`. Must-use plugins load before regular plugins, which is required because Page Optimize’s `/_static/` check runs while `page-optimize.php` is included.

The must-use loader:

- Detects `/_static/` anywhere in `REQUEST_URI`
- Rewrites `REQUEST_URI` to start at `/_static/` and keeps the original query, including `??`
- Defines Page Optimize service constants and the helper functions `service.php` needs before `page-optimize.php` has defined them
- On a subdirectory install, prefixes concat paths that exist under `ABSPATH` but omit the site folder. Login bundles mix `/wp-admin/css/login.min.css` with `/uc.com/wp-content/...`. Page Optimize path mapping only accepts URIs under the site path, so the core paths are rewritten to `/uc.com/wp-admin/...` and the payload is re-signed when it carried a signature
- Loads `service.php` with `global $page_optimize_types`, because requiring that file from inside a function would otherwise hide the MIME map from the concat builder

`style_loader_tag`, `script_loader_tag`, and `page_optimize_style_loader_tag` strip a doubled site path from generated tags. Root installs skip the prefix rewrite and the undouble filter, because the site path is empty.

`.htaccess` is not given a `/_static/` rewrite. The must-use loader handles the request in PHP after WordPress has started, which is early enough to run before canonical redirect.

## Chunked upload

Browser uploads are sliced at `UC_MIGRATE_CHUNK_SIZE` (4 MiB) so `post_max_size` does not have to hold the whole archive. Each chunk is appended to `chunks/{upload_id}.part`. The last chunk renames the part file to `exports/upload-YYYYMMDD-HHMMSS-{filename}.zip`. `admin.js` then posts that filename to `uc_migrate_import_uploaded`.

`wp_localize_script()` casts scalars to strings. A string chunk size concatenates on the second slice (`4194304` + `4194304`) and posts the rest of the zip at once. The admin screen therefore also prints `ucMigrate.chunkSize = 4194304` as an integer assignment.

Chunk AJAX actions: `uc_migrate_chunk_upload`, `uc_migrate_chunk_status`. Export AJAX actions: `uc_migrate_export_start`, `uc_migrate_export_step`, `uc_migrate_export_status`, `uc_migrate_export_cancel`. All require `manage_options` and the matching nonce (`uc_migrate_chunk` or `uc_migrate_export`).

## Capability and request flow

| Entry | Auth |
| --- | --- |
| Admin page | `manage_options` |
| `admin-post` import, download, delete | `manage_options` + action nonce |
| Export and chunk AJAX | `manage_options` + AJAX nonce |

Import from path uses nonce `uc_migrate_import_path`. Import after upload uses `uc_migrate_import_uploaded`.

## Smoke test

```bash
php wp-content/plugins/uc-migrate/bin/smoke-test.php
```

The smoke test does not replace uploads. It checks plugin load, serialized replacement, SQL dump, a SQL-only zip round trip, SQL re-import of that dump, and chunk assembly. The script resolves the WordPress root the same way as `export-cli.php`.

## Operational notes

- Export and import raise `memory_limit` to 512M and clear the time limit.
- Concurrent front-end requests during import see `.maintenance`.
- After import, hard-refresh the browser. Page Optimize concat URLs change with file mtimes.
- A destination that already has this plugin should keep it: restore skips `plugins/uc-migrate/`.
- Installing the plugin zip on a new host is enough to receive the must-use loader on activation. Until that copy exists, a subdirectory import can still finish with Page Optimize bundles returning 404.
- Table prefixes must match. The dump writes the source prefix; the destination `$table_prefix` has to be the same or WordPress will not see the imported tables.
