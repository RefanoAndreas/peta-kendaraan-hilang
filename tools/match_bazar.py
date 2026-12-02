#!/usr/bin/env python3
"""Cocokkan daftar kendaraan bazar BB ranmor dengan arsip situs + artikel Suara Surabaya.

    python tools/match_bazar.py

Masukan:
  docs/bazar-bb-ranmor-2026-12.csv     daftar 458 unit bazar (hasil ekstraksi PDF resmi)
  https://hilang.refanoandreas.com/wp-json/wp/v2/kendaraan   arsip laporan (REST publik)
  seo-audit/ss-ditemukan.json          arsip artikel SS yang menyebut 'ditemukan'

Keluaran: bazar-cocok.json (daftar kecocokan) + ringkasan di stdout.
Kecocokan = nomor polisi sama (semua tanda baca/spasi dibuang). Plat ganda
("S5095LT/W2984HA") dicek per sisi.
"""
import csv
import json
import os
import re
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CSV = os.path.join(ROOT, "docs", "bazar-bb-ranmor-2026-12.csv")
SS = os.path.join(ROOT, "seo-audit", "ss-ditemukan.json")
OUT = os.path.join(ROOT, "bazar-cocok.json")
REST = "https://hilang.refanoandreas.com/wp-json/wp/v2/kendaraan?per_page=100&page=%d&_fields=id,title,link,date"


def norm(s):
    return re.sub(r"[^A-Z0-9]", "", (s or "").upper())


def plat_dari_slug(url):
    slug = url.rstrip("/").split("/")[-1]
    m = re.match(r"^([a-z]{1,2})-(\d{1,4})-([a-z]{1,3})", slug, re.I)
    return (m.group(1) + " " + m.group(2) + " " + m.group(3)).upper() if m else ""


def baca_bazar():
    out = {}
    with open(CSV, encoding="utf-8-sig") as f:
        for r in csv.DictReader(f):
            for sisi in re.split(r"[/,]", r["nopol"]):
                k = norm(sisi)
                if len(k) >= 4 and k != "NIHIL":
                    out.setdefault(k, []).append(r)
    return out


def baca_arsip():
    items, page = [], 1
    while True:
        try:
            req = urllib.request.Request(REST % page, headers={"User-Agent": "kh-bazar-matcher"})
            data = json.load(urllib.request.urlopen(req, timeout=60))
        except Exception as e:  # halaman terakhir / jaringan
            print("  arsip: berhenti di halaman", page, "->", e)
            break
        if not data:
            break
        items += data
        if len(data) < 100:
            break
        page += 1
    return [
        {"id": i["id"], "plat": plat_dari_slug(i["link"]), "tanggal": i["date"][:10],
         "judul": re.sub(r"<[^>]+>", "", i["title"]["rendered"]), "link": i["link"]}
        for i in items
    ]


PLATE = re.compile(r"\b([A-Z]{1,2})\s?(\d{1,4})\s?([A-Z]{1,3})\b")


def main():
    bazar = baca_bazar()
    print("plat bazar unik:", len(bazar))

    arsip = baca_arsip()
    print("arsip kendaraan situs:", len(arsip))
    kena_arsip = []
    for a in arsip:
        k = norm(a["plat"])
        if k in bazar:
            kena_arsip.append(dict(plat=a["plat"], arsip=a, bazar=bazar[k]))

    artikel = []
    if os.path.exists(SS):
        artikel = json.load(open(SS, encoding="utf-8"))
    print("artikel SS:", len(artikel))
    kena_ss = []
    for p in artikel:
        teks = re.sub(r"\s+", " ", p["title"] + " . " + p["text"])
        for m in PLATE.finditer(teks):
            k = m.group(1) + m.group(2) + m.group(3)
            if k in bazar:
                a, b = max(0, m.start() - 240), min(len(teks), m.end() + 240)
                kena_ss.append(dict(plat=" ".join(m.groups()), bazar=bazar[k], ss_id=p["id"],
                                    ss_tanggal=p["date"][:10], ss_judul=p["title"],
                                    ss_link=p["link"], konteks=teks[a:b]))

    print("cocok dengan arsip situs:", len(kena_arsip))
    print("cocok dengan artikel SS   :", len(kena_ss))
    for h in kena_arsip:
        print("  ARSIP", h["plat"], "->", h["arsip"]["judul"][:70])
    for h in kena_ss:
        print("  SS   ", h["plat"], h["ss_tanggal"], h["ss_judul"][:70])

    json.dump({"kena_arsip": kena_arsip, "kena_ss": kena_ss},
              open(OUT, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print("tulis:", OUT)


if __name__ == "__main__":
    main()
