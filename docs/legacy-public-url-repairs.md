# Historical product URL repairs (2026-12-02)

The old domain preserves paths when redirecting to TechTires. Historical numeric
paths such as `tovar-137.html` do not identify the same database ID in the current
catalog. The saved source metadata identifies that page as the 6.50-10 IST STD
tire, now published at `shina-6-50-10-ist-std-bez-burta`.

`resources/repairs/legacy-public-urls.json` contains reviewed 301 mappings for
57 historical paths, plus extensionless numeric variants (86 rules). Supporting
names, titles and matching decisions are in `legacy-public-url-evidence.json`.
Targets were checked against HTTP 200 pages in the live sitemap, except eight
visible disk aliases whose routing defect is corrected in this change.

The registered-alias route previously excluded underscores. Consequently eight
visible disk cards in the live sitemap returned 404 despite existing aliases.
Allowing underscores fixes these canonical pages without renaming the products.

The new canonicalizer runs before the optional imported redirect map, preserves
query strings, and handles case and slash variants. Reviewed mappings run before
database initialization, so redirect-only requests do not consume the hosting
account's hourly MySQL connection allowance. For other `.html` product
paths it redirects only when the exact extensionless alias belongs to a visible
product and matches its registered URL. It never interprets a historical number
as a current product ID. Filter URLs retain their dedicated canonicalizer.

The audit checked every live sitemap URL: 8,181 returned 200 and eight disk
routes returned 404. The downloaded sitemap exactly matched the tracked
`public/sitemap.xml`, so no sitemap regeneration or database mutation is needed.
The audit also obtained non-server-error responses for 3,212 historical paths.
Further crawling stopped when the host began returning 500, including on the
home page; those responses must be retried rather than treated as missing pages.

Known old pages without a verified published equivalent retain 404. In
particular, unpublished content or different tire sizes, brands and white/black
variants are not substituted to conceal missing pages.

`php bin/audit_public_urls.php [report-directory]` resumes the public audit from
JSONL responses, reuses a session, limits requests to fewer than one per second,
and stops on the first transport or server error. It checks both supplied old
and current sitemaps and then the internal page links found in current pages.
Its old sitemap input is the historical snapshot at
`tmp/armour-shina-sitemap.xml`. Reports stay in the ignored `tmp/reports` directory.

The HTML sitemap, all nine XML feed templates and the generated PDF price list
now use registered canonical aliases instead of generating `/category/` and
`/product/` links. Existing prefixed links redirect only when their corresponding
visible category or product is registered. Published articles/news with historical
`.html` paths resolve to their registered section; hidden content stays unavailable.

Validation: all 60 PHP test scripts passed, including rendered sitemap/feed URLs,
map safety, historical ID
identity, case/slash variants, underscore routing, and preserving unknown 404s.
All 86 redirect rules subsequently passed live `301 -> 200` and canonical checks.
Four transient 500 responses during deployment passed targeted retries.

A server-side comparison checked 17,681 supplied historical/internal paths using
one database connection: 7,994 registered pages, 8,050 redirects to registered
pages, and 1,637 paths without a registered public page. No broken redirect
targets remained. This registry comparison is distinct from HTTP crawling.
The only missing internal editorial link, to the absent HNS article, is unwrapped
at rendering time while preserving its text, nested markup, and HTML lists.

An authorized, read-only database probe identified the outage as MySQL error
1226, `max_connections_per_hour`. The temporary authenticated probe was removed
immediately. The first audit's concurrency exhausted that hosting limit;
subsequent audits use a single request with a 1.5-second delay and stop on 5xx.
