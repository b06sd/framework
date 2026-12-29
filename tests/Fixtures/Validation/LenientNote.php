<?php

declare(strict_types=1);

namespace Trunk\Tests\Fixtures\Validation;

use Trunk\Validation\Attribute\From;

#[From(strict: false)]
final readonly class LenientNote
{
    public function __construct(public string $text = '', public ?Address $about = null) {}
}
