import urllib.request,urllib.parse,json,re,subprocess,xml.etree.ElementTree as ET
from html.parser import HTMLParser
op=urllib.request.build_opener(urllib.request.ProxyHandler({}))
def get(path):
 url='http://127.0.0.1:18081'+path
 r=op.open(urllib.request.Request(url,headers={'Host':'sockspecs.cn','X-Forwarded-Proto':'https','User-Agent':'SockSpecs-CN-Maintenance-ReadOnly'}),timeout=20)
 return r.status,r.read().decode(),r.headers
class P(HTMLParser):
 def __init__(self):super().__init__();self.bad=[];self.links=0;self.robots=[]
 def handle_starttag(self,t,a):
  d=dict(a)
  if t=='meta' and d.get('name')=='robots':self.robots.append(d.get('content',''))
  if t=='a' and 'pc_compare' in urllib.parse.parse_qs(urllib.parse.urlsplit(d.get('href','')).query,keep_blank_values=True):
   self.links+=1
   if 'nofollow' not in d.get('rel','').split():self.bad.append(d.get('href'))
code,b,h=get('/robots.txt');assert code==200 and 'text/plain' in h.get('Content-Type','') and 'Disallow: /*?*pc_compare=' in b and '/wp-content/uploads/wc-logs/' in b and 'Sitemap: https://sockspecs.cn/' in b
print('PASS robots exclusion + native WooCommerce rules/sitemap')
code,b,h=get('/?sitemap=index');assert ET.fromstring(b).tag.endswith('sitemapindex');print('PASS native XML sitemap')
code,b,h=get('/?rest_route=/wc/store/v1/products&per_page=50');product=next(p for p in json.loads(b) if p.get('type')=='variable');pid=product['id'];u=urllib.parse.urlsplit(product['permalink']);path=u.path+('?' +u.query if u.query else '')
code,b,h=get(path);p=P();p.feed(b);assert code==200 and not any('noindex' in x for x in p.robots);print('PASS normal product indexability')
statepath=path+('&' if '?' in path else '?')+'pc_compare='+str(pid)
code,b,h=get(statepath);p=P();p.feed(b);assert code==200 and not p.bad and any('noindex' in x for x in p.robots),(p.links,p.bad,p.robots);print('PASS product comparison state noindex; rendered state links:',p.links)
for state in ['', '%5B%5D=1']:
 q='/?pc_compare=' if not state else '/?pc_compare'+state
 code,b,h=get(q);p=P();p.feed(b);assert code==200 and any('noindex' in x for x in p.robots)
print('PASS empty/malformed selection noindex')
php = "echo json_encode(array_map(function($p){return array('id'=>$p->ID,'content'=>$p->post_content);}, get_posts(array('post_type'=>'page','post_status'=>'publish','numberposts'=>-1))));"
pages=json.loads(subprocess.check_output(['sudo','-u','sockspecs-cn','wp','--path=/srv/sockspecs-cn/public','eval',php],text=True))
for shortcode in ['pc_catalog','pc_compare']:
 page=next(x for x in pages if '['+shortcode in x['content'])
 code,b,h=get('/?page_id='+str(page['id'])+'&pc_compare='+str(pid));p=P();p.feed(b)
 assert code==200 and p.links and not p.bad and any('noindex' in x for x in p.robots),(shortcode,p.links,p.bad,p.robots)
 print('PASS',shortcode,'state noindex/nofollow:',p.links,'links')
print(subprocess.check_output(['systemctl','is-active','nginx','php8.3-fpm','mysql'],text=True))
