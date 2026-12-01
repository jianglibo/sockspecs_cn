# Local-only native password-login and supplier routing integration.
import os,subprocess,json,urllib.request,urllib.parse,http.cookiejar,re
from pathlib import Path
root=str(Path(__file__).resolve().parents[1]);env=dict(os.environ)
def wp(code):
 p=subprocess.run(['bash','tools/wp.sh','--user=sockspecs_cn','eval',code],cwd=root,env=env,capture_output=True,text=True)
 if p.returncode:raise RuntimeError('Local WP fixture command failed')
 return p.stdout
fixture=json.loads(wp('''if(wp_get_environment_type()!=="local"||DB_NAME!=="sockspecs_cn")throw new RuntimeException("Local only");$name="supplier_route_".bin2hex(random_bytes(8));$pass=wp_generate_password(30,false);$id=wp_insert_user(["user_login"=>$name,"user_pass"=>$pass,"role"=>"customer"]);$sid=wp_insert_post(["post_type"=>"pc_supplier","post_status"=>"private","post_title"=>"DISPOSABLE ROUTE FIXTURE"]);update_post_meta($sid,"_sscn_supply_enabled","yes");update_post_meta($sid,"_sscn_supply_users",[$id]);echo wp_json_encode(["id"=>$id,"supplier"=>$sid,"name"=>$name,"pass"=>$pass]);'''))
jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));base='http://127.0.0.1:8089'
try:
 r=opener.open(base+'/supplier');html=r.read().decode();assert r.status==200 and '?page_id=8' in r.url and '登录后进入供货工作台' in html
 print('PASS local /supplier redirects guests to all login methods')
 nonce=re.search(r'name="woocommerce-login-nonce" value="([^"]+)"',html)
 assert nonce,'native login nonce'
 data=urllib.parse.urlencode({'username':fixture['name'],'password':fixture['pass'],'woocommerce-login-nonce':nonce[1],'login':'登录'}).encode()
 r=opener.open(urllib.request.Request(base+'/?page_id=8',data=data));html=r.read().decode()
 assert r.url==base+'/supplier' and '目前没有分配给您的供货单' in html,(r.url,'return failed')
 assert 'no-store' in r.headers.get('Cache-Control','')
 print('PASS actual password login returns to /supplier; private portal is not cacheable')
 r=opener.open(base+'/?sscn_supplier=1');assert r.url==base+'/supplier';r.read();print('PASS legacy URL redirects to fixed path')
 wp('if(wp_get_environment_type()!=="local")exit;delete_post_meta('+str(fixture['supplier'])+',"_sscn_supply_users");')
 r=opener.open(base+'/supplier?supplier='+str(fixture['supplier']));assert '此账户尚未关联供应商' in r.read().decode()
 print('PASS unbound user cannot gain access by supplying supplier ID')
finally:
 wp('if(wp_get_environment_type()!=="local")exit;wp_delete_post('+str(fixture['supplier'])+',true);require_once ABSPATH."wp-admin/includes/user.php";wp_delete_user('+str(fixture['id'])+');')
