"""One-off codemod: make the texts of the daily admin screens translatable (t("English text")) without changing what English users see.
python tools/bangla/wrap_tsx.py [--write] file...   (paths relative to admin/src). Without --write it only reports.
It wraps: text between tags, placeholder/title/aria-label/label/alt attributes, and toast/setError/setMsg style calls with a plain string.
Texts with {simple} expressions become t("Text {name}", { name: expr }). Anything it cannot do safely is left as it is and listed."""
import json
import os
import re
import sys

WRITE = "--write" in sys.argv
FILES = [a for a in sys.argv[1:] if not a.startswith("--")]
os.chdir(r"C:\Users\Rocky\Desktop\PMS\admin\src")

ENT = {"&amp;": "&", "&nbsp;": " ", "&middot;": "·", "&times;": "×", "&apos;": "'", "&quot;": '"', "&lt;": "<", "&gt;": ">", "&rsquo;": "’", "&ndash;": "–", "&mdash;": "—", "&hellip;": "…", "&bull;": "•"}
SIMPLE = re.compile(r"^[A-Za-z_]\w*(?:\??\.[A-Za-z_]\w*)*$")


def worth(s):
    if not re.search(r"[A-Za-z]{2,}", s):
        return False
    if re.search(r"=>|&&|\|\||[=;\[\]<>]|\w\(|\\n", s):
        return False
    if re.fullmatch(r"[a-z][a-z0-9]*([_-][a-z0-9]+)+", s) or re.match(r"^[a-z]+[A-Z]", s) or re.match(r"^(https?:|/|\.|#|@)", s):
        return False
    if re.fullmatch(r"[a-z]{1,5}", s):
        return False
    return True


def last_id(e):
    return re.findall(r"[A-Za-z_]\w*", e)[-1]


def jstr(s):
    return json.dumps(s, ensure_ascii=False)


def make_call(raw):
    """raw = text as written in JSX / attribute. Returns the t(...) expression or None."""
    if "&" in raw and re.search(r"&#?\w+;", raw):
        raw = re.sub(r"&#?\w+;", lambda m: ENT.get(m.group(0), m.group(0)), raw)
    vars_ = []

    def sub(m):
        e = m.group(1).strip()
        if not SIMPLE.match(e):
            raise ValueError
        n = last_id(e)
        if any(v[0] == n and v[1] != e for v in vars_):
            raise ValueError
        if not any(v[0] == n for v in vars_):
            vars_.append((n, e))
        return "{" + n + "}"

    try:
        text = re.sub(r"\{([^{}]*)\}", sub, raw)
    except ValueError:
        return None
    if re.search(r"[{}]", re.sub(r"\{[A-Za-z_]\w*\}", "", text)):
        return None
    if re.search(r'["`]|\s\?\s|\s:\s|^\s*[):?]|[(]\s*$', text) or text.count("(") != text.count(")"):
        return None
    text = " ".join(text.split())
    if not worth(re.sub(r"\{[A-Za-z_]\w*\}", "", text)):
        return None
    if not vars_:
        return "t(%s)" % jstr(text)
    obj = ", ".join(n if n == e else "%s: %s" % (n, e) for n, e in vars_)
    return "t(%s, { %s })" % (jstr(text), obj)


