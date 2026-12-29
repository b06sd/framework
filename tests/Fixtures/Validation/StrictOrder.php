<?php

declare(strict_types=1);

namespace Trunk\Tests\Fixtures\Validation;

use Trunk\Validation\Attribute\From;
use Trunk\Validation\Attribute\ListOf;

#[From(strict: true)]
final readonly class StrictOrder
{
    /**
     * @param list<Address> $stops
     */
    public function __construct(
        public string $type,
        public string $priority = 'normal',
        public ?Address $address = null,
        #[ListOf(Address::class)]
        public array $stops = [],
        public ?LenientNote $note = null,
    ) {}
}
