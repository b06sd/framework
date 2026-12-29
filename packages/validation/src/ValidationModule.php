<?php

declare(strict_types=1);

namespace Trunk\Validation;

use Psr\Container\ContainerInterface;
use Trunk\Compiler\Build\BuildContext;
use Trunk\Compiler\Build\BuildContribution;
use Trunk\Compiler\Exception\CompilationException;
use Trunk\Container\ContainerBuilder;
use Trunk\Container\Definition\Reference;
use Trunk\Contracts\BuildContributor;
use Trunk\Contracts\Module;
use Trunk\Foundation\Configuration;
use Trunk\Foundation\Runtime;
use Trunk\Http\Routing\InputBinder;
use Trunk\Http\Server\JsonBody;
use Trunk\Support\FileWriter;
use Trunk\Validation\Compiler\CodeGenerator;
use Trunk\Validation\Compiler\ConfiguredPlans;
use Trunk\Validation\Compiler\RequestClassList;
use Trunk\Validation\Http\RequestValidator;

/**
 * Registers `Validator` and `RequestValidator` (which also binds `#[Body]` and `#[Query]` handler
 * parameters). Request classes live in a `Requests` folder (listed in config/validation.php) or are named by
 * such a parameter. `trunk build` checks every one of them, reports mistakes as build errors, and
 * writes build/validation.php; production runs only that generated file.
 *
 * @api
 */
final class ValidationModule implements Module, BuildContributor
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->service(Plans::class, ConfiguredPlans::class, [new Reference(Configuration::class), new Reference(Runtime::class)]);
        $builder->service(Validator::class, Validator::class, [new Reference(Plans::class), new Reference(Configuration::class)]);
        $builder->service(RequestValidator::class, RequestValidator::class, [new Reference(Validator::class), new Reference(JsonBody::class), new Reference(Plans::class)]);
        $builder->alias(InputBinder::class, RequestValidator::class);
    }

    public function boot(ContainerInterface $container): void {}

    public function plan(BuildContext $context): BuildContribution
    {
        if ($context->configuration->has('validation.strict') && !\is_bool($context->configuration->get('validation.strict'))) {
            throw new CompilationException(['config/validation.php: strict must be true or false.']);
        }

        $plans = new RequestClassList($context->configuration, $context->manifest)->plans();
        $source = new CodeGenerator()->generate($plans);

        return new BuildContribution([], [static function (string $directory) use ($source): void {
            new FileWriter()->write($directory . '/validation.php', $source);
        }]);
    }
}
