#!/usr/bin/env python3
"""Reproduce food-reference.json from the official SR Legacy CSV ZIP. Run from repo root."""
import zipfile,csv,io,json,hashlib,pathlib,sys
z=zipfile.ZipFile(sys.argv[1])
def rows(s):return list(csv.DictReader(io.TextIOWrapper(z.open(next(n for n in z.namelist() if n.endswith('/'+s))))))
foods={r['fdc_id']:r for r in rows('food.csv')}; nutrients={}
for r in rows('food_nutrient.csv'):
 if r['nutrient_id'] in ['1003','1008']:nutrients.setdefault(r['fdc_id'],{})[r['nutrient_id']]=float(r['amount'])
items=[
(174030,'牛肉末（90%瘦肉）','肉鱼虾','生重'),
(171077,'鸡胸肉（去皮去骨）','肉鱼虾','生重'),
(168249,'猪里脊（瘦肉）','肉鱼虾','生重'),
(175167,'三文鱼（养殖大西洋鲑）','肉鱼虾','生重'),
(174210,'虾仁','肉鱼虾','生重'),
(171287,'鸡蛋（去壳）','蛋奶豆','生重'),(172217,'全脂牛奶','蛋奶豆','成品'),(171284,'全脂原味酸奶','蛋奶豆','成品'),
(172476,'普通豆腐（石膏凝固）','蛋奶豆','未烹调'),(172449,'嫩豆腐（石膏 / 卤水）','蛋奶豆','未烹调'),(172448,'硬豆腐（石膏 / 卤水）','蛋奶豆','未烹调'),
(174270,'黄豆','蛋奶豆','干重'),(172420,'小扁豆','蛋奶豆','干重'),
(169756,'大米（长粒）','主食','干重'),(173904,'燕麦片（原味）','主食','干重'),(170026,'土豆（带皮）','主食','生重'),
(170379,'西兰花','蔬果坚果','生重'),(173944,'香蕉（去皮）','蔬果坚果','鲜重'),(171688,'苹果（带皮去核）','蔬果坚果','鲜重'),(172430,'花生仁','蔬果坚果','生重'),(171413,'橄榄油','油脂','成品')]
out=[]
for f,name,category,state in items:
 fid=str(f);n=nutrients[fid];assert '1003' in n and '1008' in n
 out.append(dict(id=fid,name=name,category=category,state=state,protein=n['1003'],kcal=n['1008'],unit='个' if f==171287 else 'g',unitGrams=50 if f==171287 else 1,description=foods[fid]['description'],url='https://fdc.nal.usda.gov/food-details/'+fid+'/nutrients'))
order=['174030','171077','171287','172476','169756','172217']
out.sort(key=lambda f:order.index(f['id']) if f['id'] in order else 99)
result=dict(version='usda-sr2018-raw-20261101',source='USDA FoodData Central · SR Legacy（2018）',sourceUrl='https://fdc.nal.usda.gov/download-datasets/',retrieved='2026-11-01',archiveSha256=hashlib.sha256(pathlib.Path(sys.argv[1]).read_bytes()).hexdigest(),foods=out)
pathlib.Path('sscn-commerce/data/food-reference.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n')
print('Extracted', len(out), 'USDA records.')
