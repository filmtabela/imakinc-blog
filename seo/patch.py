#!/usr/bin/env python3
"""Idempotent SEO patch. usage: patch.py <domain> <folder of that site's html> [--htaccess]"""
import sys, re, html, json, pathlib
domain, root = sys.argv[1], pathlib.Path(sys.argv[2])
DESC = json.loads((pathlib.Path(__file__).parent / "descriptions.json").read_text(encoding="utf-8")).get(domain, {})
IMAK = domain == "imakinc.com"
ORG = {"@context": "https://schema.org", "@type": "Organization", "name": "IMAK Inc",
       "url": "https://imakinc.com/", "logo": "https://imakinc.com/icon-192.png",
       "email": "info@imakinc.com", "telephone": "+91-90001-71849",
       "address": {"@type": "PostalAddress", "addressLocality": "East Marredpally, Secunderabad",
                   "addressRegion": "Telangana", "postalCode": "500026", "addressCountry": "IN"}}

def add_main(s):
    if re.search(r"<main[\s>]", s, re.I): return s
    body = re.search(r"<body[^>]*>", s, re.I)
    if not body: return s
    start = body.end()
    for pat in (r"</nav>", r'<a class="back"[^>]*>.*?</a>', r"<header>.*?</header>"):
        m = re.compile(pat, re.S).search(s, body.end())
        if m: start = m.end(); break
    end = -1
    for marker in ("<footer", '<p class="foot"', "</body>"):
        end = s.rfind(marker)
        if end > start: break
    if end <= start: return s
    return s[:start] + "\n<main>\n" + s[start:end] + "</main>\n" + s[end:]

def set_desc(s, text):
    tag = '<meta name="description" content="%s">' % html.escape(text, quote=True)
    pat = re.compile(r'<meta\s+name=["\']description["\']\s+content=(["\']).*?\1\s*/?>', re.S | re.I)
    if pat.search(s): return pat.sub(lambda m: tag, s, count=1)
    return s.replace("</head>", tag + "\n</head>", 1)

changed = 0
files = ([root / "blog.html"] + list((root / "blog").glob("*.html"))) if "--only-blog" in sys.argv else root.rglob("*.html")
for p in sorted(f for f in files if f.exists()):
    rel = p.relative_to(root).as_posix()
    old = s = p.read_text(encoding="utf-8", errors="surrogateescape")
    if "</head>" not in s: continue
    s = add_main(s)
    key = "blog.html" if rel == "blog/index.html" else rel
    if key in DESC: s = set_desc(s, DESC[key])
    if IMAK:
        add = ""
        if not re.search(r'rel=["\']canonical["\']', s):
            path = {"index.html": "", "blog.html": "blog.html"}.get(rel, rel[:-5])
            add += '<link rel="canonical" href="https://imakinc.com/%s">\n' % path
        if not re.search(r'rel=["\'](shortcut )?icon["\']', s):
            add += '<link rel="icon" type="image/png" href="/icon-192.png">\n'
        if not re.search(r'"@type"\s*:\s*"Organization"', s):
            add += '<script type="application/ld+json">%s</script>\n' % json.dumps(ORG)
        s = s.replace("</head>", add + "</head>", 1)
    if s != old:
        p.write_text(s, encoding="utf-8", errors="surrogateescape"); changed += 1
    m = re.search(r'<meta\s+name=["\']description["\']\s+content=(["\'])(.*?)\1', s, re.S | re.I)
    n = len(html.unescape(m.group(2))) if m else 0
    if not m or n > 150: print("CHECK description", rel, n)
    if not re.search(r"<main[\s>]", s, re.I): print("CHECK no main", rel)
print(domain, "changed", changed)

if "--htaccess" in sys.argv:
    h = root / ".htaccess"
    s = h.read_text(encoding="utf-8", errors="surrogateescape") if h.exists() else ""
    if "# BEGIN security-headers" not in s:
        s = s.rstrip("\n") + "\n\n" if s else ""
        s += ('# BEGIN security-headers\n<IfModule mod_headers.c>\n'
              'Header always set Strict-Transport-Security "max-age=31536000"\n'
              'Header always set X-Content-Type-Options "nosniff"\n'
              'Header always set X-Frame-Options "SAMEORIGIN"\n'
              '</IfModule>\n# END security-headers\n')
        h.write_text(s, encoding="utf-8", errors="surrogateescape")
