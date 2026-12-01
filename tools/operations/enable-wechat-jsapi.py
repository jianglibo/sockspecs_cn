#!/usr/bin/env python3
"""Domestic-only activation after successful operator-directed JSAPI permission probe."""
import json, os, shutil, tempfile
from pathlib import Path
from datetime import datetime, timezone
p=Path('/etc/sockspecs-cn/commerce/config.json')
c=json.loads(p.read_text())
assert c['site_url']=='https://sockspecs.cn' and c['live_enabled'] is True
assert c['wechat']['enabled'] is True and c['login']['official']['enabled'] is True
assert c['wechat']['app_id']==c['login']['official']['app_id']
if c['wechat']['modes'].get('jsapi') is True:
    print('JSAPI already enabled');raise SystemExit
b=p.with_name('config.before-jsapi-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'.json')
shutil.copy2(p,b);os.chmod(b,0o600)
st=p.stat()
c['wechat']['modes']['jsapi']=True
fd,tmp=tempfile.mkstemp(prefix='.jsapi-',dir=p.parent)
try:
    with os.fdopen(fd,'w') as f:
        json.dump(c,f,ensure_ascii=False,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
    os.chmod(tmp,st.st_mode & 0o777);os.chown(tmp,st.st_uid,st.st_gid)
    os.replace(tmp,p)
finally:
    if os.path.exists(tmp):os.unlink(tmp)
assert json.loads(p.read_text())['wechat']['modes']['jsapi'] is True
print('Only wechat.modes.jsapi enabled; private backup:',b)
