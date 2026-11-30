<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/services/TireSizeUrl.php';
require_once dirname(__DIR__).'/app/services/FilterUrlCanonicalizer.php';
use app\services\TireSizeUrl as SizeUrl;
use app\services\FilterUrlCanonicalizer as Canonical;
function sizeUrlAssert(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
sizeUrlAssert(SizeUrl::canonical('18x7-8','tiposize-18*7-8')==='tiposize-18x7-8','Star URL must become Latin x.');
sizeUrlAssert(SizeUrl::canonical('15x4 1/2-8','tiposize-15-4-1-2-8')==='tiposize-15x4-1-2-8','Fraction notation must retain x and its fraction.');
sizeUrlAssert(SizeUrl::canonical('25x8.00R12','tiposize-25-8-00r12')==='tiposize-25x8.00r12','Restore a missing dimensional separator from the size value.');
sizeUrlAssert(SizeUrl::canonical('23.5R25','tiposize-23.5r25')==='tiposize-23.5r25','Do not alter radial-only sizes.');
$rows=[['sef'=>'tiposize-18x7-8','alias'=>'tiposize-18x7-8','value'=>'18x7-8','url_params'=>'tiposize'],['sef'=>'tiposize-15x4-1-2-8','alias'=>'tiposize-15x4-1-2-8','value'=>'15x4 1/2-8','url_params'=>'tiposize']];
$map=['tiposize-15-4-1-2-8'=>'tiposize-15x4-1-2-8'];
foreach(['tiposize-18*7-8','tiposize-18%2A7-8','TIPOSIZE-18Х7-8.HTML/','tiposize/18*7-8','tiposize/tiposize-18*7-8'] as $url)sizeUrlAssert(Canonical::resolve($url,$rows,$map)==='tiposize-18x7-8','Legacy separator must redirect directly.');
sizeUrlAssert(Canonical::resolve('tiposize-15-4-1-2-8.html',$rows,$map)==='tiposize-15x4-1-2-8','Historical hyphen aliases need an explicit redirect.');
sizeUrlAssert(Canonical::resolve('tiposize-unknown-9',$rows,$map)===null,'Unknown URLs must remain unknown.');
sizeUrlAssert(Canonical::resolve('tiposize-18x7-8',$rows,$map)===null,'Canonical URLs must not redirect to themselves.');
echo "Tire size URL notation, fractions and direct legacy redirects passed.\n";
