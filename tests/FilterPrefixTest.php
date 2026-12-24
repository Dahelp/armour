<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/services/FilterUrlCanonicalizer.php';
use app\services\FilterUrlCanonicalizer as Filters;

foreach (Filters::CONTROLLERS as $prefix => $controller) {
    $target = $prefix.'-l2-g2';
    $rows = [['sef'=>$target,'alias'=>$target,'value'=>'L2/G2','url_params'=>$prefix]];
    foreach (['l2-g2', $target, strtoupper($prefix).'-'.$target, $prefix.'/'.$target] as $input) {
        if (Filters::withPrefix($prefix, $input) !== $target) throw new RuntimeException($input);
    }
    foreach ([$prefix.'-'.$target, $prefix.'/'.$target.'.html', strtoupper($prefix.'-'.$prefix.'-'.$target).'/'] as $old) {
        if (Filters::resolve($old, $rows) !== $target) throw new RuntimeException($old);
    }
    if (Filters::resolve($target, $rows) !== null || Filters::resolve($prefix.'-'.$prefix.'-unknown', $rows) !== null) {
        throw new RuntimeException('Unexpected redirect for '.$prefix);
    }
}
$old = 'protect-protect-l2-g2-147';
$rows = [['sef'=>'protect-l2-g2','alias'=>'protect-l2-g2','value'=>'L2/G2','url_params'=>'protect']];
if (Filters::resolve($old, $rows) !== 'protect-l2-g2' || Filters::resolve($old, []) !== null) {
    throw new RuntimeException('The old tread route requires its visible target.');
}
foreach (['protect-protect-', '../foo', 'https://example.com'] as $bad) {
    try { Filters::withPrefix('protect', $bad); }
    catch (InvalidArgumentException $e) { continue; }
    throw new RuntimeException('Accepted an invalid slug.');
}
echo "Filter prefix and redirect checks passed.\n";
