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
        if ($target === null && preg_match('#^(product|category)/(.+)$#D', $key, $matches)) {
            $candidate = preg_replace('/\.html$/', '', $matches[2]);
            $match = $visibleAlias($candidate, ucfirst($matches[1]));
            if ($match) $target = is_string($match) ? $match : $candidate;
        } elseif ($target === null && str_ends_with($key, '.html')) {
            $candidate = substr($key, 0, -5);
            $match = $visibleAlias($candidate, 'Public');
            if ($match) $target = is_string($match) ? $match : $candidate;
        }
        if (!is_string($target) || $target === '' || $target === ltrim($path, '/')
            || LegacyUrlRedirector::normalisePath($target) !== $target) return null;
        return $target;
    }

    public static function redirectIfNeeded(string $path): void
    {
        self::redirect($path, static function(string $alias, string $view = 'Public'): bool|string {
            if ($view === 'Category') {
                return (bool)\R::getCell(
                    "SELECT ua.id FROM url_alias ua
                     JOIN category c ON ua.urlid=c.id AND ua.view='Category' AND ua.sef=c.alias
                     WHERE ua.sef=? AND c.hide='show' LIMIT 1", [$alias]
                );
            }
            $product = (bool)\R::getCell(
                "SELECT ua.id FROM url_alias ua
                 JOIN product p ON ua.urlid=p.id AND ua.view='Product' AND ua.sef=p.alias
                 WHERE ua.sef=? AND p.hide='show' LIMIT 1", [$alias]
            );
            if ($product || $view === 'Product') return $product;
            if (\R::getCell("SELECT ua.id FROM url_alias ua JOIN category c ON ua.urlid=c.id AND ua.view='Category' AND ua.sef=c.alias WHERE ua.sef=? AND c.hide='show' LIMIT 1", [$alias])) return $alias;
            $content = \R::getCell(
                "SELECT CONCAT(LOWER(ct.param_url),'/',ua.sef) FROM contents c
                 JOIN content_type ct ON ct.id=c.type_id
                 JOIN url_alias ua ON ua.urlid=c.id AND LOWER(ua.view)=LOWER(ct.param_url) AND ua.sef=c.alias
                 WHERE ua.sef=? AND c.hide IN ('show','lock') AND ct.hide='show'
                 AND LOWER(ct.param_url) IN ('articles','news') LIMIT 1", [$alias]
            );
            return is_string($content) && $content !== '' ? $content : false;
        });
    }

    /** Reviewed historical redirects do not need a database connection. */
    public static function redirectReviewedIfNeeded(string $path): void
    {
        self::redirect($path, static fn(string $alias): bool => false);
    }

    private static function redirect(string $path, callable $visibleAlias): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
        static $map = null;
        if ($map === null) {
            $file = ROOT . '/resources/repairs/legacy-public-urls.json';
            $map = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        }
        $target = self::resolve($path, $map, $visibleAlias);
        if ($target === null) return;
        $query = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
        header('Location: ' . rtrim(PATH, '/') . '/' . $target . ($query !== '' ? '?' . $query : ''), true, 301);
        exit;
    }
}
