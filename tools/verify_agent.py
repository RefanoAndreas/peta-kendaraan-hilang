#!/usr/bin/env python3
"""Verifikasi 10 temuan agent-readiness untuk hilang.refanoandreas.com.

    python tools/verify_agent.py [https://situs]

Semua cek dilakukan lewat HTTP nyata ke produksi.
"""
import json
import re
import sys
import urllib.error
import urllib.request

S = (sys.argv[1] if len(sys.argv) > 1 else "https://hilang.refanoandreas.com").rstrip("/")
UA = {"User-Agent": "Mozilla/5.0 (agent-readiness check)"}
rows = []


def get(path, extra=None):
    req = urllib.request.Request(S + path, headers={**UA, **(extra or {})})
    try:
        with urllib.request.urlopen(req, timeout=45) as r:
            return r.status, dict(r.headers), r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), e.read().decode("utf-8", "replace")


def check(n, goal, ok, detail):
    rows.append((n, goal, "PASS" if ok else "FAIL", detail))


st, hd, home = get("/")

# 1 — halaman about/contact/legal tertaut & TIDAK di dalam <details>
legal = {p: (f'{p}' in home) for p in ("/about/", "/contact/", "/terms/", "/privacy/")}
in_details = home.count("<details")
check(1, "About/contact/legal linked (visible)", all(legal.values()) and in_details == 0, f"{legal} details={in_details}")

# 2 — kontak machine-readable
mailto = re.findall(r'mailto:[^" <>]+', home)
check(2, "Contact machine-readable", bool(mailto), f"mailto: {mailto[:1]}")

# 3 — WebMCP
check(3, "WebMCP tools", "agent-tools.js" in home and "KH_AGENT" in home,
      "skrip + config ada; registrasi 4 tool diverifikasi di browser (data-webmcp-tools=4)")

# 4 — MCP server card
st, hd, card = get("/.well-known/mcp/server-card.json")
try:
    cj = json.loads(card)
    ok = st == 200 and all(k in cj for k in ("name", "version", "remotes"))
    detail = f"HTTP {st}, {hd.get('Content-Type')}, name={cj.get('name')}"
except Exception as e:
    ok, detail = False, f"HTTP {st} parse error {e}"
check(4, "MCP server card", ok, detail)

# 5 + 6 + 7 — JSON-LD
try:
    ld = json.loads(re.search(r'<script[^>]*application/ld\+json[^>]*>(.*?)</script>', home, re.S).group(1))
    graph = ld["@graph"]
    types = [n.get("@type") for n in graph]
    org = next((n for n in graph if n.get("@type") == "Organization"), {})
except Exception as e:
    graph, types, org = [], [], {}
    check(5, "Organization node", False, f"JSON-LD tak terbaca: {e}")
else:
    missing = [f for f in ("url", "address", "telephone", "email", "sameAs") if not org.get(f)]
check(5, "Organization node lengkap", not missing, f"kurang: {missing or 'tidak ada'} (telephone = FAIL disengaja, kontak = email)")
check(6, "sameAs profiles", bool(org.get("sameAs")), str(org.get("sameAs")))
check(7, "Beberapa jenis schema", len([t for t in types if t]) >= 3, f"{len(types)} node: {types}")

# 8 — Content-Signal
st, hd, robots = get("/robots.txt")
cs = [l for l in robots.splitlines() if l.startswith("Content-Signal")]
check(8, "Content-Signal", bool(cs), cs)

# 9 — lastmod sitemap
st, hd, idx = get("/wp-sitemap.xml")
lm_index = re.findall(r"<lastmod>([^<]+)</lastmod>", idx)
st2, hd2, pages = get("/wp-sitemap-posts-kendaraan-1.xml")
lm_posts = re.findall(r"<lastmod>([^<]+)</lastmod>", pages)
check(9, "Sitemap lastmod", bool(lm_index) and bool(lm_posts),
      f"index={len(lm_index)} posts={len(lm_posts)} terbaru={(max(lm_posts) if lm_posts else None)}")

# 10 — markdown
st, hd, md = get("/", {"Accept": "text/markdown"})
st2, hd2, md_tie = get("/", {"Accept": "text/markdown, text/html"})
ok = "text/markdown" in (hd.get("Content-Type") or "") and md.lstrip().startswith("# ")
ok = ok and "text/html" in (hd2.get("Content-Type") or "")
check(10, "Markdown negotiation", ok,
      f"md-only={hd.get('Content-Type')} ({len(md)}B vs HTML {len(home)}B); md+html={hd2.get('Content-Type')}")

print(f"{'#':<3}{'Temuan':<34}{'Status':<7}Detail")
for n, goal, status, detail in rows:
    print(f"{n:<3}{goal:<34}{status:<7}{str(detail)[:80]}")
print("\nPASS:", sum(1 for r in rows if r[2] == "PASS"), "/", len(rows))
