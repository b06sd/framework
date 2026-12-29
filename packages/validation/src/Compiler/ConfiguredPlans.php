<?php

declare(strict_types=1);

namespace Trunk\Validation\Compiler;

use LogicException;
use Trunk\Compiler\ArtifactLoader;
use Trunk\Foundation\Configuration;
use Trunk\Foundation\Manifest\ModuleManifest;
use Trunk\Foundation\Project\ProjectLoader;
use Trunk\Foundation\Runtime;
use Trunk\Validation\Plan\Plan;
use Trunk\Validation\Plans;

/**
 * Chooses explicitly from configuration, like the ORM: `validation.mode` is `development` (read the
 * classes) or `compiled` (load `validation.php` from the build directory). Development refuses a class
 * the build would not find, with production's message, so a forgotten one fails on the first try.
 */
final class ConfiguredPlans implements Plans
{
    private ?Plans $inner = null;

    /** @var array<string, true> classes known to be part of the build */
    private array $listed = [];

    public function __construct(private readonly Configuration $configuration, private readonly Runtime $runtime) {}

    public function plan(string $class): Plan
    {
        return $this->plans()->plan($class);
    }

    public function assertListed(string $class): void
    {
        $plans = $this->plans();

        if ($plans instanceof CompiledValidation) {
            $plans->assertListed($class);

            return;
        }

        $this->listed += array_fill_keys(RequestClassList::configured($this->configuration), true);

        if (isset($this->listed[$class])) {
            return;
        }

        // Not listed by name: it may still be a handler parameter or part of another request class. Only
        // then are the routes read, exactly as the build reads them.
        $modules = new ProjectLoader()->load($this->runtime->basePath)->modules;
        $this->listed += array_fill_keys(array_keys(new RequestClassList($this->configuration, new ModuleManifest($modules))->plans()), true);

        if (!isset($this->listed[$class])) {
            throw RequestClassList::missing($class);
        }
    }

    private function plans(): Plans
    {
        return $this->inner ??= match ($mode = $this->configuration->string('validation.mode')) {
            'compiled' => ArtifactLoader::load($this->configuration->string('validation.build') . '/validation.php', CompiledValidation::class, 'validation plans'),
            'development' => new ReflectionPlans(),
            default => throw new LogicException(\sprintf('validation.mode must be "development" or "compiled", "%s" given.', $mode)),
        };
    }
}
