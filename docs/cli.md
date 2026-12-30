# Command line reference

Outside a project run `trunk new ...` (after `composer global require trunkphp/framework`); inside one, `php vendor/bin/trunk <command>`. `trunk help <command>` shows usage; `-v` shows technical details of a failure. Which commands exist depends on the capabilities enabled (and `console` must be enabled for those a package adds).

## Project

| Command | Does |
| --- | --- |
| `new <name> [--type=api\|web\|self-contained\|cli\|worker\|pipeline] [--repository=<path>] [--force]` | Create a project |
| `serve [--host=127.0.0.1] [--port=8006]` | PHP development server with `APP_ENV=local` (port also from `APP_PORT`) |
| `doctor` | Health check: PHP, extensions, Composer packages each capability needs, config, `.env`, build freshness, log directory, module order, permissions, third-party capabilities, and (by booting the real application) whether a capability's own tables actually exist |
| `build` | Validate and compile for production into `build/` |
| `route:list` | Every route, handler, how arguments bind, and middleware |
| `test [-- phpunit args]` | Run the project's PHPUnit tests |

## Capabilities

| Command | Does |
| --- | --- |
| `package:list` | What exists and what this app uses |
| `package:install <id \| vendor/name[:constraint]>` | Enable a capability (installing its Composer packages first), or `composer require` a package that provides one |
| `package:remove <id> [--purge]` | Disable a capability (refused while another needs it) |
| `package:sync` | Add or remove integration modules (e.g. `cache:clear` appears when cache and console are both enabled) |

`trunk --version` prints the installed Composer version (`0.2.1`, or `dev-main` on a branch). If one of your application's commands cannot be built, `trunk list` and `trunk <unknown>` still work and print a note naming it and the reason; only that command is unavailable.

## Generators (never overwrite)

`make:controller`, `make:middleware`, `make:service`, `make:command`, `make:module`, `make:test`, `make:entity` (orm), `make:factory` (orm, needs `fakerphp/faker`), `make:migration` (database), `make:job` (queue), `make:pipeline` (pipeline), `make:request` (validation). Each prints where to register or use the result.

## Database, ORM, cache

`migrate`, `migrate:status`, `migrate:rollback [--step=N]`, `migrate:fresh` (never in production), `orm:validate`, `db:seed [--force]` (runs `database/seeders/DatabaseSeeder.php`; never in production without `--force`), `cache:clear`.

## Queue

`queue:table`, `queue:work [--queue=a,b] [--once] [--stop-when-empty] [--max-jobs=N] [--max-time=S] [--memory=MB]`, `queue:failed`, `queue:retry <id|all>`, `queue:flush`.

## Schedule

`schedule:run` (run every task due this minute; one crontab line), `schedule:list` (every task, its frequency, its next run).

## Pipeline

`make:pipeline`, `pipeline:table`, `pipeline:run <Name>`, `pipeline:status [run-id]`, `pipeline:resume <run-id>`.

## Auth

`auth:table [--users] [--links]` (`--links`: only the one-time-link table, for a project from before password reset and email verification), `auth:token <user-id> <name> [--abilities=a,b] [--ttl=seconds]`, `auth:prune`.

`rate-limit:table`, `rate-limit:prune`.

## Mail

`mail:test <address>`: send one short email through `MAIL_DSN` to check the setup (see [Mail](mail.md)).

## OpenAPI

`openapi [file]`: write the OpenAPI document of your routes (see [OpenAPI](openapi.md)).

## Your own commands

```php
final readonly class CreateUser implements Command
{
    public function __construct(private Connection $db, private PasswordHasher $hasher) {}   // injected

    public function definition(): CommandDefinition
    {
        return new CommandDefinition('user:create', 'Create a user', ['name' => 'Display name', 'email' => 'Email'], requiredArguments: 2);
    }

    public function handle(CommandInput $input, CommandOutput $output): int
    {
        // $input->argument(0), $input->option('x'), $input->flag('y'); $output->success(), line(), table(), warning()...
        return 0;
    }
}
// AppModule implements CommandProvider:  $commands->add(CreateUser::class);
```

Exit code 0 is success. Throw `CommandFailedException` for a user-facing failure (message shown, exit 1) and `UsageException` for wrong arguments.
