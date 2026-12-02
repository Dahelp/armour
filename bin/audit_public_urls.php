<?php
/** Crawl sitemap URLs and their internal page links; keep a resumable JSONL report. */
declare(strict_types=1);

$output = $argv[1] ?? dirname(__DIR__) . '/tmp/reports/public-url-audit';
if (!is_dir($output)) mkdir($output, 0775, true);
$base = 'https://techtires.ru';
$fetch = static function(string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_FAILONERROR => true]);
    $body = curl_exec($ch);
    if ($body === false) throw new RuntimeException(curl_error($ch));
    curl_close($ch);
    return $body;
};
$xml = $fetch($base . '/sitemap.xml');
file_put_contents($output . '/sitemap.xml', $xml);
$queue = ['/'=> 'internal'];
foreach (['sitemap' => $xml, 'legacy' => file_get_contents(dirname(__DIR__).'/tmp/armour-shina-sitemap.xml')] as $source => $data) {
    $doc = new DOMDocument(); $doc->loadXML($data, LIBXML_NONET);
    foreach ($doc->getElementsByTagName('loc') as $node) {
        $path = (string)parse_url($node->textContent, PHP_URL_PATH);
        $queue[$path] ??= $source;
    }
}
$reportFile = $output.'/responses.jsonl';
$done = [];
if (is_file($reportFile)) foreach (file($reportFile, FILE_IGNORE_NEW_LINES) as $line) {
    $row = json_decode($line,true); if (is_array($row) && $row['status'] > 0 && $row['status'] < 500) $done[$row['path']] = true;
}
$pending = array_diff_key($queue,$done);
$multi = curl_multi_init(); $active = []; $links = is_file($output.'/links.json') ? json_decode(file_get_contents($output.'/links.json'),true) : []; $count=0;
$linksQueued = false;
// Reuse a session and keep the request rate below two per second on shared hosting.
$cookie = $output.'/cookies.txt';
while ($pending || $active) {
    while (count($active)<1 && $pending) {
        $path = array_key_first($pending); $source=$pending[$path]; unset($pending[$path]);
        $ch=curl_init($base.$path);
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>6,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>35,CURLOPT_USERAGENT=>'TechTires URL maintenance audit/1.0',CURLOPT_ENCODING=>'',CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
        curl_multi_add_handle($multi,$ch); $active[spl_object_id($ch)]=[$ch,$path,$source];
    }
    do {$code=curl_multi_exec($multi,$running);} while($code===CURLM_CALL_MULTI_PERFORM);
    while($info=curl_multi_info_read($multi)) {
        $ch=$info['handle']; [$handle,$path,$source]=$active[spl_object_id($ch)];
        $body=(string)curl_multi_getcontent($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        preg_match('#<h1\b[^>]*>(.*?)</h1>#is',$body,$heading);
        preg_match('#<link\b[^>]*rel=["\']canonical["\'][^>]*href=["\']([^"\']+)#i',$body,$canonical);
        $row=['path'=>$path,'source'=>$source,'status'=>$status,'url'=>curl_getinfo($ch,CURLINFO_EFFECTIVE_URL),'redirects'=>curl_getinfo($ch,CURLINFO_REDIRECT_COUNT),'h1'=>trim(html_entity_decode(strip_tags($heading[1]??''),ENT_QUOTES|ENT_HTML5,'UTF-8')),'canonical'=>$canonical[1]??'','error'=>curl_error($ch)];
        file_put_contents($reportFile,json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n",FILE_APPEND);
        if ($source!=='legacy' && $status===200) {
            preg_match_all('~<a\b[^>]*href=["\']([^"\'#?]+)["\']~i',$body,$matches);
            foreach($matches[1] as $href) {
                $href=html_entity_decode($href,ENT_QUOTES|ENT_HTML5,'UTF-8');
                if(str_starts_with($href,$base.'/'))$href=substr($href,strlen($base));
                if(!str_starts_with($href,'/') || str_starts_with($href,'//') || preg_match('#^/(admin|cart|wishlist|compare|user|search|uploads|images|public|cache)(/|$)|\.(jpg|png|webp|svg|pdf|docx?|xlsx?|zip)$#i',$href))continue;
                $links[$href]??=$path;
            }
        }
        curl_multi_remove_handle($multi,$ch); unset($active[spl_object_id($ch)]); curl_close($ch);
        if ($status === 0 || $status >= 500) {
            file_put_contents($output.'/links.json',json_encode($links,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            fwrite(STDERR, "Stopped on HTTP $status at $path; resume only after the storefront recovers.\n");
            exit(1);
        }
        usleep(550000);
        if(++$count%100===0) {file_put_contents($output.'/links.json',json_encode($links,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)); echo 'Checked '.$count.'; pending '.count($pending)."\n";}
    }
    if (!$pending && !$active && !$linksQueued) {
        $linksQueued=true;
        foreach($links as $link=>$referrer) if (!isset($queue[$link],$done[$link])) {
            if(isset($queue[$link])||isset($done[$link]))continue;
            $queue[$link]='internal';$pending[$link]='internal';
        }
    }
    if($active)curl_multi_select($multi,0.2);
}
curl_multi_close($multi);
file_put_contents($output.'/links.json',json_encode($links,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
echo "Completed: $count URLs.\n";
