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
     * @param string $namespace the namespace `$directory` maps to, e.g. `App`
     *
     * @return list<string>
     */
    public static function in(string $directory, string $namespace): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $classes = [];
        $skip = \strlen(rtrim($directory, '/')) + 1;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(rtrim($directory, '/'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }

            $path = str_replace('\\', '/', substr($file->getPathname(), $skip));

            if (preg_match('#^(?:[A-Za-z_]\w*/)*Requests/(?:[A-Za-z_]\w*/)*[A-Za-z_]\w*\.php$#D', $path) === 1) {
                $classes[] = trim($namespace, '\\') . '\\' . str_replace('/', '\\', substr($path, 0, -4));
            }
        }

        sort($classes);

        return $classes;
    }
}
