# Local HTTP test: storefront login, separate binding page and checkout return.
import os,subprocess,json,urllib.request,urllib.parse,http.cookiejar,re,html as html_module
from pathlib import Path
root=str(Path(__file__).resolve().parents[1]);env=dict(os.environ)
def wp(code):
 p=subprocess.run(['bash','tools/wp.sh','--user=sockspecs_cn','eval',code],cwd=root,env=env,capture_output=True,text=True)
 if p.returncode:raise RuntimeError('Local fixture command failed')
 return p.stdout
f=json.loads(wp('''if(wp_get_environment_type()!=="local"||DB_NAME!=="sockspecs_cn")throw new RuntimeException("Local only");$name="landing_".bin2hex(random_bytes(8));$pass=wp_generate_password(30,false);$id=wp_insert_user(["user_login"=>$name,"user_pass"=>$pass,"role"=>"customer","user_email"=>""]);echo wp_json_encode(["id"=>$id,"name"=>$name,"pass"=>$pass,"catalog"=>SockSpecsCN\\Auth\\catalog_url(),"binding"=>SockSpecsCN\\Auth\\binding_url()]);'''))
jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));base='http://127.0.0.1:8089'
try:
 r=opener.open(base+'/?page_id=8');html=r.read().decode();nonce=re.search(r'name="woocommerce-login-nonce" value="([^"]+)"',html)
 data=urllib.parse.urlencode({'username':f['name'],'password':f['pass'],'woocommerce-login-nonce':nonce[1],'login':'登录'}).encode()
 r=opener.open(urllib.request.Request(base+'/?page_id=8',data=data));html=r.read().decode()
 assert r.url==f['catalog'],r.url
 print('PASS native customer password sign-in lands on catalog')
 r=opener.open(base+'/?page_id=8');html=r.read().decode();assert 'id="sscn-bindings"' not in html and '登录与绑定' in html
 print('PASS dashboard keeps navigation without showing binding form')
 r=opener.open(base+'/?page_id=8&edit-account=1');html=r.read().decode()
 assert 'name="password_current"' not in html and 'name="password_1"' not in html and 'readonly' in html
 nonce=re.search(r'name="save-account-details-nonce" value="([^"]+)"',html)[1]
 data=urllib.parse.urlencode({'save-account-details-nonce':nonce,'action':'save_account_details','save_account_details':'保存更改','account_first_name':'测试','account_last_name':'顾客','account_display_name':'资料保存测试','account_email':''}).encode()
 r=opener.open(urllib.request.Request(base+'/?page_id=8&edit-account=1',data=data));html=r.read().decode()
 assert 'woocommerce-error' not in html and 'value="资料保存测试"' in html
 print('PASS email-free profile saves without password inputs')
 link=re.search(r'<a href="([^"]+)">管理邮箱</a>',html);assert link,html[-2000:]
 r=opener.open(html_module.unescape(link[1]));html=r.read().decode();assert 'id="sscn-bindings"' in html and 'sscn-reauth-dialog' not in html
 print('PASS account without email has add-email button leading to verified binding flow')
 r=opener.open(f['binding']);html=r.read().decode();assert 'id="sscn-bindings"' in html and 'sscn-reauth-dialog' not in html
 print('PASS binding form is accessible on its separate account page')
 def post_auth(fields):
  global html
  csrf=re.search(r'name="auth_csrf" value="([^"]+)"',html)[1]
  data=urllib.parse.urlencode(dict(fields,auth_csrf=csrf)).encode()
  with opener.open(urllib.request.Request(base+'/?page_id=8',data=data)) as response:html=response.read().decode()
 post_auth({'sscn_account_action':'begin_binding','binding_action':'email'})
 assert '<dialog open' in html and '添加邮箱前' in html and 'value="email_bind"' not in html
 print('PASS chosen operation opens identity modal, not new-email form')
 post_auth({'sscn_account_action':'password','password':'wrong-fixture-password'})
 assert '<dialog open' in html and 'woocommerce-error' in html
 post_auth({'sscn_account_action':'password','password':f['pass']})
 assert '<dialog open' not in html and 'value="email_bind"' in html and 'sscn-binding-editor' in html
 print('PASS wrong proof stays in modal; correct proof resumes requested email form')
 post_auth({'sscn_account_action':'cancel'})
 assert '<dialog open' not in html and 'value="email_bind"' not in html
 post_auth({'sscn_account_action':'begin_binding','binding_action':'phone'})
 assert '<dialog open' not in html and 'value="phone_bind"' in html
 print('PASS recent proof skips modal; cancellation returns to status cards')
 post_auth({'sscn_account_action':'cancel'})

 try:
  r=opener.open(base+'/wp-admin/users.php?page=sscn-account-merge');html=r.read().decode();assert '合并预览' not in html
 except urllib.error.HTTPError as e:
  assert e.code==403
 print('PASS ordinary customer cannot open admin merge UI')
finally:
 wp('if(wp_get_environment_type()!=="local")exit;require_once ABSPATH."wp-admin/includes/user.php";wp_delete_user('+str(f['id'])+');')
