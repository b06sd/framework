<?php

declare(strict_types=1);

namespace Trunk\Testing;

use LogicException;
use SensitiveParameter;
use Trunk\Auth\Password\NativePasswordHasher;
use Trunk\Auth\Password\PasswordHasher;
use Trunk\Auth\Settings\PasswordSettings;
use Trunk\Foundation\Environment;
use Trunk\Foundation\Runtime;

/**
 * The real hasher at argon2id's lowest cost, so that a test pays microseconds for a password instead of
 * the 150 ms that protect a real one. The length rules are the project's own, and hashes made at full
 * cost still verify. It refuses to exist in production.
 *
 * @internal bound by TestApp
 */
final readonly class FastPasswordHasher implements PasswordHasher
{
    private NativePasswordHasher $hasher;

    public function __construct(PasswordSettings $settings, Runtime $runtime)
    {
        if ($runtime->environment === Environment::Production) {
            throw new LogicException('Trunk\Testing\FastPasswordHasher makes hashes that are cheap to crack; it is for tests and never runs in production.');
        }

        $this->hasher = new NativePasswordHasher($settings->algorithm === 'argon2id'
            ? new PasswordSettings('argon2id', 8, 1, 1, $settings->minLength, $settings->maxLength)
            : $settings);
    }

    public function hash(#[SensitiveParameter] string $password): string
    {
        return $this->hasher->hash($password);
    }

    public function verify(#[SensitiveParameter] string $password, string $hash): bool
    {
        return $this->hasher->verify($password, $hash);
    }

    /**
     * Never: a login in a test must not replace a strong stored hash with a cheap one.
     */
    public function needsRehash(string $hash): bool
    {
        return false;
    }
}
