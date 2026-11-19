"""One-off codemod: wrap the English texts the API sends back (abort(), 'message' =>, withMessages) in __() so the language can be chosen.
Run from the repo root: python tools/bangla/wrap_php.py [--write]. Without --write it only lists what it would change."""
import os
import re
import sys

WRITE = "--write" in sys.argv
ROOT = "api/app"
STR = r"""(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")"""
CTX = [
    re.compile(r"(abort\(\s*\d+\s*,\s*)" + STR),
    re.compile(r"('(?:message|error)'\s*=>\s*)" + STR),
]
WITH = re.compile(r"withMessages\(\[([\s\S]*?)\]\)")
ARROW = re.compile(r"(=>\s*)" + STR)


def last_id(expr):
    return re.findall(r"[A-Za-z_]\w*", expr)[-1]


def worth(text):
    t = " ".join(text.split())
    if not re.search(r"[A-Za-z]{3,}.*\s.*[A-Za-z]{2,}|^[A-Z][a-z]+\.?$", t):
        return False
    return not (re.fullmatch(r"[a-z_.]+", t) or re.search(r"::|->", t))


def convert(single, double, tail):
    """Returns the replacement text for the literal, or None to leave it."""
    if tail.lstrip().startswith("."):  # a piece of a longer, concatenated text
        return None
    if single is not None:
        if "$" in single or not worth(single):
            return None
        return "__('" + single + "')"
    if "\\" in double.replace('\\"', ""):
        return None
    pairs = []

    def sub(m):
        expr = m.group(1) if m.group(1) is not None else m.group(2)
        name = last_id(expr)
        e = ("$" + expr) if m.group(1) is not None else ("$" + m.group(2))
        if name in dict(pairs) and dict(pairs)[name] != e:
            raise ValueError("clash")
        if name not in dict(pairs):
            pairs.append((name, e))
        return ":" + name

    try:
        text = re.sub(r"\{\$([^}]+)\}|\$([A-Za-z_]\w*)", sub, double.replace('\\"', '"'))
    except ValueError:
        return None
    if not worth(text) or "'" in text or "{" in text:
        return None
    # a bare ':name' that already is in the text would be replaced too: only our own placeholders may be there
    if not pairs:
        return "__('" + text + "')"
    arr = ", ".join("'%s' => %s" % (n, e) for n, e in pairs)
    return "__('" + text + "', [" + arr + "])"


changed = 0
skipped = []
for dp, _, files in os.walk(ROOT):
    for f in files:
        if not f.endswith(".php"):
            continue
        path = os.path.join(dp, f)
        src = open(path, encoding="utf-8", newline="").read()
        out = src

        def apply(regex, text):
            def rep(m):
                global changed
                lead = m.group(1)
                new = convert(m.group(2), m.group(3), text[m.end():m.end() + 6])
                if new is None:
                    lit = (m.group(2) if m.group(2) is not None else m.group(3))
                    if worth(lit) and "__(" not in lead:
                        skipped.append((path, lit[:80]))
                    return m.group(0)
                changed += 1
                return lead + new

            return regex.sub(rep, text)

        for rx in CTX:
            out = apply(rx, out)

        def with_block(m):
            inner = apply(ARROW, m.group(1))
            return m.group(0).replace(m.group(1), inner, 1)

        out = WITH.sub(with_block, out)
        if out != src and WRITE:
            open(path, "w", encoding="utf-8", newline="").write(out)

print(("WROTE" if WRITE else "DRY RUN"), changed, "texts wrapped")
for p, t in skipped:
    print("  left as is:", p, "|", t)
