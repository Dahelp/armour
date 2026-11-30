<?php
declare(strict_types=1);
namespace app\services;

final class TireSizeUrl
{
    /** Change separators only for actual dimensional sizes; preserve other registered aliases. */
    public static function canonical(string $value,string $alias): string
    {
        $value=mb_strtolower(TireSizeNotation::display(trim($value)),'UTF-8');
        if(!preg_match('/\dx\d/u',$value))return $alias;
        if(!preg_match('/[*хХ×]/u',$alias)&&str_contains($alias,'x'))return $alias;
        $slug=preg_replace('#[\s/]+#u','-',$value);
        if(!preg_match('/^[0-9][0-9.xr-]*$/D',$slug))throw new \RuntimeException('Unsupported tire size URL notation.');
        return 'tiposize-'.$slug;
    }

    public static function latinSeparator(string $text): string
    {
        return preg_replace('/(?<=\d)\h*[хХ]\h*(?=\d)/u','x',$text);
    }
}
