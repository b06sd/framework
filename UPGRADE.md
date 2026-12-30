# Upgrade notes

Public API changes are listed here (see `docs/API.md` for what counts as public). Newest first.

## 0.2.1

* `TestClient` now sends the query string of a URL. A test that wrote `get('/orders?status=open')` was testing the unfiltered page; if it fails now, look at what it asserts.
* `RequestClasses::in()` skips what is around an inner `Requests` folder, so a filter for a module named `Requests` can go. Classes placed directly in an outer `Requests` folder that also has an inner one are no longer listed.
* `UserError` has a new last argument, `retryAfter`, and accepts 503; `ErrorCode` has a new case, `ServiceUnavailable`: code that `match`es over every case needs an arm for it.

## 0.2.0

* To upgrade, change the constraint: `composer require trunkphp/framework:^0.2 -W`, then run `trunk build`. A `^0.1` constraint stays on 0.1.x.
* **Development now refuses request classes production would not know.** If `RequestValidator::validate()` or `Validator` suddenly throws `X is not a request class` locally, that endpoint would have been a 500 in production. Classes in `app/Requests`, and those named by `#[Body]`/`#[Query]`, are unaffected. For the others, replace the `glob` loop in your `config/validation.php` with `'requests' => RequestClasses::in($runtime->basePath . '/app', 'App')` (`use Trunk\Validation\RequestClasses;`), which finds every folder named `Requests`, or keep listing them by hand.
* **A 4xx no longer logs its trace at `notice`.** The record has `reason` instead of `exception`; the trace is a `debug` record with the same `requestId`. Adjust log queries or alerts that read `exception` on client errors.
* New public types `Trunk\Error\UserError` and `Trunk\Validation\RequestClasses`; new methods `Blueprint::renameColumn()`, `Schema::hasIndex()`, `TestClient::actingAs()` and `actingWithToken()`; `#[From]` takes an optional `strict`, and its `source` is optional and nullable. A migration's closures are called with the connection as a second argument. Additive.
* `trunkphp/testing` now requires `trunkphp/auth`. Outside `production`, `TestApp` replaces the default password hasher with a cheap one; a `PasswordHasher` your project binds is kept.
* Internal: `Trunk\Validation\Plans` has a new method, `assertListed()`.
* New capability **`api-tokens`** (`packages/api-tokens`, `Trunk\ApiTokens`): public type `ApiTokensModule`. It needs `auth` and `mvc`. Enable it with `trunk package:install api-tokens`. New method `Auth::confirmPassword()` (additive). `Capability` has a new constructor argument, `views` (last, optional).
* New capability **`jwt`** (in `packages/auth`, `Trunk\Auth\Jwt`): public types `JwtModule`, `JwtVerifier`, `JwtUserResolver`, `Claims`, `InvalidJwt` and `Trunk\Auth\Http\RequireJwt`; new method `Auth::claims()`. Enable it with `trunk package:install jwt`, then set `JWT_ISSUER` and `JWT_AUDIENCE`. Nothing changes for an existing project until it does.
* New capability **`openapi`** (`packages/openapi`, `Trunk\OpenApi`): public types `OpenApi`, `OpenApiModule`, `Attribute\Returns` and `Exception\OpenApiException`. It needs `validation`. Enable it with `trunk package:install openapi`. Nothing changes for an existing project until it does.
* New attributes `Trunk\Router\Attribute\Body` and `Query`, and a new interface `Trunk\Http\Routing\InputBinder` (implemented by `RequestValidator`). `ArgumentKind` has two new cases, `Body` and `Query`: code that `match`es over every case needs arms for them. `trunkphp/validation` now requires `trunkphp/router`. Additive otherwise; `RequestValidator::validate()` is unchanged. Run `trunk build` again.

## 0.1.6

* Every package now requires `php: >=8.4.27 <8.5 || >=8.5.12 <9.0`. Update PHP (CLI and the FPM/Apache runtime) before running `composer update`, and update the `php` constraint in your project's `composer.json` to match. No API changes.

## 0.1.5

