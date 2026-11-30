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

    public static function forSave(string $value,string $requested): string
    {
        $slug=mb_strtolower(TireSizeNotation::display(trim($requested,'/ ')),'UTF-8');
        $slug=preg_replace('/^(?:tiposize-)+/','',$slug);
        if($slug==='')$slug=preg_replace('#[\s/]+#u','-',mb_strtolower(TireSizeNotation::display(trim($value)),'UTF-8'));
        $alias=self::canonical($value,'tiposize-'.$slug);
        if(!preg_match('#^tiposize-[a-z0-9][a-z0-9./-]*$#D',$alias)||str_contains($alias,'..'))throw new \InvalidArgumentException('Некорректный URL типоразмера.');
        return $alias;
    }
}
