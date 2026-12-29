<?php

declare(strict_types=1);

namespace Trunk\Tests\Unit\Testing;

use LogicException;
use PHPUnit\Framework\TestCase;
use Trunk\Auth\Exception\InvalidPasswordException;
use Trunk\Auth\Password\NativePasswordHasher;
use Trunk\Auth\Password\PasswordHasher;
use Trunk\Auth\Settings\PasswordSettings;
use Trunk\Compiler\Build\BuildContext;
use Trunk\Compiler\Exception\CompilationException;
use Trunk\Container\ContainerBuilder;
use Trunk\Container\Definition\AliasDefinition;
use Trunk\Foundation\Configuration;
use Trunk\Foundation\Environment;
use Trunk\Foundation\Manifest\ModuleManifest;
use Trunk\Foundation\Runtime;
use Trunk\Testing\FastPasswordHasher;
use Trunk\Testing\TestingModule;
use Trunk\Tests\Support\SpyPasswordHasher;

final class FastPasswordHasherTest extends TestCase
{
    public function test_it_is_a_real_hasher_with_the_project_s_rules_at_the_lowest_cost(): void
    {
        // Arrange
        $hasher = new FastPasswordHasher(new PasswordSettings(minLength: 10), new Runtime(Environment::Local, false, '/tmp'));
        $strong = new NativePasswordHasher(new PasswordSettings(memoryCost: 8192, timeCost: 1))->hash('correct horse battery');

        // Act
        $hash = $hasher->hash('ten chars!');

        // Assert
        self::assertStringStartsWith('$argon2id$v=19$m=8,t=1,p=1$', $hash);
        self::assertTrue($hasher->verify('ten chars!', $hash));
        self::assertFalse($hasher->verify('wrong pass', $hash));
        self::assertTrue($hasher->verify('correct horse battery', $strong));
        self::assertFalse($hasher->needsRehash($strong));
        self::assertTrue(new NativePasswordHasher()->needsRehash($hash), 'a cheap hash that got out is replaced by a real login');
        $this->expectException(InvalidPasswordException::class);
        $hasher->hash('too short');
    }

    public function test_it_refuses_to_exist_in_production_and_the_build_refuses_its_module(): void
    {
        // Arrange
        $production = new Runtime(Environment::Production, false, '/tmp');
        $refused = [];

        // Act
        try {
            new FastPasswordHasher(new PasswordSettings(), $production);
        } catch (LogicException $e) {
            $refused[] = $e->getMessage();
        }

        try {
            new TestingModule()->plan(new BuildContext(new ModuleManifest([TestingModule::class]), $production, new Configuration()));
        } catch (CompilationException $e) {
            $refused[] = $e->getMessage();
        }

        // Assert
        self::assertCount(2, $refused);
        self::assertStringContainsString('Remove it from trunk.php', implode("\n", $refused));
    }

    public function test_a_hasher_the_project_binds_itself_wins(): void
    {
        // Arrange
        $builder = new ContainerBuilder();
        $builder->bind(PasswordHasher::class, SpyPasswordHasher::class);

        // Act
        new TestingModule()->register($builder);

        // Assert
        $definition = $builder->definitions()[PasswordHasher::class];
        self::assertInstanceOf(AliasDefinition::class, $definition);
        self::assertSame(SpyPasswordHasher::class, $definition->target);
    }
}
