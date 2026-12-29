<?php

declare(strict_types=1);

namespace Trunk\Validation\Attribute;

use Attribute;
use Trunk\Validation\Source;

/**
 * Says where a request class is read from, when the content type is not enough: `#[From(Source::Query)]`,
 * and whether input with unknown field names is refused: `#[From(Source::Json, strict: true)]` answers
 * 422 naming each one. Leave `strict` out to use the enclosing request class's choice, then
 * `validation.strict`.
 *
 * @api
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class From
{
    public function __construct(public ?Source $source = null, public ?bool $strict = null) {}
}
