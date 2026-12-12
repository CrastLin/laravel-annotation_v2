# Annotation integration tests (PHP edition)

Plain-CLI PHP integration tests for `crastlin/laravel-annotation_v2`. They talk to
an already-running HTTP server and require no Composer autoloading or Laravel
bootstrap — only `ext-curl`.

These scripts are the PHP port of the original Python test suite and emit
compatible JSON, so results remain directly comparable across languages.

## Requirements

- PHP with `ext-curl`
- A running Laravel test app with the annotation routes installed
  - php-fpm behind nginx, or
  - Laravel Octane + RoadRunner

## Scripts

| Script | Purpose |
| --- | --- |
| `annotation_http_suite.php` | Full HTTP case matrix (43 cases) covering inject, route, intercept and env behaviour. |
| `annotation_lock_race.php` | Staggered lock requests proving an expired owner cannot delete a newer lock (compare-and-delete). |
| `annotation_state_stress.php` | Concurrency checks for per-request state isolation (SingletonTrait, injected tokens, Context, Redis client identity). |

All scripts take the base URL as the first argument and a free-form mode label as
the second. The mode label is echoed into the JSON output only.

```sh
# Full HTTP suite — php-fpm (nginx container IP as seen from the PHP container)
php tests/annotation_http_suite.php http://172.17.0.8 fpm

# Full HTTP suite — Octane + RoadRunner
php tests/annotation_http_suite.php http://127.0.0.1:8001 octane

# Lock race (A at 0s, B at 1.2s, C at 2.05s)
php tests/annotation_lock_race.php http://172.17.0.8 fpm
php tests/annotation_lock_race.php http://127.0.0.1:8001 octane

# Request-isolation stress
php tests/annotation_state_stress.php http://172.17.0.8 fpm
php tests/annotation_state_stress.php http://127.0.0.1:8001 octane
```

> Note: `http://127.0.0.1:8091` is the host-mapped nginx port and is reachable
> from the host but not from inside the `php82` container. When running from
> inside that container, use the nginx container IP (`http://172.17.0.8`).

## Output

Each script prints a single pretty-printed JSON object to stdout. To persist it:

```sh
php tests/annotation_http_suite.php http://172.17.0.8 fpm > tests/results/result_fpm.json
```

`annotation_http_suite.php` includes `total` / `passed` / `failed` counters and a
`cases` array. `annotation_lock_race.php` reports a `verdict` of `PASS` when the
stale owner is rejected. `annotation_state_stress.php` reports a `result` of
`PASS` when no cross-request state leaks.

## Saved results

The `results/` directory contains verified outputs from both runtimes:

- `result_fpm.json` / `result_octane.json` — 43/43 passed each.
- `result_lock_race_fpm.json` / `result_lock_race_octane.json` — verdict `PASS` (A ok, B ok, C rejected with 503).
- `stress_fpm.json` / `stress_octane.json` — `PASS` (no singleton, token, Context or Redis-client leakage).