* New capability **`pdf`** (`packages/pdf`, `Trunk\Pdf`): public types `Pdf`, `PdfModule` and `Exception\PdfException`. Enable it with `trunk package:install pdf`. Nothing changes for an existing project until it does.
* New `MapBuilder::key()` for composite primary keys; `Repository::find()` / `findOrFail()` also take an array (the key by property). `Change::$id` is `int|string|array` (an array for a composite key). Additive for existing maps; run `trunk build` again so build/orm.php carries the new key data.
* New public types `Trunk\Orm\UnitOfWork\ChangeListener`, `Changes`, `Change` and `ChangeKind`, and a new container tag `orm.change_listener`. Additive. `EntityManager::__construct()` (internal) takes the listeners before the clock.
* New capability **`storage`** (`packages/storage`, `Trunk\Storage`): public types `Storage`, `StorageModule` and `Exception\StorageException`; disks are Flysystem's own `League\Flysystem\FilesystemOperator`. Enable it with `trunk package:install storage`. New method `ResponseBuilder::download()` (additive).
* **Breaking for custom user providers:** `Trunk\Auth\User\UserProvider` has three new methods: `changePassword(Authenticatable $user, string $hash, string $sessionVersion): void` (store both in one write), `markEmailVerified(Authenticatable $user, string $address, int $at): bool` (only while `$address` is still the user's) and `emailVerified(Authenticatable $user): bool`. The built-in `DatabaseUserProvider` has them; a provider of your own must add them.
* New public types `Trunk\Auth\Password\PasswordReset`, `Trunk\Auth\Verification\EmailVerification` and `Trunk\Auth\Http\RequireVerifiedEmail`; new config keys `auth.users.verified_at`, `auth.verify_path` and `auth.links.*` (all optional, with defaults). Existing projects: run `trunk auth:table --links && trunk migrate` to add the one-time-link table and the `email_verified_at` column; until then `trunk doctor` reports the missing table. Nothing else changes until you use the new services.
* New capability **`mail`** (`packages/mail`, `Trunk\Mail`): public types `Mailer`, `MailModule` and `Exception\MailException`; messages are Symfony's own `Symfony\Component\Mime\Email`. Enable it with `trunk package:install mail`. Nothing changes for an existing project until it does.
* `Trunk\Orm\Mapping\Type` has a new case, `Decimal`. Code that `match`es over every case of `Type` needs an arm for it (a `match` without one now throws `UnhandledMatchError` for decimal columns). New: `MapBuilder::decimal()`, `ColumnSpec::$scale` (optional constructor argument), `StaleEntity::lockedTooLate()`, `QueryBuilder::lockForUpdate()` and `Query::lockForUpdate()`. Additive otherwise. A build made by an earlier version (`build/orm.php`) keeps loading; run `trunk build` again to use decimals.
* `Trunk\Database\Query\QueryState` (internal) gained `$lockForUpdate`, and `Grammar` (internal) a `compileLockForUpdate()` hook.
## 0.1.4

* New capability **`pipeline`** (`packages/pipeline`, `Trunk\Pipeline`): see `docs/API.md` for its public types (`Pipeline`, `PipelineBuilder`, `Source`, `Stage`, `Sink`, and the built-in `Source\{CsvSource,ArraySource,ApiSource}`/`Sink\{ArraySink,DatabaseSink,ApiSink}`). Enable it with `trunk package:install pipeline`; it needs the `queue` capability. Nothing changes for an existing project until it does.
* New `trunk new --type=pipeline` project profile for an application that's just pipelines. Additive; existing project types are unaffected.
* New public type `Trunk\Lifecycle\UnitOfWorkDiscarded` (extends `LogicException`), thrown by a `LifecycleAware::reset()` that had to throw away the work a request or job did. The database's `TransactionGuard` now throws it instead of a plain `LogicException` (code catching `LogicException` is unaffected), and the HTTP kernel turns a `2xx`/`3xx` into a `500` when it happens.
* New public type `Trunk\Logging\Logs` (loggers by category) and a new optional `levels` entry in `config/logging.php`. A project whose `config/logging.php` predates this has no `levels` and logs exactly as before; add `'levels' => []` to use it. `category` is now a reserved log field: a context key named `category` is written as `category_`.
* `HttpException::methodNotAllowed()` takes an optional second argument, the message for the log (default unchanged). Additive.
* Internal, for anyone who wrote their own: the emitter's `Trunk\Http\Emitter\Sapi` interface gained `flush()` (`write()` no longer has to flush) and `bodyPassesThrough()` (return false when your runtime compresses or rewrites output, so no `Content-Length` is added). `LifecycleManager::cleanup()` now returns the list of failed resets instead of their count.

## 0.1.3

* New public types `Trunk\Doctor\DoctorCheck` (interface) and `Trunk\Doctor\DoctorFinding` (class), and a new container tag `trunk.doctor_check`. `trunk doctor` boots the real application and runs every tagged check, alongside its existing file/config checks. Additive; nothing to change in an existing project.
* New public types `Trunk\Http\Security\Cors` and `Trunk\Http\Middleware\CorsMiddleware`, and a new `cors` block in `config/http.php`. `HttpModule` now also implements `MiddlewareProvider` and registers `CorsMiddleware` as global middleware, unconditionally; it is a no-op unless `cors.enabled` is set. Additive; nothing to change in an existing project.
* New capability **`rate-limit`** (`packages/ratelimit`, `Trunk\RateLimit`): see `docs/API.md` for its public types (`RateLimiter`, `RateLimitMiddleware`). Enable it with `trunk package:install rate-limit`; it needs the `database` capability. Nothing changes for an existing project until it does.
* New public types `Trunk\Testing\TestApp`, `Trunk\Testing\TestClient` and `Trunk\Testing\TestResponse` (`packages/testing`), bundled with `trunkphp/framework` like every other package — not a capability, nothing in `trunk.php`. Additive; nothing to change in an existing project.
* New commands `trunk make:factory` and `trunk db:seed` (orm). The `orm` capability's `directories` now also lists `app/Factories` and `database/seeders`; an existing project can create these itself, or run `trunk package:install orm` again (it never overwrites). Additive; nothing to change in an existing project.
* New capability **`schedule`** (`trunkphp/schedule`, `Trunk\Schedule`): see `docs/API.md` for its public types (`Scheduler`, `ScheduledTask`, `ScheduleModule`). Enable it with `trunk package:install schedule`; it needs `queue`. Nothing changes for an existing project until it does.

## 0.1.2

* `trunk make:entity Name` now writes `app/Entities/Name.php` (namespace `App\Entities`) and `app/Orm/NameMap.php` instead of both into `app/Orm`. Nothing to do for existing projects: maps are still discovered as `app/Orm/*Map.php` and a map names its entity by class, so entities that stay in `app/Orm` keep working. Move them if you want the new layout: change the entity's namespace and add `use App\Entities\Name;` to the map.
* `Trunk\Orm\Exception\InvalidFilter` and `UnknownProperty` now implement `PublicError`: a request filter or sort the entity map rejects is a `400` (code `BAD_REQUEST`, generic message) instead of a 500. Code that caught them is unaffected. `UnknownProperty::__construct()` takes a second argument (`$fromRequest`, default `false`); create it with `UnknownProperty::for()`.
* `Trunk\Error\ValidationException` gained optional constructor arguments `$rules` and `$old`, `field()`, `first()`, `firstMessages()`, `rules()` and `old()`; `details()` adds `rules` only when rule codes are supplied.
* New public type `Trunk\Router\Definition\RouteFile`. Projects created earlier keep working; to get the typed loader replace `(require __DIR__ . '/../routes/web.php')($routes);` in `app/AppModule.php` with `RouteFile::load(__DIR__ . '/../routes/web.php')($routes);`.
* `Trunk\Console\ConsoleKernel::VERSION` is removed; use `Trunk\Console\Version::current()` (internal) or read Composer's installed version.
* New capability **`validation`** (`packages/validation`, `Trunk\Validation`): see `docs/API.md` for its public types. Enable it with `trunk package:install validation`; it needs `ext-mbstring`. Nothing changes for an existing project until it does.

* New public type `Trunk\Contracts\Clock` replaces `Trunk\Cache\Clock\Clock` and `Trunk\Queue\Worker\Clock` (both were internal). Code that bound its own clock for the cache or the queue should bind `Trunk\Contracts\Clock` instead; `Trunk\Support\SystemClock` is the default.
* **`trunk_tokens` has a new `user_version` column** and `AccessToken` a new `userVersion` property: a token now ends when its owner's `session_version` changes (a password change), exactly like a session. Regenerate the migration with `trunk auth:table` for a new project; a project that already ran the earlier migration needs `ALTER TABLE trunk_tokens ADD user_version VARCHAR(64) NOT NULL DEFAULT ''` and its old tokens re-issued (they no longer match).
* New auth setting `auth.throttle.max_new_sessions_per_ip` (default 60 per throttle window): one address can start only that many anonymous sessions; beyond it the request is a 429.
* New http setting `security_headers` in `config/http.php` and new types `Trunk\Http\Security\SecurityHeaders` and `Trunk\Http\Middleware\SecurityHeadersMiddleware`. Nothing changes for an existing project until it adds `'security_headers' => ['enabled' => true]`; `trunk new` projects have it on.
* New http setting `max_uri_bytes` (default 8192): a longer request target is a 414. `RequestLimits` has a new `maxUriBytes` argument (last).
* A response to a `HEAD` request no longer carries a body when sent through `HttpKernel::send()` / `run()` (RFC 9110). `ResponseEmitter::emit()` has a new optional `$withBody` argument.
* ORM: on PostgreSQL a NUL byte in a text value being saved is refused (it used to be silently cut off there), and request filters containing a NUL byte or invalid UTF-8 are rejected as `InvalidFilter` on PostgreSQL. An integer or text value that a database rejects as out of range in a filter is now `InvalidFilter` instead of a `QueryException`.
* New capability **`auth`** (`packages/auth`, `Trunk\Auth`): see `docs/API.md` for its public types. Enable it with `trunk package:install auth`.

* The `logging` capability now provides only the PSR-3 logger. The error pipeline, lifecycle reset and health checker moved to the new **`diagnostics`** capability (`Trunk\Foundation\Diagnostics\DiagnosticsModule`, which requires `logging`; `errors.php` moved with it). Projects created by `trunk new` already list both; for an existing project run `trunk package:install diagnostics`. The `health` and `queue` capabilities now require `diagnostics`.
* `Trunk\Foundation\Logging\LoggingModule` keeps its name; the classes it used to bind for errors and health are now bound by `DiagnosticsModule`.
