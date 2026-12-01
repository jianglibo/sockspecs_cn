#!/usr/bin/env python3
"""Run on the domestic host: verify approved fixed template, then optionally enable.
Never sends SMS. Credentials are read from the existing private configuration.
"""
import argparse,base64,datetime,hashlib,hmac,json,os,pathlib,shutil,tempfile,urllib.parse,urllib.request,uuid
CODE='SMS_512652179'
PATH=pathlib.Path('/etc/sockspecs-cn/commerce/config.json')
def query(c,action,**fields):
    p=dict(AccessKeyId=c['access_key_id'],Action=action,Format='JSON',Version='2017-05-25',RegionId='cn-hangzhou',SignatureMethod='HMAC-SHA1',SignatureVersion='1.0',SignatureNonce=uuid.uuid4().hex,Timestamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),**fields)
    canonical=urllib.parse.urlencode(sorted(p.items()),quote_via=urllib.parse.quote,safe='~')
    raw='POST&%2F&'+urllib.parse.quote(canonical,safe='~')
    p['Signature']=base64.b64encode(hmac.new((c['access_key_secret']+'&').encode(),raw.encode(),hashlib.sha1).digest()).decode()
    req=urllib.request.Request('https://dysmsapi.aliyuncs.com/',urllib.parse.urlencode(p).encode(),method='POST')
    try:
        with urllib.request.urlopen(req,timeout=20) as response:data=json.load(response)
    except Exception as exc:
        raise SystemExit('Read-only provider query failed: '+type(exc).__name__)
    if data.get('Code')!='OK':raise SystemExit('Provider rejected read-only '+action+': '+str(data.get('Code','unknown')))
    return data

def main():
    parser=argparse.ArgumentParser();parser.add_argument('--apply',action='store_true');args=parser.parse_args()
    raw=PATH.read_bytes();config=json.loads(raw);c=config.get('supplier_sms',{})
    assert config.get('site_url')=='https://sockspecs.cn','Domestic config required'
    assert c.get('provider')=='aliyun' and all(c.get(k) for k in ['access_key_id','access_key_secret','sign_name']),'Existing supplier credentials/sign missing'
    t=query(c,'QuerySmsTemplate',TemplateCode=CODE)
    print(json.dumps({k:t.get(k) for k in ['TemplateCode','TemplateName','TemplateStatus','TemplateType','TemplateContent']},ensure_ascii=False),flush=True)
    assert t.get('TemplateStatus')==1,'Template is not approved'
    assert t.get('TemplateType')==1,'Expected notification template'
    content=t.get('TemplateContent','')
    assert 'https://sockspecs.cn/supplier' in content and '${' not in content,'Expected fixed supplier URL without variables'
    sign=query(c,'QuerySmsSign',SignName=c['sign_name'])
    assert sign.get('SignStatus')==1,'Signature is not approved'
    print('Signature approved; no SMS sent.',flush=True)
    if not args.apply:return
    assert PATH.read_bytes()==raw,'Configuration changed; retry'
    stamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup=PATH.with_name('config.before-supplier-sms-'+stamp+'.json');shutil.copy2(PATH,backup);os.chmod(backup,0o600)
    updated=dict(c,enabled=True,template_code=CODE,template_params=[])
    config['supplier_sms']=updated
    stat=PATH.stat();fd,name=tempfile.mkstemp(prefix='.supplier-sms-',dir=PATH.parent)
    try:
        os.fchmod(fd,stat.st_mode & 0o777);os.fchown(fd,stat.st_uid,stat.st_gid)
        with os.fdopen(fd,'w') as out:json.dump(config,out,ensure_ascii=False,indent=2);out.write('\n');out.flush();os.fsync(out.fileno())
        assert PATH.read_bytes()==raw,'Configuration changed; retry'
        os.replace(name,PATH)
    finally:
        if os.path.exists(name):os.unlink(name)
    print('Supplier notification enabled: '+CODE+'; zero template variables. Backup: '+str(backup))
if __name__=='__main__':main()
