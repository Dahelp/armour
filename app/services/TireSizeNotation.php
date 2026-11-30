<?php
declare(strict_types=1);

namespace app\services;

/** Presentation/search only: never use this to rewrite a registered URL or source data. */
final class TireSizeNotation
{
    /** Known legacy spelling; spaces inside genuine fractional sizes remain meaningful. */
    public static function filterValue(string $value): string
    {
        $value=self::display(trim($value));
        return preg_match('/^20[.,]5\h+70-16$/u',$value)?'20.5/70-16':$value;
    }

    public static function display(string $text): string
    {
        return (string)preg_replace('/(?<=\d)\h*[*xXхХ×]\h*(?=\d)/u', 'x', $text);
    }

    public static function containsSize(string $query): bool
    {
        return preg_match('/\d\h*[*xXхХ×.,\/\-Rr]\h*\d/u', $query) === 1;
    }

    public static function searchKey(string $query): string
    {
        if (!self::containsSize($query)) {
            return $query;
        }
        $query = self::filterValue($query);
        $query = strtr($query, ['*' => 'x', 'X' => 'x', 'х' => 'x', 'Х' => 'x', '×' => 'x', ',' => '.']);
        return (string)preg_replace('/\s+/u', '', $query);
    }

    public static function searchPattern(string $query): string
    {
        if (!self::containsSize($query)) {
            return '%' . $query . '%';
        }
        $parts = [];
        foreach (preg_split('//u', self::searchKey($query), -1, PREG_SPLIT_NO_EMPTY) as $character) {
            $parts[] = match ($character) {
                'x' => '(x|X|х|Х|[*]|×)',
                '.' => '[.,]',
                default => preg_quote($character, '~'),
            };
        }
        return implode("[[:space:]\u{00A0}\u{202F}]*", $parts);
    }

    /** Legacy catalog fields use mixed collations; REGEXP requires matching operands. */
    public static function searchExpression(string $expression, string $query): string
    {
        if (!self::containsSize($query)) {
            return $expression . ' LIKE ?';
        }
        return "CONVERT($expression USING utf8mb4) COLLATE utf8mb4_unicode_ci"
            . ' REGEXP CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci';
    }
}
