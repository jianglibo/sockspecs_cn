#!/usr/bin/env python3
"""Normalize verified USDA archives for explicit CLI MySQL import; no network or site writes."""
import csv,hashlib,io,json,math,pathlib,zipfile
ROOT=pathlib.Path(__file__).resolve().parents[1]
source=ROOT/'.local/food-data/usda'
manifest=json.loads((source/'manifest.json').read_text())
review=json.loads((ROOT/'sscn-commerce/data/food-catalog-zh.json').read_text())
labels={f['id']:f for f in review['foods']}
records={}
def number(x):
 if x is None or x=='':return None
 n=float(x)
 if not math.isfinite(n):raise ValueError('Invalid nutrient')
 return n
def add(fid,description,nutrients,dataset):
 fid=str(fid);assert fid.isdigit() and fid not in records
 energy=next((i for i in (1008,2048,2047) if nutrients.get(i) is not None),None)
 raw_nutrients=dict(nutrients)
 nutrients={k:(v if v is None or v>=0 else None) for k,v in nutrients.items()}
 row=dict(rawNutrients=raw_nutrients,id=fid,description=description,dataset=dataset['dataset'],release=dataset['release'],archiveSha256=dataset['sha256'],kcal=nutrients.get(energy),energyNutrientId=energy,protein=nutrients.get(1003),fat=nutrients.get(1004),carbohydrate=nutrients.get(1005))
 if fid in labels:
  f=labels[fid];assert description==f['description'],('Source changed',fid)
  assert row['kcal'] is not None and row['protein'] is not None
  row['label']=f
 records[fid]=row
for ds in manifest['datasets']:
 p=source/ds['file'];assert hashlib.sha256(p.read_bytes()).hexdigest()==ds['sha256']
 with zipfile.ZipFile(p) as z:
  def csvrows(name):return csv.DictReader(io.TextIOWrapper(z.open(next(n for n in z.namelist() if n.endswith('/'+name))),encoding='utf-8-sig'))
  if ds['dataset']=='SR Legacy':
   nutrients={}
   for n in csvrows('food_nutrient.csv'):
    ni=int(n['nutrient_id'])
    if ni in (1003,1004,1005,1008,2047,2048):nutrients.setdefault(n['fdc_id'],{})[ni]=number(n['amount'])
   for f in csvrows('food.csv'):add(f['fdc_id'],f['description'],nutrients.get(f['fdc_id'],{}),ds)
  else:
   data=json.load(z.open(next(n for n in z.namelist() if n.endswith('.json'))))
   for f in next(v for v in data.values() if isinstance(v,list)):
    ns={}
    for n in f['foodNutrients']:
     ni=n['nutrient']['id']
     if ni in (1003,1004,1005,1008,2047,2048):
      expected='kcal' if ni in (1008,2047,2048) else 'g'
      assert n['nutrient']['unitName'].lower()==expected
      ns[ni]=number(n.get('amount'))
    add(f['fdcId'],f['description'],ns,ds)
assert labels.keys()<=records.keys()
output={'version':review['version'],'sourceManifest':manifest,'foods':list(records.values())}
p=source/'catalog-import.json';p.write_text(json.dumps(output,ensure_ascii=False,separators=(',',':'))+'\n')
print(json.dumps({'records':len(records),'published':len(labels),'file':str(p),'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()},indent=2))
