"""Retrieve URL comparison results; never export database rows or server logs."""
import base64
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import urllib.request
from deploy_ftps import ROOT, PIN

name='__url_audit_'+secrets.token_hex(16)+'.php'
token=secrets.token_hex(32)
paths=(ROOT/'resources/repairs/legacy-url-audit-paths.json').read_bytes()
body=(ROOT/'bin/audit_public_url_registry.php').read_text(encoding='utf-8').removeprefix('<?php').replace('declare(strict_types=1);','',1)
source="<?php\nheader('Content-Type: application/json');header('Cache-Control: no-store');\nif($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals('"+token+"',(string)($_SERVER['HTTP_X_AUDIT_TOKEN']??''))){http_response_code(403);exit;}\n$auditPaths=json_decode(base64_decode('"+base64.b64encode(paths).decode()+"'),true);\n"+body
connection=['curl','--fail','--silent','--show-error','--ssl-reqd','--tlsv1.2','--cacert',str(ROOT/'ops/production/grass-ftps.pem'),'--pinnedpubkey',PIN,'--ciphers','DEFAULT:@SECLEVEL=1','--connect-timeout','15','--max-time','90','--user',os.environ['FTP_USERNAME']+':'+os.environ['FTP_PASSWORD']]
def transfer(arguments):
    if subprocess.run(connection+arguments).returncode:raise RuntimeError('Pinned FTPS operation failed')
with tempfile.TemporaryDirectory() as temporary:
    local=Path(temporary)/name;local.write_text(source,encoding='utf-8')
    try:
        transfer(['--upload-file',str(local),'ftp://grass.gohost.ru:21//public/'+name])
        request=urllib.request.Request('https://techtires.ru/'+name,data=b'',headers={'X-Audit-Token':token})
        with urllib.request.urlopen(request,timeout=90) as response:report=json.load(response)
        print(json.dumps({'checked':report['checked'],'counts':report['counts']}))
        for key in ('broken_redirects','missing_paths'):
            for item in report[key]:print(json.dumps({'url_audit_result':key,'result':item},ensure_ascii=False))
    finally:
        transfer(['--quote','DELE /public/'+name,'--output',os.devnull,'ftp://grass.gohost.ru:21//'])
        print('Temporary read-only URL audit endpoint removed')
