#!/usr/bin/env python3
"""Add lines to an add-on's "📝 Unreleased" section, in CHANGELOG.md and .html.

    python tools/changelog-unreleased.py plg_system_csmcpforjrst "🌍 **Translations ...** More text." ...

Each argument is one Markdown bullet (without the leading "- "): **bold** and
`code` are converted for the .html. The section is created above the first
"## <emoji> Version" heading (🚀, 🔒…) when it isn't there yet. A line already present is
skipped, so a re-run changes nothing.
"""
import html, re, sys

HEAD_MD = "## 📝 Unreleased (ships with this add-on's next release)"
HEAD_HTML = "<h2>📝 Unreleased (ships with this add-on's next release)</h2>"


def to_html(md):
    s = html.escape(md, quote=False)
    s = re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', s)
    return re.sub(r'`([^`]+)`', r'<code>\1</code>', s)


def add_md(path, lines):
    text = open(path, encoding='utf-8', newline='').read()
    nl = '\r\n' if '\r\n' in text else '\n'
    new = [l for l in lines if f'- {l}' not in text]
    if not new:
        return
    bullets = nl.join(f'- {l}' for l in new)
    if HEAD_MD in text:
        i = text.index(HEAD_MD) + len(HEAD_MD)
        m = re.compile(r'(\r?\n)(?=## )').search(text, i)
        end = m.start() if m else len(text.rstrip())
        body = text[:end].rstrip()
        text = body + nl + bullets + nl + text[end:]
    else:
        m = re.search(r'^## \S+ Version', text, re.M)
        if not m:
            raise SystemExit(f'{path}: no "## <emoji> Version" heading')
        text = text[:m.start()] + HEAD_MD + nl + nl + bullets + nl + nl + text[m.start():]
    open(path, 'w', encoding='utf-8', newline='').write(text)


def add_html(path, lines):
    text = open(path, encoding='utf-8', newline='').read()
    nl = '\r\n' if '\r\n' in text else '\n'
    new = [to_html(l) for l in lines if f'<li>{to_html(l)}</li>' not in text]
    if not new:
        return
    items = nl.join(f'<li>{l}</li>' for l in new)
    if HEAD_HTML in text:
        i = text.index(HEAD_HTML)
        j = text.index('</ul>', i)
        text = text[:j] + items + nl + text[j:]
    else:
        m = re.search(r'<h2>\S+ Version', text)
        if not m:
            raise SystemExit(f'{path}: no "<h2><emoji> Version" heading')
        text = text[:m.start()] + HEAD_HTML + nl + '<ul>' + nl + items + nl + '</ul>' + nl + text[m.start():]
    open(path, 'w', encoding='utf-8', newline='').write(text)


if __name__ == '__main__':
    addon, lines = sys.argv[1].rstrip('/\\'), sys.argv[2:]
    add_md(f'{addon}/CHANGELOG.md', lines)
    add_html(f'{addon}/CHANGELOG.html', lines)
    print(f'{addon}: {len(lines)} line(s) checked')
