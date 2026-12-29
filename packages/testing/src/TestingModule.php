<?php

declare(strict_types=1);

namespace Trunk\Testing;

use Psr\Container\ContainerInterface;
use Trunk\Auth\Password\PasswordHasher;
use Trunk\Compiler\Build\BuildContext;
use Trunk\Compiler\Build\BuildContribution;
use Trunk\Compiler\Exception\CompilationException;
use Trunk\Container\ContainerBuilder;
use Trunk\Contracts\BuildContributor;
use Trunk\Contracts\Module;

/**
 * What TestApp adds to a project that uses `auth`: a cheap password hasher, unless the project binds a
 * hasher of its own. Never list it in trunk.php; `trunk build` refuses it.
 *
 * @internal added by TestApp
 */
final class TestingModule implements Module, BuildContributor
{
    public function register(ContainerBuilder $builder): void
    {
        if (!$builder->has(PasswordHasher::class)) {
            $builder->bind(PasswordHasher::class, FastPasswordHasher::class);
        }
    }

    public function boot(ContainerInterface $container): void {}

    public function plan(BuildContext $context): BuildContribution
    {
        throw new CompilationException([self::class . ' is for tests only: it makes password hashes that are cheap to crack. Remove it from trunk.php; TestApp adds it by itself.']);
    }
}
