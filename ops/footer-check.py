import json, io, collections
from playwright.sync_api import sync_playwright
from PIL import Image, ImageDraw
JS = """() => {
 const W=document.documentElement.clientWidth, r={over:document.documentElement.scrollWidth-W};
 const f=[...document.querySelectorAll('footer,[class*="foot"]')].filter(e=>e.offsetHeight);
 r.footers=f.length; r.year=[...new Set(f.flatMap(e=>(e.innerText.match(/(©|Copyright) *20\\d\\d/gi)||[])))];
 r.out=[]; r.cover=[]; r.tiny=[];
 const texts=[];
 f.forEach(e=>{const w=document.createTreeWalker(e,4);let n;while(n=w.nextNode()){if(!n.textContent.trim()||n.parentElement.closest('script,style'))continue;
   const g=document.createRange();g.selectNodeContents(n);for(const b of g.getClientRects()){texts.push([n,b]);if(b.right>W+1||b.left<-1)r.out.push(n.textContent.trim().slice(0,30));
   if(parseFloat(getComputedStyle(n.parentElement).fontSize)<10)r.tiny.push(n.textContent.trim().slice(0,20))}}});
 for(const [n,b] of texts){if(b.bottom>innerHeight||b.top<0)continue;
   for(const x of [b.left+2,(b.left+b.right)/2,b.right-2]){const t=document.elementFromPoint(x,(b.top+b.bottom)/2);
     if(t&&!t.contains(n)&&!n.parentElement.contains(t)){r.cover.push(n.textContent.trim().slice(0,25)+' <- '+t.tagName+'.'+(t.className||t.id));break}}}
 r.out=[...new Set(r.out)].slice(0,4); r.cover=[...new Set(r.cover)].slice(0,4); r.tiny=[...new Set(r.tiny)].slice(0,3); return r }"""
urls=json.load(open('ops/footer-urls.json')); res=[]; shots=collections.defaultdict(list)
with sync_playwright() as p:
    b=p.chromium.launch()
    for name,vp,mob in (('phone',{'width':390,'height':800},True),('desk',{'width':1280,'height':800},False)):
        c=b.new_context(viewport=vp,is_mobile=mob,has_touch=mob,service_workers='block')
        pg=c.new_page()
        for u in urls:
            try:
                s=pg.goto(u+'?fc=1',wait_until='load',timeout=30000).status
                for _ in range(2):
                    pg.evaluate("window.scrollTo({top:1e7,behavior:'instant'})"); pg.wait_for_timeout(700)
                d=pg.evaluate(JS); d.update(u=u,v=name,s=s); res.append(d)
                host=u.split('/')[2]
                path=u.split(host)[1]
                kind=(host,name,'sub' if path.count('/')>1 or path.startswith('/blog') else 'main')
                bad=d['over']>1 or d['out'] or d['cover']
                if len(shots[kind])<(2 if bad else 1):
                    shots[kind].append((u,Image.open(io.BytesIO(pg.screenshot())).convert('RGB')))
            except Exception as e:
                res.append(dict(u=u,v=name,err=str(e)[:80]))
        c.close()
    # a future clock must move the year
    pg=b.new_page(); pg.add_init_script("const D=Date;Date=class extends D{constructor(...a){a.length?super(...a):super(2031,0,2)}}")
    for u in ('https://imakinc.com/','https://ftech.co.in/','https://imraankhan.in/','https://www.theplatinumcapital.com/'):
        pg.goto(u,wait_until='load'); pg.wait_for_timeout(1500); res.append(dict(u=u,v='2031',year=pg.evaluate(JS)['year']))
    b.close()
json.dump(res,open('out/report.json','w'))
for v in ('phone','desk'):
    items=[x for k,l in shots.items() if k[1]==v for x in l]
    w,h=items[0][1].size; cols=6 if v=='phone' else 3
    sheet=Image.new('RGB',(cols*w,((len(items)+cols-1)//cols)*(h//2+30)),'red')
    for i,(u,im) in enumerate(items):
        x,y=(i%cols)*w,(i//cols)*(h//2+30)
        sheet.paste(im.crop((0,h//2,w,h)),(x,y+30)); ImageDraw.Draw(sheet).text((x+4,y+8),u[8:70],fill='white')
    sheet.thumbnail((1800,2400)); sheet.save(f'out/{v}.jpg',quality=80)
# recheck