report = {}
for path in FILES:
    s = open(path, encoding="utf-8", newline="").read()
    nl = "\r\n" if "\r\n" in s else "\n"
    s = s.replace("\r\n", "\n")
    if '"use client"' not in s[:200]:
        print("SKIP (server file):", path)
        continue
    edits = []  # (start, end, replacement)

    for m in re.finditer(r"\b(placeholder|title|aria-label|label|alt)=\"([^\"{}\n]+)\"", s):
        c = make_call(m.group(2))
        if c:
            edits.append((m.start(), m.end(), "%s={%s}" % (m.group(1), c)))
    for m in re.finditer(r"\b(toast(?:\.\w+)?|setError|setMessage|setMsg|setNotice|setSuccess|alert|confirm)\(\s*\"([^\"\n]+)\"", s):
        c = make_call(m.group(2))
        if c:
            a = m.start(2) - 1
            edits.append((a, m.end(), c))
    for m in re.finditer(r">([^<>]*[A-Za-z][^<>]*)<", s):
        raw = m.group(1)
        if "=>" in s[max(0, m.start() - 1):m.start() + 1]:
            continue
        # the character before '>' must not be '=' (arrow) and the text must not be code
        if m.start() > 0 and s[m.start() - 1] in "=-":
            continue
        c = make_call(raw)
        if not c:
            continue
        lead = raw[: len(raw) - len(raw.lstrip())]
        trail = raw[len(raw.rstrip()):]
        edits.append((m.start(1), m.end(1), "%s{%s}%s" % (lead, c, trail)))

    # drop overlaps
    edits.sort()
    clean, last = [], -1
    for e in edits:
        if e[0] >= last:
            clean.append(e)
            last = e[1]
    edits = clean
    if not edits:
        print("nothing:", path)
        continue

    # which component does each edit belong to
    comp = re.compile(r"^(?:export\s+)?(?:default\s+)?(?:async\s+)?function\s+([A-Za-z_]\w*)|^(?:export\s+)?const\s+([A-Z]\w*)\s*(?::[^=]+)?=\s*(?:async\s*)?\(", re.M)
    starts = [(m.start(), m.group(1) or m.group(2), m) for m in comp.finditer(s)]
    need = {}
    manual = set()
    for a, b, r in edits:
        owner = None
        for st, name, m in starts:
            if st < a:
                owner = (st, name, m)
        if owner is None or not owner[1][0].isupper():
            manual.add(owner[1] if owner else "(top level)")
            continue
        need[owner[0]] = owner
    # build output (apply edits from the end)
    out = s
    for a, b, r in reversed(edits):
        out = out[:a] + r + out[b:]
    # inject hook into each component, from the end
    injected = 0
    offsets = sorted(need)
    for st in reversed(offsets):
        _, name, m = need[st]
        # recompute position in `out`: edits before st shift it, so search again by regex from the component name
        mm = re.compile(r"^(?:export\s+)?(?:default\s+)?(?:async\s+)?function\s+" + name + r"\b|^(?:export\s+)?const\s+" + name + r"\b", re.M).search(out)
        i = mm.end()
        # skip the parameter list
        p = out.index("(", i)
        depth, j = 0, p
        while True:
            ch = out[j]
            if ch == "(":
                depth += 1
            elif ch == ")":
                depth -= 1
                if depth == 0:
                    break
            j += 1
        k = out.index("{", j)
        arrow_expr = re.match(r"\s*(?::[^=\n{]+)?\s*=>\s*\(", out[j + 1:k + 1] if k - j < 200 else "") is not None
        between = out[j + 1:k]
        if "=>" in between and not between.strip().endswith("=> {") and "{" not in between.replace("=> {", ""):
            pass
        body_start = k + 1
        # body must be a block: for arrows `=> (` there is no block before the first '{' of JSX; detect
        if re.search(r"=>\s*\($", out[j + 1:k].strip() + "") or ("=>" in between and not between.rstrip().endswith("{") and not between.rstrip().endswith("=>")):
            pass
        nxt = out.find("\nfunction ", body_start)
        seg = out[body_start: nxt if nxt != -1 else len(out)]
        if re.search(r"const\s*\{[^}]*\bt\b[^}]*\}\s*=\s*useLang\(\)", seg):
            continue
        m2 = re.search(r"const\s*\{([^}]*)\}\s*=\s*useLang\(\)", seg)
        if m2:
            a2 = body_start + m2.start(1)
            out = out[:a2] + m2.group(1).rstrip() + ", t " + out[a2 + len(m2.group(1)):]
        else:
            out = out[:body_start] + "\n  const { t } = useLang();" + out[body_start:]
        injected += 1
    if "useLang" in out and not re.search(r"import\s*\{[^}]*useLang[^}]*\}\s*from\s*\"@/lib/i18n\"", out):
        # after the last import line
        last_imp = [m for m in re.finditer(r"^import .*?;\s*$", out, re.M)][-1]
        out = out[: last_imp.end()] + '\nimport { useLang } from "@/lib/i18n";' + out[last_imp.end():]
    report[path] = (len(edits), injected, sorted(manual))
    print("%-70s %4d texts, %d components%s" % (path, len(edits), injected, (", MANUAL: " + ", ".join(sorted(manual))) if manual else ""))
    if WRITE:
        open(path, "w", encoding="utf-8", newline="").write(out.replace("\n", nl))
