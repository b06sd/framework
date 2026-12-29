<?php

declare(strict_types=1);

use Trunk\Foundation\Environment;
use Trunk\Foundation\Runtime;
use Trunk\Validation\RequestClasses;

return static function (Runtime $runtime): array {
    return [
        'mode' => $runtime->environment === Environment::Production ? 'compiled' : 'development',
        // Every class in a folder named Requests under app/ (app/Requests, app/Billing/Requests, ...).
        // Classes named by #[Body] and #[Query] handler parameters are found through the routes, wherever
        // they live. Add any other by hand: [...RequestClasses::in(...), App\Other\Thing::class].
        'requests' => RequestClasses::in($runtime->basePath . '/app', 'App'),
        // true: input with a field name a request class does not have is a 422 that names it, instead of
        // the name being ignored. One class can decide for itself with #[From(strict: true)].
        'strict' => false,
        'build' => $runtime->basePath . '/build',
    ];
};
