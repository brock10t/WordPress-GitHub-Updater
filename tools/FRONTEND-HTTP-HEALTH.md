# Native frontend/theme HTTP health — 2026-12-13

This follow-up extends ordinary single-site real HTTP health checks through WordPress's native front-page query and classic theme rendering. It changes test tooling and verification records only. Shipped PHP, public documents and the frozen v1.0.0 candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-frontend-health-new-run \
  --frontend-health-only --php 8.2 8.5
```

The existing container-only single-site fixture accepts `--frontend`. It creates a private classic theme, explicitly registers its new theme root, activates it through `switch_theme`, and publishes a distinctive post through `wp_insert_post`. Theme selection and front-page options join the canonical SQL preference snapshot; all theme file hashes must remain unchanged. Original core options and host installations are preserved through the existing owned-prefix/source-snapshot checks.

The private HTTP listener defines `WP_USE_THEMES` and, after bootstrap, calls the actual core `wp-blog-header.php`. Core runs `wp()`, selects the index template through its native template loader, and executes the real theme. The template calls `get_header`, `wp_head`, the post loop/title/content, `get_footer` and `wp_footer`. Healthy responses must contain the fixture header, published title/content, footer and completion marker. HTTP shutdown evidence independently records the native `wp` action, selected template, template entry, post rendering and template completion.

Existing updated-plugin fatal and refused-connection cases remain required. A new template-fatal case throws an actual uncaught PHP exception after header/post rendering and before the footer. The native automatic updater must see core's real fatal scrape result, restore the exact managed-plugin baseline, preserve active/theme/automatic/registry choices and complete lease/backup/maintenance/temp cleanup. A fresh worker verifies restored code; a retry with the listener-only fault disabled must render the complete page and install the exact target. Theme and package bytes stay unchanged while the fault is enabled.

This distinguishes early plugin failure (no query/template), late template failure (query and post rendered, no completion), refused transport (no HTTP process), and full successful rendering. Every attempt still checks automatic opt-out before opt-in, real cross-process SQL scrape-nonce validation, protected backup/maintenance and both advisory leases during HTTP, deferred lease ownership, full installed/rollback file inventories and fresh PHP execution. Twenty named phases per pair must complete; exit status alone cannot pass the audit.

The theme is a minimal private classic theme, not a representative collection of third-party or block themes. Actual WordPress server-side page rendering is tested; browser interaction/accessibility, Multisite frontend rendering, production DNS/TLS/proxy/web-server behavior, complete scheduled cron/email, public/historical self baselines and deployment/cache/router/concurrency/crash/failover remain separate gaps. Metadata/download HTTP is mocked, health HTTP is real loopback, mail is blocked and cron/preference writes remain guarded before bootstrap. Licensing and overall release-readiness gates remain open.

Audit `/tmp/10t-frontend-http-20261213-second/report.json` passed10 top-level results/all80 phase markers on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. It covers28 native health attempts:16 complete page renders, four early plugin fatals, four late template fatals and four refused connections. All12 failures restored exact baseline files and recovered successfully;28 fresh workers checked target/restored code. Each pair retains six structured HTTP records and one actual transport-error record. Shared bootstrap-only regression `/tmp/10t-frontend-http-bootstrap-control-20261213/report.json` passed5 results/all30 phases on PHP8.2/both cores. Both audits report complete cleanup, independently confirmed by empty labeled container/network inventories.

The first attempt `/tmp/10t-frontend-http-20261213-first` failed during theme setup: the private theme directory was created after bootstrap, so core's theme-directory list was uninitialized when switch_theme ran. Explicit native register_theme_directory fixed the fixture setup. The failed aggregate is not counted as passed; cleanup completed. No production code or validation gate changed.

Healthy PHP8.5/WP6.6 records report nonfatal E_DEPRECATED (8192) while completing the query, post and footer; core's native scraper treats this as nonfatal and the update succeeds. Its origin was not retained. This is not a warning/deprecation-free audit or an upstream deprecation fix. Other tested pairs recorded no last error in their healthy HTTP evidence.

Both successful builds match frozen candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads/53 shipped PHP security-and-standards hashes are unchanged. Five fixture files match the tested input exactly. PHP lint, Python AST/help/invalid combined-and-old-PHP guards, diff and local-planning exclusion checks passed. Unchanged standalone/Multisite/security suites were not repeated for this test-only change. Source/candidate-sidecar readiness now records269 top-level results; publication_allowed remains false and licensing remains pending. No external test bump, commit, tag or publication occurred.
