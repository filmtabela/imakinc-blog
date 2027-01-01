#!/usr/bin/env python3
"""Footer copyright year: never below 2027, follows the visitor's clock. Safe to re-run."""
import sys, re, pathlib
SNIP = ('<script id="cy">(function(){var y=Math.max(2027,new Date().getFullYear()),w=document.createTreeWalker(document.body,4),n;'
        'while(n=w.nextNode())if(n.parentElement.closest(\'footer,[class*="foot"]\'))n.nodeValue=n.nodeValue.replace('
        '/(©|Copyright)( *)20[0-9][0-9]/,function(m,a,b){return a+b+y})})()</script>')
MARK = r'(?:©|&copy;|&#169;|Copyright)'
YEAR = re.compile('(' + MARK + r'\s*(?:<span[^>]*>)?)20\d\d')
ANY = re.compile(MARK + r'\s*(?:<span[^>]*>)?(?:20\d\d|\$\{)')

def fix(s):
    done = False
    def block(m):
        nonlocal done
        b = m.group(0)
        if not ANY.search(b): return b
        done = True
        b = YEAR.sub(lambda h: h.group(1) + '2027', b)
        return b if s[m.end():].lstrip().startswith('<script id="cy">') else b + '\n' + SNIP
    out = re.sub(r'<footer\b.*?</footer>', block, s, flags=re.S)
    if done: return out
    # footers built from <div class="...foot...">
    i = re.search(r'<\w+[^>]*class="[^"]*foot', s)
    if i and ANY.search(s[i.start():]) and '</body>' in s:
        tail = YEAR.sub(lambda h: h.group(1) + '2027', s[i.start():])
        if 'id="cy"' not in tail:
            j = tail.rfind('</body>'); tail = tail[:j] + SNIP + '\n' + tail[j:]
        return s[:i.start()] + tail
    return s

if __name__ == '__main__':
    changed, left = 0, []
    for a in sys.argv[1:]:
        a = pathlib.Path(a)
        files = [a] if a.is_file() else [p for p in a.rglob('*') if p.suffix in ('.html', '.htm', '.php', '.js', '.mjs') and 'node_modules' not in p.parts]
        for p in files:
            s = p.read_bytes().decode('utf-8', 'surrogateescape')
            n = fix(s)
            if n != s:
                p.write_bytes(n.encode('utf-8', 'surrogateescape')); changed += 1
            if ANY.search(n) and 'id="cy"' not in n: left.append(str(p))
    print('changed', changed, '| year text without auto-update:', left[:20])
