#!/usr/bin/env python3
"""
Тёмная тема админ-панели: читает admin/assets/admin.css (до маркера тёмной темы),
для каждого правила со светлыми цветами пишет пару `html.dark <селектор>{...}` с тёмными цветами
и заменяет блок между маркерами в конце файла. Запуск после любой правки стилей:
    python3 tools/dark-css.py
"""
import re, sys, colorsys, pathlib

CSS = pathlib.Path(__file__).resolve().parent.parent / 'admin/assets/admin.css'
START = '/* ===== ТЁМНАЯ ТЕМА (собрано tools/dark-css.py — руками не править) ===== */'
END = '/* ===== конец тёмной темы ===== */'

VARS = """html.dark{color-scheme:dark;
  --light:#000; --ink:#F2F2F7; --muted:#98989F; --line:rgba(84,84,88,.55);
  --fill:rgba(118,118,128,.26); --fill2:rgba(118,118,128,.16);
  --peach:#3A2616; --orange-d:#FF9F45; --green:#30D158; --red:#FF453A;
  --ios-green:#30D158; --ios-red:#FF453A; --ios-blue:#0A84FF; --ios-purple:#BF5AF2; --ios-teal:#40C8E0;
  --sh:none; --slate:#1C1C1E; --slate2:#2C2C2E; --slate3:#3A3A3C; --sline:#38383A}
html.dark body{background:#000}
html.dark input,html.dark select,html.dark textarea{color:var(--ink)}
html.dark ::placeholder{color:#6C6C70}
html.dark img{opacity:.92}
"""

CARD = (28, 28, 30)     # #1C1C1E — карточки
RAISED = (44, 44, 46)   # #2C2C2E — серые подложки
TEXT = (242, 242, 247)

def parse_color(tok):
    tok = tok.strip()
    if tok.startswith('#'):
        h = tok[1:]
        if len(h) in (3, 4): h = ''.join(c * 2 for c in h)
        if len(h) not in (6, 8): return None
        r, g, b = (int(h[i:i + 2], 16) for i in (0, 2, 4))
        a = int(h[6:8], 16) / 255 if len(h) == 8 else 1.0
        return r, g, b, a
    m = re.match(r'rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+))?\s*\)', tok)
    if m: return int(m[1]), int(m[2]), int(m[3]), float(m[4]) if m[4] else 1.0
    return None

def fmt(r, g, b, a=1.0):
    r, g, b = (max(0, min(255, round(x))) for x in (r, g, b))
    return '#%02X%02X%02X' % (r, g, b) if a >= 0.999 else 'rgba(%d,%d,%d,%s)' % (r, g, b, ('%.2f' % a).rstrip('0').rstrip('.'))

def hls(r, g, b):
    return colorsys.rgb_to_hls(r / 255, g / 255, b / 255)

