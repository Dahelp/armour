"""Read hosting errors in memory and emit only an allowlisted, anonymized diagnosis."""
import json
import os
import re
import subprocess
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
