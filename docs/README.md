# Trunk documentation

Trunk requires a patched PHP runtime: PHP 8.4.27+ or 8.5.12+ (or a later patched release). It is built around three ideas: **explicit** (constructor injection, no facades, no global helpers, no base classes), **compiled** (`trunk build` validates and precompiles the container, routes, views, ORM maps, job codecs and request plans, and production runs only that build), and **safe by default** (generic errors in production, strict input limits, secrets kept out of the build, layered defences in the auth and http packages).

Every example in these guides was run in a real project created with `trunk new` and installed with `composer install`, in development and in the compiled production mode.

## Start here

| If you want to... | Read |
| --- | --- |
| Install it and see a page in five minutes, then build a small real app | [Getting started](getting-started.md) |
| Understand modules, capabilities, the container and the build | [Concepts](concepts.md) |
| Look up a command | [Command line reference](cli.md) |
| Look up a setting | [Configuration reference](configuration.md) |
| Test your application, run Trunk's own tests, or try to break it | [Testing](testing.md) |
| Move a project to a new version | [Upgrade notes](../UPGRADE.md) |

## Guides

* [HTTP: routing, controllers, middleware, errors, limits, security headers](http.md)
* [Views: Tusk templates and the Responder](views.md)
* [Database: connections, query builder, schema, migrations](database.md)
* [ORM: entities, maps, repositories, the unit of work (and "where is the model?")](orm.md)
* [Queue: jobs and workers](queue.md)
* [Scheduling: fluent recurring jobs and commands, one crontab line](scheduling.md)
* [Pipelines: move data from one place to another, chunked and resumable](pipelines.md)
* [Validation: request classes, rules, 422 errors, forms](validation.md)
* [Auth: passwords, sessions, CSRF, tokens, throttling, policies](auth.md)
* [Rate limiting: a database-backed counter and a ready-made middleware](rate-limiting.md)
* [Storage: local disk, S3 and S3-compatible services, safe uploads and downloads](storage.md)
* [PDF: HTML to PDF for invoices and reports, locked down](pdf.md)
* [OpenAPI: a document of your API from the routes, Swagger UI in development](openapi.md)
* [Mail: SMTP and providers over Symfony Mailer, a file transport for development](mail.md)
* [Logging: structured records, request ids, levels per category, redaction](logging.md)
* [Deployment](deployment.md)
* [Troubleshooting](troubleshooting.md)

## Reference and background

* [Roadmap](ROADMAP.md) (where Trunk is, what's next)
* [Public API and compatibility policy](API.md) (the list of supported types)
* [Hardening report](HARDENING_REPORT.md) (what was attacked, found and fixed in http, mvc and orm, with measurements)
* [Architecture review](ARCHITECTURE_REVIEW.md) and [second pass](ARCHITECTURE_REVIEW_2.md)
* [UPGRADE](../UPGRADE.md) and [CHANGELOG](../CHANGELOG.md)

## Status

Version 0.2 (pre-release). Until 1.0 a minor release may change public API; every change is listed in `UPGRADE.md`. Not built yet: remember-me cookies, two-factor, signing in through OAuth/OIDC (accepting an identity provider's access tokens is built: the `jwt` capability), WebAuthn, session stores other than database, file and array.
