"""Normalize only size filter labels; return aggregate counts and remove the protected runner."""
import json,os,secrets,subprocess,tempfile,urllib.request
from pathlib import Path
from deploy_ftps import ROOT,PIN
name='__size_notation_'+secrets.token_hex(16)+'.php'
token=secrets.token_hex(32)
body=(ROOT/'bin/normalize_size_filter_values.php').read_text(encoding='utf-8').removeprefix('<?php')
source="<?php\nheader('Content-Type: application/json');header('Cache-Control: no-store');if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals('"+token+"',(string)($_SERVER['HTTP_X_RUNNER_TOKEN']??''))){http_response_code(403);exit;}try{\n"+body+"\n}catch(Throwable $e){http_response_code(500);echo json_encode(['ok'=>false]);}"
connection=['curl','--fail','--silent','--show-error','--ssl-reqd','--tlsv1.2','--cacert',str(ROOT/'ops/production/grass-ftps.pem'),'--pinnedpubkey',PIN,'--ciphers','DEFAULT:@SECLEVEL=1','--connect-timeout','20','--max-time','120','--user',os.environ['FTP_USERNAME']+':'+os.environ['FTP_PASSWORD']]
def transfer(args):
    if subprocess.run(connection+args,cwd=ROOT).returncode:raise RuntimeError('Pinned FTPS transfer failed')
with tempfile.TemporaryDirectory() as directory:
    file=Path(directory)/name;file.write_text(source,encoding='utf-8')
    subprocess.run(['php','-l',str(file)],check=True)
    try:
        transfer(['--upload-file',str(file),'ftp://grass.gohost.ru:21//public/'+name])
        request=urllib.request.Request('https://techtires.ru/'+name,data=b'',headers={'X-Runner-Token':token})
        with urllib.request.urlopen(request,timeout=90) as response:result=json.load(response)
        print(json.dumps(result))
        if result.get('ok') is not True:raise RuntimeError('Size notation normalization failed')
    finally:transfer(['--quote','DELE /public/'+name,'--output',os.devnull,'ftp://grass.gohost.ru:21//'])
