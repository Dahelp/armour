<?php
use ishop\App;
use ishop\Router;
use app\models\AppModel;
use app\services\LegacyCrossRedirector;
use app\services\LegacyUrlRedirector;
use app\services\FilterUrlCanonicalizer;
require_once dirname(__DIR__).'/app/services/FilterUrlCanonicalizer.php';
require_once dirname(__DIR__).'/app/services/LegacyPublicUrlCanonicalizer.php';

// Keep this dependency list explicit: production deployment tracks this file
// to remove obsolete route services reliably.

// Stable service and legal pages. These routes deliberately precede database
// aliases so the pages remain available after content imports.
Router::add('^dostavka/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'delivery']);
Router::add('^comp/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'company']);
Router::add('^contacts/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'contacts']);
Router::add('^politika-konfidencialnosti/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'privacy']);
Router::add('^o-kompanii/politika-konfidentsialnosti/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'privacy']);
Router::add('^soglasie-na-obrabotku-personalnyh-dannyh/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'consent']);
Router::add('^politika-fajlov-cookie/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'cookies']);
Router::add('^polzovatelskoe-soglashenie/?$', ['controller' => 'Pages', 'action' => 'information', 'document' => 'terms']);

$urli = $_SERVER['REQUEST_URI'];
//$urli = urldecode($urli);
$baseUrl = strtok($urli, '?');
$urli = trim($baseUrl, '/');
\app\services\LegacyPublicUrlCanonicalizer::redirectReviewedIfNeeded(ltrim((string)$baseUrl, '/'));
$urls = new AppModel();
FilterUrlCanonicalizer::redirectIfNeeded(ltrim((string)$baseUrl, '/'));
\app\services\LegacyPublicUrlCanonicalizer::redirectIfNeeded(ltrim((string)$baseUrl, '/'));
if (isset(FilterUrlCanonicalizer::CONTROLLERS[$urli])) {
    Router::add('^'.preg_quote($urli, '#').'/?$', ['controller'=>FilterUrlCanonicalizer::CONTROLLERS[$urli], 'action'=>'index']);
}
require __DIR__ . '/oil_filter_redirects.php';
require __DIR__ . '/filter_redirects.php';

LegacyCrossRedirector::redirectIfNeeded($urli);
LegacyUrlRedirector::redirectIfNeeded($urli);
//debug($urli); exit();
$urlalias = $urli !== '' ? $urls->urlalias($urli) : false;
if($urlalias){ 
	Router::add('^(?P<alias>[a-z0-9_\-*.\/]+)/?$', [
		'controller' => ''.$urlalias->view.'',
		'action' => 'view',
		'canonical_url' => PATH . '/' . ltrim((string)$urlalias->sef, '/'),
	]);
}else{
//Router::add('^category/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Category', 'action' => 'view']);
//Router::add('^podbor/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Podbor', 'action' => 'index']);
//Router::add('^size/(?P<alias>[a-z0-9-./\s]+)/?$', ['controller' => 'Size', 'action' => 'view']);
Router::add('^cross/(?P<alias>[a-z0-9._~%+-]+)/?$', ['controller' => 'Cross', 'action' => 'view']);
//Router::add('^technics/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Technics', 'action' => 'view']);
//Router::add('^technics/type/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Technics', 'action' => 'type']);
//Router::add('^technics/(?P<type>[a-z0-9-]+)/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Technics', 'action' => 'manufacturer']);


//Pages//
Router::add('^pages/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Pages', 'action' => 'view']);
//AndPages//
//Articles//
Router::add('^articles/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Articles', 'action' => 'view']);
//AndArticles//
//News//
Router::add('^news/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'News', 'action' => 'view']);
//AndNews//
//Protect//
Router::add('^protect/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Protect', 'action' => 'view']);
//AndProtect//
////
Router::add('^/(?P<alias>[a-z0-9-]+)/?$', ['controller' => '', 'action' => 'view']);
//And//
//Tiposize//
Router::add('^tiposize/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Tiposize', 'action' => 'view']);
//AndTiposize//
//Diameter//
Router::add('^diameter/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Diameter', 'action' => 'view']);
//AndDiameter//
//Marka//
Router::add('^marka/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Marka', 'action' => 'view']);
//AndMarka//
//Disk//
Router::add('^disk/(?P<alias>[a-z0-9-]+)/?$', ['controller' => 'Disk', 'action' => 'view']);
//AndDisk//
//  Add here

// default routes
Router::add('^admin$', ['controller' => 'Main', 'action' => 'index', 'prefix' => 'admin']);
Router::add('^admin/?(?P<controller>[a-z-]+)/?(?P<action>[a-z-]+)?$', ['prefix' => 'admin']);

Router::add('^$', ['controller' => 'Main', 'action' => 'index']);
Router::add('^(?P<controller>[a-z-]+)/?(?P<action>[a-z-]+)?$');
}
