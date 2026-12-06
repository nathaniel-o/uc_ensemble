# UC Words

Admin-only word tools for Untouched Cocktails SEO: site word clouds/counts and Jargon File lookups.

| | |
|---|---|
| Version | 0.1.1 |
| Requires | WordPress 6.0+, PHP 8.0+ |
| Capability | `manage_options` |
| License | GPL-2.0-or-later |

No public shortcodes or `nopriv` AJAX — wp-admin login only.

## Features

### Cloud
- Count words from a URL or readable server file path
- Optional same-host crawl (sitemap first, then link crawl; default max **200** pages)
- CSS word-frequency viz in the result panel
- PNG word cloud via the Python CLI when configured (`equal-size`, width, height)

### Define
- Look up a term in the Jargon File (local path, uploads cache, or download latest dump)

### Settings
- Paths to `python3`, `uc-words.py`, and `jargon.txt`
- Toggle prefer-Python vs PHP fallback
- Default max pages for crawls

## Python parity

PHP fallback mirrors `~/Desktop/the_Study/uc_words`:

- `wordcloud.STOPWORDS` and tokenize rules (`[A-Za-z0-9']+`)
- Crawl skip suffixes / path parts, delay, depth
- `DEFAULT_MAX_PAGES = 200`

Prefer the Python bridge for PNG clouds (`wordcloud` package). Counts work with either engine.

Default script / jargon paths on activate:

- `/home/nathaniel/Desktop/the_Study/uc-words.py`
- `/home/nathaniel/Desktop/the_Study/jargon.txt`

## Installation

1. Copy `uc-words/` into `wp-content/plugins/`
2. Activate under **Plugins**
3. Open **UC Words** in the admin menu
4. Under **Settings**, confirm Python paths if you want PNG output

Installed on the local LAMPP `uc.co` tree; copy elsewhere when ready.

## Layout

```
uc-words/
├── uc-words.php
├── README.md
├── assets/admin.css
└── includes/
    ├── class-uc-words-admin.php   # wp-admin UI + handlers
    ├── class-uc-words-cloud.php   # PHP crawl / counts fallback
    ├── class-uc-words-define.php  # Jargon File lookup
    └── class-uc-words-runner.php  # Prefer Python CLI, else PHP
```

## Changelog

### 0.1.1
- Align defaults and PHP fallback with `uc_words` Python package (max pages 200, wordcloud STOPWORDS, skip suffixes, PNG size flags)
- Convert docs to `README.md`

### 0.1.0
- Initial admin Cloud / Define / Settings UI with Python bridge
