<?php

declare(strict_types=1);

namespace Trunk\Validation\Http;

use Psr\Http\Message\ServerRequestInterface;
use Trunk\Error\ValidationException;
use Trunk\Http\Exception\HttpException;
use Trunk\Http\Routing\InputBinder;
use Trunk\Http\Server\JsonBody;
use Trunk\Validation\Plans;
use Trunk\Validation\Source;
use Trunk\Validation\Validator;

/**
 * Validates a request in one call: `$dto = $this->requests->validate(RegisterRequest::class, $request)`.
 * JSON bodies are read safely (size, depth, content type), form bodies come from the parsed body, and
 * GET/HEAD read the query string. Say otherwise with `#[From(Source::Query)]` on the class.
 * Handlers can skip the call: a `#[Body]` or `#[Query]` parameter is validated the same way.
 *
 * @api
 */
final readonly class RequestValidator implements InputBinder
{
    /** @internal wired by the container, not part of the API */
    public function __construct(private Validator $validator, private JsonBody $json, private Plans $plans) {}

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     *
     * @throws ValidationException when the input is not valid (422)
     * @throws HttpException         when the body cannot be read as JSON (415, 413, 400)
     */
    public function validate(string $class, ServerRequestInterface $request): object
    {
        $this->plans->assertListed($class);

        return $this->read($class, $request, $this->plans->plan($class)->source ?? $this->source($request));
    }

    /**
     * @internal called for `#[Body]` and `#[Query]` parameters
     */
    public function bind(string $class, ServerRequestInterface $request, bool $query): object
    {
        return $this->read($class, $request, $query ? Source::Query : ($this->plans->plan($class)->source ?? $this->bodySource($request)));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function read(string $class, ServerRequestInterface $request, Source $source): object
    {
        $input = match ($source) {
            Source::Json => $this->json->decode($request),
            Source::Form => (array) $request->getParsedBody(),
            Source::Query => $request->getQueryParams(),
        };

        return $this->validator->validated($class, $input, $source);
    }

    private function source(ServerRequestInterface $request): Source
    {
        return \in_array($request->getMethod(), ['GET', 'HEAD'], true) ? Source::Query : $this->bodySource($request);
    }

    private function bodySource(ServerRequestInterface $request): Source
    {
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));

        return $type === 'application/json' || str_ends_with($type, '+json') ? Source::Json : Source::Form;
    }
}
