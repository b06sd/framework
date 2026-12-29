<?php

declare(strict_types=1);

namespace Trunk\Validation;

use LogicException;
use Trunk\Validation\Plan\Plan;

/**
 * Where the engine finds the plan of a request class.
 */
interface Plans
{
    /**
     * @param class-string $class
     */
    public function plan(string $class): Plan;

    /**
     * Refuses a class that `trunk build` would not compile, so development fails where production would.
     *
     * @param class-string $class
     *
     * @throws LogicException
     */
    public function assertListed(string $class): void;
}
