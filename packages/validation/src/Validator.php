<?php

declare(strict_types=1);

namespace Trunk\Validation;

use LogicException;
use Trunk\Error\ValidationException;
use Trunk\Foundation\Configuration;

/**
 * Turns raw input into a request object, or says exactly which fields are wrong.
 *
 *     $request = $validator->validate(RegisterRequest::class, $input);   // throws ValidationException
 *     $result  = $validator->check(RegisterRequest::class, $input);      // no exception
 *
 * The object is only ever built from valid input, so holding one means the rules passed.
 *
 * @api
 */
final readonly class Validator
{
    private bool $strict;

    /** @internal wired by the container, not part of the API */
    public function __construct(private Plans $plans, ?Configuration $configuration = null)
    {
        $this->strict = $configuration !== null && $configuration->has('validation.strict') && $configuration->bool('validation.strict');
    }

    /**
     * @template T of object
     *
     * @param class-string<T>         $class
     * @param array<array-key, mixed> $input
     *
     * @return T
     *
     * @throws ValidationException when the input is not valid
     * @throws LogicException       when `$class` is not one of the application's request classes
     */
    public function validate(string $class, array $input, Source $source = Source::Json): object
    {
        $this->plans->assertListed($class);

        return $this->validated($class, $input, $source);
    }

    /**
     * `validate()` for a class already known to be listed.
     *
     * @internal used by RequestValidator
     *
     * @template T of object
     *
     * @param class-string<T>         $class
     * @param array<array-key, mixed> $input
     *
     * @return T
     *
     * @throws ValidationException
     */
    public function validated(string $class, array $input, Source $source): object
    {
        $result = $this->run($class, $input, $source);

        if (!$result->isValid()) {
            throw new ValidationException($result->errors->lists(), rules: $result->errors->rules(), old: $result->old);
        }

        $value = $result->value();

        return $value instanceof $class ? $value : throw new LogicException('The validated value is not a ' . $class . '.');
    }

    /**
     * @param class-string            $class
     * @param array<array-key, mixed> $input
     *
     * @throws LogicException when `$class` is not one of the application's request classes
     */
    public function check(string $class, array $input, Source $source = Source::Json): ValidationResult
    {
        $this->plans->assertListed($class);

        return $this->run($class, $input, $source);
    }

    /**
     * @param class-string            $class
     * @param array<array-key, mixed> $input
     */
    private function run(string $class, array $input, Source $source): ValidationResult
    {
        return Engine::run($this->plans, $class, $input, $source, $this->strict);
    }
}
