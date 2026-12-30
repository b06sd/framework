<?php

declare(strict_types=1);

namespace Trunk\Testing;

use LogicException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Trunk\Auth\Auth;
use Trunk\Auth\Session\Session;
use Trunk\Auth\Session\SessionId;
use Trunk\Auth\Session\SessionStore;
use Trunk\Auth\Settings\SessionSettings;
use Trunk\Auth\Token\TokenManager;
use Trunk\Auth\User\Authenticatable;
use Trunk\Auth\User\UserProvider;
use Trunk\Container\Scopable;
use Trunk\Contracts\Clock;
use Trunk\Http\Kernel\HttpKernel;
use Trunk\Http\Message\ServerRequest;
use Trunk\Http\Server\ServerRequestCreator;
use Trunk\Http\Stream\Stream;

/**
 * A tiny browser for a real, booted Trunk application: build one with `TestApp::client(...)`. Keeps
 * cookies between requests and sends them back, exactly like a browser would, so a login followed by
 * a request to a page behind it works without any extra wiring.
 *
 * @api
 */
final class TestClient
{
    /** @var array<string, string> */
    private array $cookies = [];

    /** @var array<string, string> */
    private array $headers = [];

    /** @internal built by TestApp::client(), not part of the API */
    public function __construct(private readonly HttpKernel $kernel, private string $address = '127.0.0.1', private readonly ?ContainerInterface $container = null) {}

    /**
     * A header sent on every request this client makes from now on (for example `Authorization`).
     */
    public function withHeader(string $name, string $value): static
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * Signs a user in without a password: a real session in the application's own store, with its cookie,
     * for routes behind `SessionMiddleware` and `RequireLogin`. Calling it again switches user.
     */
    public function actingAs(int|string $userId): static
    {
        $user = $this->user($userId);
        $container = $this->container;

        if (!$container instanceof Scopable) {
            throw new LogicException('The application container must support scopes (Scopable).');
        }

        // The same steps as a real login: Auth fills the session, the store keeps it, the cookie names it.
        $scope = $container->beginScope([ServerRequestInterface::class => $this->request('GET', '/', [])]);
        $session = $this->service(Session::class, $scope);
        $now = $this->service(Clock::class)->now();
        $session->start(null, null, $now);
        $this->service(Auth::class, $scope)->login($user);
        $id = SessionId::generate();
        $this->service(SessionStore::class)->write(SessionId::hash($id), $session->record($now, $now));
        $this->cookies[$this->service(SessionSettings::class)->cookieName()] = $id;

        return $this;
    }

    /**
     * Issues the user an API token and sends it as `Authorization: Bearer` on every request from now on,
     * for routes behind `RequireToken`.
     *
     * @param list<string> $abilities what the token may do (`['*']` for everything)
     */
    public function actingWithToken(int|string $userId, array $abilities = ['*']): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->service(TokenManager::class)->issue($this->user($userId), 'test', $abilities)->plainText);
    }

    /**
     * The address every request appears to come from (the `client_ip` attribute); useful for testing
     * rate limits and login throttling without a real network.
     */
    public function withAddress(string $address): static
    {
        $this->address = $address;

        return $this;
    }

    /**
     * The query goes in the URL (`/orders?status=open`), in `$query`, or both; on the same name `$query` wins.
     *
     * @param array<string, mixed> $query
     */
    public function get(string $uri, array $query = []): TestResponse
    {
        return $this->send('GET', $uri, null, $query);
    }

    /**
     * A form post (`application/x-www-form-urlencoded`), the same way an HTML `<form>` would submit it.
     *
     * @param array<string, mixed> $data
     */
    public function post(string $uri, array $data = []): TestResponse
    {
        return $this->send('POST', $uri, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->send('PUT', $uri, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function patch(string $uri, array $data = []): TestResponse
    {
        return $this->send('PATCH', $uri, $data);
    }

    public function delete(string $uri): TestResponse
    {
        return $this->send('DELETE', $uri, null);
    }

    /**
     * A JSON request body (`Content-Type: application/json`), for an API endpoint.
     *
     * @param array<array-key, mixed> $data
     */
    public function json(string $method, string $uri, array $data = []): TestResponse
    {
        $request = $this->request($method, $uri, [])
            ->withHeader('Content-Type', 'application/json')
            ->withBody(Stream::fromString((string) json_encode($data, \JSON_THROW_ON_ERROR)));

        return $this->dispatch($request);
    }

    /**
     * @param array<string, mixed>|null $form
     * @param array<string, mixed>      $query
     */
    private function send(string $method, string $uri, ?array $form, array $query = []): TestResponse
    {
        $request = $this->request($method, $uri, $query);

        if ($form !== null) {
            $request = $request->withHeader('Content-Type', 'application/x-www-form-urlencoded')->withParsedBody($form);
        }

        return $this->dispatch($request);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request(string $method, string $uri, array $query): ServerRequest
    {
        $request = new ServerRequest($method, 'http://app.test' . $uri, ['Accept' => 'application/json', ...$this->headers])
            ->withAttribute(ServerRequestCreator::CLIENT_IP_ATTRIBUTE, $this->address);

        // PHP fills $_GET from the URL on a real server; here that is up to us.
        parse_str($request->getUri()->getQuery(), $fromUrl);
        $request = $request->withQueryParams(array_replace($fromUrl, $query));

        if ($this->cookies !== []) {
            $request = $request->withCookieParams($this->cookies);
        }

        return $request;
    }

    private function dispatch(ServerRequest $request): TestResponse
    {
        $response = $this->kernel->handle($request);

        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$pair] = explode(';', $header, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            if (str_contains($header, 'Max-Age=0')) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }

        return new TestResponse($response);
    }

    private function user(int|string $id): Authenticatable
    {
        if ($this->container === null || !$this->container->has(UserProvider::class)) {
            throw new LogicException('Signing in a test client needs TestApp::client() and the auth capability (trunk package:install auth).');
        }

        return $this->service(UserProvider::class)->byId((string) $id) ?? throw new LogicException(\sprintf('There is no user with id "%s" in the test database. Create the user first.', $id));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id, ?ContainerInterface $from = null): object
    {
        $service = ($from ?? $this->container)?->get($id);

        return $service instanceof $id ? $service : throw new LogicException(\sprintf('The container has no usable %s.', $id));
    }
}
