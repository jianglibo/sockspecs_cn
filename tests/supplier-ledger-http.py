"""Local HTTP integration: multipart receipts, nonce/role boundary and private downloads."""
import subprocess,json,urllib.request,urllib.parse,urllib.error,uuid,base64
from pathlib import Path
root=Path(__file__).resolve().parents[1]
def wp(code):
 p=subprocess.run(['bash','tools/wp.sh','--user=sockspecs_cn','eval',code],cwd=root,capture_output=True,text=True)
 if p.returncode: raise RuntimeError('Local fixture failed: '+p.stderr[-500:])
 return p.stdout
f=json.loads(wp(r'''if(wp_get_environment_type()!=="local"||DB_NAME!=="sockspecs_cn")throw new RuntimeException("Local only");add_filter("pre_wp_mail","__return_true");$s=wp_insert_post(["post_type"=>"pc_supplier","post_status"=>"private","post_title"=>"LEDGER HTTP FIXTURE"]);update_post_meta($s,"_sscn_supply_enabled","yes");$out=["supplier"=>$s,"date"=>current_time("Y-m-d"),"users"=>[]];foreach(["admin"=>"administrator","supplier"=>"customer","other"=>"customer"] as $k=>$role){$u=wp_insert_user(["user_login"=>"ledger_http_".bin2hex(random_bytes(8)),"user_pass"=>wp_generate_password(),"role"=>$role]);$token=WP_Session_Tokens::get_instance($u)->create(time()+600);$logged=wp_generate_auth_cookie($u,time()+600,"logged_in",$token);$auth=wp_generate_auth_cookie($u,time()+600,"auth",$token);wp_set_current_user($u);$_COOKIE[LOGGED_IN_COOKIE]=$logged;$out["users"][$k]=["id"=>$u,"cookie"=>LOGGED_IN_COOKIE."=".$logged."; ".AUTH_COOKIE."=".$auth,"nonce"=>wp_create_nonce("sscn-ledger-record")];}update_post_meta($s,"_sscn_supply_users",[$out["users"]["supplier"]["id"]]);echo wp_json_encode($out);'''))
base='http://127.0.0.1:8089'
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**kw): return None
opener=urllib.request.build_opener(NoRedirect)
def call(path,who=None,body=None,ctype=None):
 headers={}
 if who:headers['Cookie']=f['users'][who]['cookie']
 if ctype:headers['Content-Type']=ctype
 try:r=opener.open(urllib.request.Request(base+path,data=body,headers=headers),timeout=30)
 except urllib.error.HTTPError as e:r=e
 return r.code,r.headers,r.read()
def multipart(fields,content,name='receipt.png'):
 boundary='----ledger'+uuid.uuid4().hex;parts=[]
 for k,v in fields.items():parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
 parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="proof"; filename="{name}"\r\nContent-Type: image/png\r\n\r\n'.encode()+content+b'\r\n');parts.append(f'--{boundary}--\r\n'.encode());return b''.join(parts),'multipart/form-data; boundary='+boundary
png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a+o0AAAAASUVORK5CYII=')
png += ('local-http-'+uuid.uuid4().hex).encode()
def count():return int(wp('global $wpdb;echo $wpdb->get_var("SELECT COUNT(*) FROM ".SockSpecsCN\\Supply\\ledger_table()." WHERE supplier_id='+str(f['supplier'])+'");'))
try:
 fields={'action':'sscn_ledger_record','supplier':f['supplier'],'_wpnonce':f['users']['admin']['nonce'],'request_id':str(uuid.uuid4()),'kind':'payment','amount':'1000','entry_date':f['date'],'method':'bank','reference':'HTTP-'+str(uuid.uuid4()),'note':'本地HTTP测试'}
 data,ct=multipart(fields,png);code,h,b=call('/wp-admin/admin-post.php','admin',data,ct);assert code==302 and count()==1,(code,b[:200]);print('PASS authenticated multipart receipt creates one payment')
 call('/wp-admin/admin-post.php','admin',data,ct);assert count()==1;print('PASS HTTP retry does not duplicate money')
 bad=fields|{'request_id':str(uuid.uuid4()),'_wpnonce':'bad'};d,c=multipart(bad,png);assert call('/wp-admin/admin-post.php','admin',d,c)[0]==403 and count()==1;print('PASS CSRF rejection')
 bad=fields|{'request_id':str(uuid.uuid4()),'_wpnonce':f['users']['supplier']['nonce']};d,c=multipart(bad,png);assert call('/wp-admin/admin-post.php','supplier',d,c)[0]==403 and count()==1;print('PASS supplier cannot POST payments')
 code,h,b=call('/supplier?view=settlements&supplier='+str(f['supplier']),'supplier');assert code==200 and '预付余额 ¥1000.00' in b.decode() and '保存记录' not in b.decode();print('PASS supplier HTTP account read-only')
 import re,html
 link=html.unescape(re.search(r'href="([^"]+)"[^>]*>查看凭证',b.decode())[1]);path=link.removeprefix(base)
 code,h,b=call(path,'supplier');assert code==200 and b==png and 'attachment' in h['Content-Disposition'] and 'no-store' in h.get('Cache-Control','');print('PASS protected download returns correct receipt with non-cacheable attachment headers')
 # Even a nonce for the attacker's own valid session must not grant another supplier's receipt.
 entry=int(urllib.parse.parse_qs(urllib.parse.urlparse(path).query)['entry'][0]);cookie=f['users']['other']['cookie'].split('; ')[0].split('=',1)[1]
 nonce=wp('wp_set_current_user('+str(f['users']['other']['id'])+');$_COOKIE[LOGGED_IN_COOKIE]='+json.dumps(cookie)+';echo wp_create_nonce("sscn-proof-'+str(entry)+'");').strip()
 badpath='/wp-admin/admin-post.php?'+urllib.parse.urlencode({'action':'sscn_supplier_proof','entry':entry,'_wpnonce':nonce});assert call(badpath,'other')[0]==403;assert call(path)[2]!=png;print('PASS other supplier and anonymous download denied')
 wp('update_post_meta('+str(f['supplier'])+',"_sscn_supply_users",[]);');assert call(path,'supplier')[0]==403;print('PASS unlink immediately revokes HTTP receipt access')
finally:
 wp('if(wp_get_environment_type()!=="local")exit;global $wpdb;$wpdb->delete(SockSpecsCN\\Supply\\ledger_table(),["supplier_id"=>'+str(f['supplier'])+']);wp_delete_post('+str(f['supplier'])+',true);require_once ABSPATH."wp-admin/includes/user.php";foreach('+json.dumps([u['id'] for u in f['users'].values()])+ ' as $uid)wp_delete_user($uid);')
