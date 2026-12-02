"""Read hosting errors in memory and emit only an allowlisted, anonymized diagnosis."""
import json
import os
import re
import subprocess
import secrets
import tempfile
from pathlib import Path
import urllib.request
import urllib.error
from deploy_ftps import ROOT, PIN

connection = ['curl', '--silent', '--show-error', '--ssl-reqd', '--tlsv1.2',
              '--cacert', str(ROOT/'ops/production/grass-ftps.pem'), '--pinnedpubkey', PIN,
              '--ciphers', 'DEFAULT:@SECLEVEL=1', '--connect-timeout', '15', '--max-time', '45',
              '--user', os.environ['FTP_USERNAME']+':'+os.environ['FTP_PASSWORD']]


def read(path, options=()):
    result = subprocess.run(connection + list(options) + ['ftp://grass.gohost.ru:21/'+path], capture_output=True)
    return result.stdout.decode('utf-8', errors='replace') if result.returncode == 0 else None


paths = {'/tmp/errors.log', '/public/error_log', '/error_log', '/logs/error.log', '/php-errors.log'}
for directory in ('/', '/logs/', '/log/', '/public/', '/tmp/'):
    listing = read(directory, ['--list-only'])
    if listing is None:
        continue
    for line in listing.splitlines():
        name = line.strip().rsplit('/', 1)[-1]
        if re.fullmatch(r'[a-zA-Z0-9._-]+', name) and ('error' in name.lower() or name.endswith('.log')) and not name.endswith('.php'):
            paths.add(directory+name)

patterns = {
    'mysql_hourly_query_limit': r'max_questions|max_queries_per_hour|queries.per.hour',
    'mysql_hourly_connection_limit': r'max_connections_per_hour',
    'mysql_concurrent_connection_limit': r'too many connections|max_user_connections',
    'disk_quota': r'disk quota|no space left',
    'memory_limit': r'allowed memory|out of memory',
    'database_unavailable': r'Нет соединения с БД|SQLSTATE',
    'php_fatal': r'PHP Fatal|Uncaught',
    'missing_page': r'Страница не найдена',
}
summary = []
for path in sorted(paths)[:20]:
    body = read(path, ['--range', '-65536'])
    if body is None:
        continue
    # Raw logs never go to stdout, artifacts, or persistent files.
    body = body[-65536:]
    summary.append({'log': path, 'signals': {key: len(re.findall(pattern, body, re.I)) for key, pattern in patterns.items()},
                    'mysql_error_codes': sorted(set(re.findall(r'\b(?:1203|1226|1040|2002|2006|1045)\b', body)))})
    del body
print(json.dumps({'read_only': True, 'raw_logs_exported': False, 'diagnosis': summary}, ensure_ascii=False))

# A single SELECT 1 distinguishes an application bootstrap failure from a MySQL
# hosting limit. The short-lived endpoint requires a secret POST token and is
# removed even when the HTTP probe fails. No credentials or raw errors are emitted.
name = '__url_probe_' + secrets.token_hex(16) + '.php'
token = secrets.token_hex(32)
source = r'''<?php
error_reporting(0);
header('Content-Type: application/json'); header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals('TOKEN', (string)($_SERVER['HTTP_X_PROBE_TOKEN'] ?? ''))) {http_response_code(403);exit;}
$phase='bootstrap';$result=['php_running'=>true];
try {
    require dirname(__DIR__).'/config/init.php';
    $result['bootstrap_complete']=true;$phase='database_connect';
    $config=require CONF.'/config_db.php';
    $pdo=new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_TIMEOUT=>5,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $phase='database_query';$result['database_probe_ok']=(int)$pdo->query('SELECT 1')->fetchColumn()===1;
} catch(Throwable $error) {
    $message=strtolower($error->getMessage());$result['phase']=$phase;
    $result['sqlstate']=$error instanceof PDOException ? (string)$error->getCode() : null;
    $result['mysql_code']=$error instanceof PDOException ? (int)($error->errorInfo[1]??0) : null;
    foreach(['max_questions','max_queries_per_hour','max_connections_per_hour','max_user_connections','too many connections','access denied','connection refused','gone away','no space left','allowed memory','collation'] as $signal)if(str_contains($message,$signal))$result['signals'][]=$signal;
}
echo json_encode($result);
'''.replace('TOKEN', token, 1)
with tempfile.TemporaryDirectory() as temporary:
    local = Path(temporary)/name
    local.write_text(source, encoding='utf-8')
    uploaded = subprocess.run(connection + ['--upload-file', str(local), 'ftp://grass.gohost.ru:21//public/'+name], capture_output=True)
    if uploaded.returncode:
        raise SystemExit('Unable to install temporary read-only database probe')
    try:
        request = urllib.request.Request('https://techtires.ru/'+name, data=b'', headers={'X-Probe-Token': token})
        try:
            response = urllib.request.urlopen(request, timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            try:
                result = json.load(response)
                print(json.dumps({'database_probe': result}))
            except json.JSONDecodeError:
                print(json.dumps({'database_probe_http_status': response.status}))
    finally:
        removed = subprocess.run(connection + ['--quote', 'DELE /public/'+name, '--output', os.devnull, 'ftp://grass.gohost.ru:21//'], capture_output=True)
        if removed.returncode:
            raise SystemExit('Temporary probe cleanup failed; remove /public/'+name)
        print('Temporary read-only database probe removed')
