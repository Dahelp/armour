<?php
declare(strict_types=1);

namespace app\services;

/** Reviewed historical names, independent of IDs reused in the current catalog. */
final class LegacyPublicUrlCanonicalizer
{
    /** @param array<string,string> $map */
    public static function resolve(string $path, array $map, callable $visibleAlias): ?string
    {
        $key = LegacyUrlRedirector::normalisePath($path);
        if ($key === '') return null;
        $target = $map[$key] ?? null;
        if ($target === null && str_ends_with($key, '.html')) {
            $candidate = substr($key, 0, -5);
            if ($visibleAlias($candidate)) $target = $candidate;
        }
        if (!is_string($target) || $target === '' || $target === ltrim($path, '/')
            || LegacyUrlRedirector::normalisePath($target) !== $target) return null;
        return $target;
    }

    public static function redirectIfNeeded(string $path): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
        $file = ROOT . '/resources/repairs/legacy-public-urls.json';
        $map = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        $target = self::resolve($path, $map, static function(string $alias): bool {
            return (bool)\R::getCell(
                "SELECT ua.id FROM url_alias ua
                 JOIN product p ON ua.urlid=p.id AND ua.view='Product' AND ua.sef=p.alias
                 WHERE ua.sef=? AND p.hide='show' LIMIT 1", [$alias]
            );
        });
        if ($target === null) return;
        $query = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
        header('Location: ' . rtrim(PATH, '/') . '/' . $target . ($query !== '' ? '?' . $query : ''), true, 301);
        exit;
    }
}
