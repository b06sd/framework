<?php

declare(strict_types=1);

namespace Trunk\Validation\Compiler;

use Trunk\Validation\Plan\Plan;
use Trunk\Validation\Plans;

/**
 * What `build/validation.php` returns: every request class's plan, ready to run.
 */
final readonly class CompiledValidation implements Plans
{
    /**
     * @param array<class-string, Plan> $plans
     */
    public function __construct(private array $plans) {}

    public function plan(string $class): Plan
    {
        return $this->plans[$class] ?? throw RequestClassList::missing($class);
    }

    public function assertListed(string $class): void
    {
        $this->plan($class);
    }
}
