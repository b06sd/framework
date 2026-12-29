<?php

declare(strict_types=1);

namespace Trunk\Tests\Unit\Validation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trunk\Foundation\Configuration;
use Trunk\OpenApi\Generator\SchemaBuilder;
use Trunk\Tests\Fixtures\Validation\Address;
use Trunk\Tests\Fixtures\Validation\LenientNote;
use Trunk\Tests\Fixtures\Validation\SearchRequest;
use Trunk\Tests\Fixtures\Validation\StrictOrder;
use Trunk\Validation\Compiler\CodeGenerator;
use Trunk\Validation\Compiler\CompiledValidation;
use Trunk\Validation\Compiler\PlanBuilder;
use Trunk\Validation\Compiler\ReflectionPlans;
use Trunk\Validation\Plans;
use Trunk\Validation\Source;
use Trunk\Validation\Validator;

/**
 * Unknown field names: ignored by default, a 422 that names them when a class or the project is strict.
 */
final class StrictInputTest extends TestCase
{
    /**
     * @return iterable<string, array{Plans}>
     */
    public static function plans(): iterable
    {
        yield 'development' => [new ReflectionPlans()];

        $file = sys_get_temp_dir() . '/trunk-strict-' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($file, new CodeGenerator()->generate(new PlanBuilder()->all([StrictOrder::class, SearchRequest::class])));
        $compiled = require $file;
        unlink($file);
        self::assertInstanceOf(CompiledValidation::class, $compiled);
        yield 'compiled' => [$compiled];
    }

    #[DataProvider('plans')]
    public function test_a_misspelled_field_is_named_with_the_field_it_was_meant_to_be(Plans $plans): void
    {
        // Arrange
        $validator = new Validator($plans);

        // Act
        $result = $validator->check(StrictOrder::class, ['type' => 'incident', 'priorty' => 'high', 'zzzzzz' => 1]);

        // Assert
        self::assertFalse($result->isValid());
        self::assertSame(['priorty' => 'Unknown field. Did you mean "priority"?', 'zzzzzz' => 'Unknown field.'], $result->errors->messages());
        self::assertSame(['priorty' => 'unknown', 'zzzzzz' => 'unknown'], $result->errors->rules());
        self::assertTrue($validator->check(StrictOrder::class, ['type' => 'incident', 'priority' => 'high'])->isValid());
    }

    #[DataProvider('plans')]
    public function test_strictness_reaches_nested_classes_until_one_says_otherwise(Plans $plans): void
    {
        // Arrange
        $validator = new Validator($plans);
        $address = ['street' => 's', 'city' => 'c'];

        // Act
        $nested = $validator->check(StrictOrder::class, ['type' => 't', 'address' => [...$address, 'zip' => 1], 'stops' => [$address, [...$address, 'citty' => 'x']]]);
        $lenient = $validator->check(StrictOrder::class, ['type' => 't', 'note' => ['text' => 'x', 'extra' => 1, 'about' => [...$address, 'zip' => 1]]]);

        // Assert
        self::assertSame(['address.zip' => 'Unknown field.', 'stops.1.citty' => 'Unknown field.'], $nested->errors->messages(), 'city was sent, so citty is not taken for it');
        self::assertTrue($lenient->isValid());
    }

    #[DataProvider('plans')]
    public function test_the_project_default_applies_to_classes_that_do_not_say(Plans $plans): void
    {
        // Arrange
        $input = ['page' => '2', 'pge' => '3'];
        $strict = new Validator($plans, new Configuration(['validation' => ['strict' => true]]));

        // Act & Assert
        self::assertTrue(new Validator($plans)->check(SearchRequest::class, $input, Source::Query)->isValid());
        self::assertTrue(new Validator($plans, new Configuration(['validation' => ['strict' => false]]))->check(SearchRequest::class, $input, Source::Query)->isValid());
        self::assertTrue(new Validator($plans, new Configuration())->check(SearchRequest::class, $input, Source::Query)->isValid(), 'a config file from before the setting existed');
        self::assertSame(['pge' => 'Unknown field.'], $strict->check(SearchRequest::class, $input, Source::Query)->errors->messages());
    }

    public function test_the_csrf_field_of_a_form_is_not_an_unknown_field_but_anywhere_else_it_is(): void
    {
        // Arrange
        $validator = new Validator(new ReflectionPlans());
        $input = ['type' => 't', '_csrf' => 'token'];

        // Act & Assert
        self::assertTrue($validator->check(StrictOrder::class, $input, Source::Form)->isValid());
        self::assertFalse($validator->check(StrictOrder::class, $input, Source::Json)->isValid());
    }

    public function test_hostile_names_are_refused_without_being_echoed_and_cost_a_bounded_amount_of_work(): void
    {
        // Arrange
        $validator = new Validator(new ReflectionPlans());
        $hostile = ['type' => 't', '<script>' => 1, "bad\xFFutf8" => 1, 'address.city' => 1, str_repeat('a', 65) => 1, 7 => 1];
        $flood = ['type' => 't'];

        for ($i = 0; $i < 5000; ++$i) {
            $flood['f' . $i] = 1;
        }

        // Act
        $errors = $validator->check(StrictOrder::class, $hostile)->errors;
        $flooded = $validator->check(StrictOrder::class, $flood);

        // Assert
        self::assertSame(['*' => 'Unknown field.'], $errors->messages());
        self::assertSame('{"*":["Unknown field."]}', json_encode($errors->lists()));
        self::assertCount(100, $flooded->errors->messages());
        self::assertFalse($flooded->isValid());
    }

    public function test_openapi_says_which_bodies_refuse_unknown_fields(): void
    {
        // Arrange
        $default = new SchemaBuilder();
        $strict = new SchemaBuilder(strict: true);

        // Act
        $default->input(StrictOrder::class);
        $strict->input(LenientNote::class);

        // Assert
        self::assertFalse($default->components()['StrictOrder']['additionalProperties']);
        self::assertArrayNotHasKey('additionalProperties', $default->components()['Address']);
        self::assertArrayNotHasKey('additionalProperties', $strict->components()['LenientNote']);
        self::assertFalse($strict->components()['Address']['additionalProperties']);
        self::assertSame(Address::class, new PlanBuilder()->plan(Address::class)->class);
    }
}
