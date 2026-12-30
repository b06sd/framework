<?php

declare(strict_types=1);

namespace Trunk\Validation\Compiler;

use LogicException;
use Trunk\Compiler\Exception\CompilationException;
use Trunk\Foundation\Configuration;
use Trunk\Foundation\Manifest\ModuleManifest;
use Trunk\Router\Compiler\RouteArtifactWriter;
use Trunk\Router\Definition\ArgumentKind;
use Trunk\Router\Exception\RouteCompilationException;
use Trunk\Validation\Plan\Plan;
use Trunk\Validation\Source;

/**
 * Which request classes an application has: those in `validation.requests`, those named by `#[Body]`
 * and `#[Query]` handler parameters, and every class these refer to. The build compiles exactly this
 * list, and development mode refuses a class that is not on it, so the two cannot disagree.
 */
final readonly class RequestClassList
{
    public function __construct(private Configuration $configuration, private ModuleManifest $manifest) {}

    /**
     * @return array<class-string, Plan>
     *
     * @throws CompilationException
     */
    public function plans(): array
    {
        $configured = self::configured($this->configuration);
        $classes = [...$configured, ...$this->inputClasses()];

        try {
            return new PlanBuilder()->all($classes);
        } catch (CompilationException $e) {
            $hint = $this->misplaced($configured);

            throw $hint === null ? $e : new CompilationException([$hint, ...$e->errors]);
        }
    }

    /**
     * @return list<string>
     */
    public static function configured(Configuration $configuration): array
    {
        return $configuration->has('validation.requests')
            ? array_values(array_filter($configuration->array('validation.requests'), is_string(...)))
            : [];
    }

    public static function missing(string $class): LogicException
    {
        return new LogicException(\sprintf('%s is not a request class. List it in config/validation.php and run `trunk build`.', $class));
    }

    /**
     * A module named `Requests` looks like a folder of request classes to `RequestClasses::in()`. The
     * errors that follow are about its services and whatever these refer to, so say first where the
     * classes came from.
     *
     * @param list<string> $configured
     */
    private function misplaced(array $configured): ?string
    {
        foreach ($configured as $class) {
            if (preg_match('/^(.*\\\\Requests)\\\\.+\\\\/', $class, $match) !== 1) {
                continue;
            }

            try {
                new PlanBuilder()->plan($class);
            } catch (CompilationException) {
                return \sprintf('%s is listed as a request class because it is under a folder named Requests (%s). If that folder is a module, put its request classes in a Requests folder of their own inside it: then only those count.', $class, $match[1]);
            }
        }

        return null;
    }

    /**
     * The request classes named by `#[Body]` and `#[Query]` handler parameters. A class that says it is
     * read from somewhere else (`#[From]`) cannot be used both ways.
     *
     * @return list<class-string>
     *
     * @throws CompilationException
     */
    private function inputClasses(): array
    {
        try {
            $table = new RouteArtifactWriter()->compile($this->manifest);
        } catch (RouteCompilationException) {
            return [];   // the http build reports broken routes
        }

        $classes = [];
        $errors = [];
        $reader = new PlanBuilder();

        foreach ($table->routes as $route) {
            foreach ($route['args'] as $argument) {
                $query = $argument['kind'] === ArgumentKind::Query->value;

                if ((!$query && $argument['kind'] !== ArgumentKind::Body->value) || !class_exists($argument['type'])) {
                    continue;
                }

                $declared = $reader->plan($argument['type'])->source;

                if ($declared !== null && ($declared === Source::Query) !== $query) {
                    $errors[] = \sprintf('Route %s: %s is #[From(Source::%s)] but parameter $%s is #[%s]. Fix: remove #[From] or use #[%s].', $route['pattern'], $argument['type'], $declared->name, $argument['name'], $query ? 'Query' : 'Body', $query ? 'Body' : 'Query');
                }

                $classes[] = $argument['type'];
            }
        }

        if ($errors !== []) {
            throw new CompilationException($errors);
        }

        return array_values(array_unique($classes));
    }
}