def map_bg(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if (r, g, b) == (255, 255, 255): return fmt(*CARD, a) if a >= 0.6 else None   # полупрозрачный белый — подсветка, не фон
    if l > 0.86:
        if s < 0.25 or max(r, g, b) - min(r, g, b) < 12:       # серая подложка
            return fmt(*RAISED, a) if l < 0.975 else fmt(*CARD, a)
        mn = min(r, g, b); k = 2.6                               # пастель → тёмный оттенок того же цвета
        return fmt(CARD[0] + (r - mn) * k, CARD[1] + (g - mn) * k, CARD[2] + (b - mn) * k, a)
    if l < 0.12 and a < 1: return fmt(255, 255, 255, min(1, a * 1.3))  # тень/заливка чёрным → белым
    return None

def map_text(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if l < 0.32 and (s < 0.3 or l < 0.2): return fmt(*TEXT, a)  # тёмно-серый текст → светлый
    if l < 0.5 and s >= 0.3:                                      # тёмный цветной → светлее
        rr, gg, bb = colorsys.hls_to_rgb(h, min(0.72, l + 0.3), min(1, s))
        return fmt(rr * 255, gg * 255, bb * 255, a)
    return None

def map_border(c):
    r, g, b, a = c
    h, l, s = hls(r, g, b)
    if l > 0.8 and s < 0.5: return 'rgba(255,255,255,.12)'
    if l > 0.8: return map_bg(c)
    if l < 0.35 and s < 0.3 and a < 1: return fmt(255, 255, 255, min(.3, a * 1.4))
    return None

COLOR_RE = re.compile(r'#[0-9a-fA-F]{3,8}\b|rgba?\([^)]*\)')
PROPS = {
    'background': map_bg, 'background-color': map_bg, 'background-image': map_bg,
    'color': map_text, 'fill': map_text, 'stroke': map_text,
    'border': map_border, 'border-color': map_border, 'border-top': map_border, 'border-bottom': map_border,
    'border-left': map_border, 'border-right': map_border, 'outline': map_border,
}

def map_value(prop, val):
    fn = PROPS.get(prop)
    if not fn: return None
    changed = False
    def rep(m):
        nonlocal changed
        c = parse_color(m[0])
        if not c: return m[0]
        n = fn(c)
        if n and n.lower() != m[0].lower(): changed = True; return n
        return m[0]
    out = COLOR_RE.sub(rep, val)
    if prop in ('background', 'background-color') and re.fullmatch(r'\s*white\s*(!important)?\s*', val):
        out, changed = val.replace('white', fmt(*CARD)), True
    return out if changed else None

def dark_sel(s):
    # :where() не добавляет веса селектору — тёмное правило перекрывает только «своё» светлое
    s = s.strip()
    if not s or s.startswith(':root') or s.startswith('@'): return None
    if s.startswith('html'): return ':where(html.dark)' + s[4:] if s[4:5] in ('', ' ', '.', ':', '[', '>') else None
    return ':where(html.dark) ' + s

def strip_comments(css):
    return re.sub(r'/\*.*?\*/', '', css, flags=re.S)

def walk(css):
    """Отдаёт (media, selector, body) для плоских правил и правил внутри @media."""
    i, n = 0, len(css)
    def block(start):
        depth, j = 1, start
        while j < n and depth:
            if css[j] == '{': depth += 1
            elif css[j] == '}': depth -= 1
            j += 1
        return css[start:j - 1], j
    while i < n:
        k = css.find('{', i)
        if k < 0: break
        head = css[i:k].strip()
        inner, i = block(k + 1)
        if head.startswith('@media print'):
            continue
        if head.startswith('@media') or head.startswith('@supports'):
            for _, sel, body in walk(inner): yield head, sel, body
        elif head.startswith('@'):
            continue
        else:
            yield None, head, inner

def group(p):
    return 'background' if p.startswith('background') else ('border' if p.startswith('border') else p)

def build(src):
    decls = []   # (media, селектор, свойство, значение)
    for media, sel, body in walk(strip_comments(src)):
        for d in body.split(';'):
            if ':' not in d: continue
            p, v = d.split(':', 1)
            for part in sel.split(','):
                decls.append((media, part.strip(), p.strip().lower(), v.strip()))
    last = {}
    for i, (m, s, p, v) in enumerate(decls): last[(m, s, group(p))] = i
    out = [VARS]
    for i, (m, s, p, v) in enumerate(decls):
        if last[(m, s, group(p))] != i and group(p) != 'border': continue   # потом перекрыто — не трогаем
        ds = dark_sel(s); nv = map_value(p, v)
        if not ds or not nv: continue
        rule = f'{ds}{{{p}:{nv}}}'
        out.append(f'{m}{{{rule}}}' if m else rule)
    return '\n'.join(out)

text = CSS.read_text(encoding='utf-8')
base = text.split(START)[0].rstrip() + '\n'
dark = build(base)
CSS.write_text(base + '\n' + START + '\n' + dark + '\n' + END + '\n', encoding='utf-8')
print('тёмная тема: правил', dark.count('{') - dark.count('@media'), file=sys.stderr)
