<?php

declare(strict_types=1);

namespace Trunk\Validation;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds request classes by where they live, for `requests` in config/validation.php:
 * `RequestClasses::in($runtime->basePath . '/app', 'App')`.
 *
 * @api
 */
final class RequestClasses
{
    /**
     * Every class in a folder named `Requests` under `$directory`, at any depth: `app/Requests/Signup.php`
     * and `app/Billing/Requests/PayInvoice.php`. Names follow PSR-4; no file is loaded.
     *
     * A `Requests` folder that has another one inside it is a module that happens to have that name: only
     * the inner folder counts (`app/Requests/Http/Requests`, not `app/Requests/Services`).
     *
     * @param string $namespace the namespace `$directory` maps to, e.g. `App`
     *
     * @return list<string>
     */
    public static function in(string $directory, string $namespace): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $found = [];
        $skip = \strlen(rtrim($directory, '/')) + 1;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(rtrim($directory, '/'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }

            $path = str_replace('\\', '/', substr($file->getPathname(), $skip));

            if (preg_match('#^((?:[A-Za-z_]\w*/)*Requests/)(?:[A-Za-z_]\w*/)*[A-Za-z_]\w*\.php$#D', $path, $match) === 1) {
                $found[$match[1]][] = trim($namespace, '\\') . '\\' . str_replace('/', '\\', substr($path, 0, -4));
            }
        }

        $classes = [];

        // The pattern is greedy, so each file is grouped under the innermost Requests folder it is in.
        foreach ($found as $folder => $inFolder) {
            if (!array_any(array_keys($found), static fn(string $other): bool => $other !== $folder && str_starts_with($other, $folder))) {
                $classes = [...$classes, ...$inFolder];
            }
        }

        sort($classes);

        return $classes;
    }
}
