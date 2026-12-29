<?php

declare(strict_types=1);

namespace Trunk\Error;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Refuses a request with a message the user reads: `throw new UserError(409, 'That slot is taken.',
 * 'SLOT_TAKEN')`. The message goes to the client as it is, so never put internals, SQL, paths or other
 * people's data in it. For one wrong field use `ValidationException::field()`; for a refusal that should
 * say nothing (only "Forbidden"), use `HttpException`, whose message stays in the log.
 *
 * @api
 */
final class UserError extends RuntimeException implements PublicError
{
    private readonly string $errorCodeName;

    /**
     * @param int                  $status  4xx: what the user can do something about
     * @param string|null          $code    a stable code for client code to test; defaults from the status
     * @param array<string, mixed> $details client-safe structured details, sent as `details`
     */
    public function __construct(
        private readonly int $status,
        string $message,
        ?string $code = null,
        private readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        if ($status < 400 || $status > 499) {
            throw new InvalidArgumentException(\sprintf('UserError needs a 4xx status, %d given. A failure of the server is not something to explain to the user: let it be a 500.', $status));
        }

        if (trim($message) === '') {
            throw new InvalidArgumentException('UserError needs a message for the user. To send only the status, use HttpException.');
        }

        if ($code !== null && preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $code) !== 1) {
            throw new InvalidArgumentException('An error code uses A-Z, 0-9 and underscores, e.g. SLOT_TAKEN.');
        }

        $this->errorCodeName = $code ?? ErrorCode::forStatus($status);

        parent::__construct($message, $status, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCodeName;
    }

    public function statusCode(): int
    {
        return $this->status;
    }

    public function publicMessage(): string
    {
        return $this->getMessage();
    }

    public function details(): array
    {
        return $this->details;
    }
}
