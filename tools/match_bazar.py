#!/usr/bin/env python3
"""Cocokkan daftar kendaraan bazar BB ranmor dengan arsip situs + artikel Suara Surabaya.

    python tools/match_bazar.py

Masukan:
  docs/bazar-bb-ranmor-2026-12.csv   daftar 458 unit bazar (hasil ekstraksi PDF resmi)
  https://hilang.refanoandreas.com/wp-json/kh/v1/peta?limit=1000&arsip=1
                                     plat ASLI dari meta `kh_plat` (ber-spasi, mis. "L 4136 BAK")
  https://hilang.refanoandreas.com/wp-json/wp/v2/kendaraan   daftar id (pelengkap yang tak punya koordinat)
  seo-audit/ss-ditemukan.json        arsip artikel SS yang menyebut 'ditemukan'

PENTING soal format plat: data bazar menulis plat GANDENG ("L2308ZX"), sedangkan
kolom `kh_plat` di situs menyimpan ber-spasi ("L 2308 ZX"), dan sebagian laporan
warga bisa tersimpan gandeng juga. Perbandingan dilakukan pada bentuk
ternormalisasi: HURUF BESAR, hanya A-Z0-9 (spasi, titik, garis miring dibuang),
dan plat ganda ("S5095LT/W2984HA") dipecah per sisi. Jangan pernah membandingkan
string mentah — "L2308ZX" != "L 2308 ZX" walau kendaraannya sama.

Keluaran: bazar-cocok.json + ringkasan stdout (cocok persis + daftar near-miss
"angka sama, akhiran beda" untuk diperiksa manual).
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
HOST = "https://hilang.refanoandreas.com"
PETA = HOST + "/wp-json/kh/v1/peta?limit=1000&arsip=1"
REST = HOST + "/wp-json/wp/v2/kendaraan?per_page=100&page=%d&_fields=id,title,link,date"
UA = {"User-Agent": "kh-bazar-matcher"}


def norm(s):
    """HURUF BESAR + hanya A-Z0-9 — pembanding format-agnostik."""
    return re.sub(r"[^A-Z0-9]", "", (s or "").upper())


def core(s):
    """Inti plat: huruf depan + angka (akhiran huruf dibuang)."""
    m = re.match(r"^([A-Z]{1,2})(\d{1,4})", norm(s))
    return m.group(1) + m.group(2) if m else None


def sisi_plat(s):
    """Plat bisa ditulis ganda: 'S5095LT/W2984HA' atau 'L5171SG/BK3237PA D'."""
    return [x for x in re.split(r"[/,]", s or "") if norm(x)]


def get_json(url):
    return json.load(urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=90))


def baca_bazar():
    out = {}
    with open(CSV, encoding="utf-8-sig") as f:
        for r in csv.DictReader(f):
            for sisi in sisi_plat(r["nopol"]):
                k = norm(sisi)
                if len(k) >= 4 and k != "NIHIL":
                    out.setdefault(k, []).append(r)
    return out


def plat_dari_slug(url):
    slug = url.rstrip("/").split("/")[-1]
    m = re.match(r"^([a-z]{1,2})-(\d{1,4})-([a-z]{1,3})", slug, re.I)
    return (m.group(1) + " " + m.group(2) + " " + m.group(3)).upper() if m else ""


def baca_arsip():
    """Plat asli dari meta kh_plat (lewat /kh/v1/peta) + pelengkap lewat slug."""
    db, ids = [], set()
    try:
        data = get_json(PETA)
        items = data if isinstance(data, list) else data.get("items", [])
        for it in items:
            if it.get("plat"):
                db.append({"id": it["id"], "plat": it["plat"],
                           "judul": (it.get("judul") or "")[:90], "sumber": "meta kh_plat",
                           "tanggal": it.get("tanggal", "")})
                ids.add(it["id"])
    except Exception as e:
        print("  /kh/v1/peta gagal:", e)

    page = 1
    while True:
        try:
            data = get_json(REST % page)
        except Exception as e:
            print("  wp/v2/kendaraan berhenti di halaman", page, "->", e)
            break
        if not data:
            break
        for i in data:
            if i["id"] in ids:
                continue
            plat = plat_dari_slug(i["link"])
            if plat:
                db.append({"id": i["id"], "plat": plat, "sumber": "slug (tanpa koordinat)",
                           "judul": re.sub(r"<[^>]+>", "", i["title"]["rendered"])[:90],
                           "tanggal": i["date"][:10]})
        if len(data) < 100:
            break
        page += 1
    return db


PLATE = re.compile(r"\b([A-Z]{1,2})\s?(\d{1,4})\s?([A-Z]{1,3})\b")


def main():
    bazar = baca_bazar()
    print("plat bazar unik:", len(bazar))

    arsip = baca_arsip()
    dari_meta = sum(1 for a in arsip if a["sumber"] == "meta kh_plat")
    print("arsip kendaraan situs:", len(arsip), "(%d dari meta kh_plat, sisanya slug)" % dari_meta)

    kena_arsip, near = [], []
    inti_arsip = {}
    for a in arsip:
        for sisi in sisi_plat(a["plat"]):
            k = norm(sisi)
            if k in bazar:
                kena_arsip.append({"plat": sisi, "format_db": a["plat"], "arsip": a, "bazar": bazar[k]})
            c = core(sisi)
            if c:
                inti_arsip.setdefault(c, []).append(a)

    for k, rows in bazar.items():
        c = core(k)
        for a in inti_arsip.get(c, []):
            if norm(a["plat"]) != k:
                near.append({"plat_bazar": rows[0]["nopol"], "plat_db": a["plat"], "id": a["id"],
                             "judul": a["judul"], "kota_bazar": rows[0]["kota"]})

    artikel = json.load(open(SS, encoding="utf-8")) if os.path.exists(SS) else []
    kena_ss = []
    for p in artikel:
        teks = re.sub(r"\s+", " ", p["title"] + " . " + p["text"])
        for m in PLATE.finditer(teks):
            k = m.group(1) + m.group(2) + m.group(3)
            if k in bazar:
                a, b = max(0, m.start() - 240), min(len(teks), m.end() + 240)
                kena_ss.append({"plat": " ".join(m.groups()), "bazar": bazar[k], "ss_id": p["id"],
                                "ss_tanggal": p["date"][:10], "ss_judul": p["title"],
                                "ss_link": p["link"], "konteks": teks[a:b]})

    print("cocok persis dengan arsip situs:", len(kena_arsip))
    print("cocok dengan artikel SS        :", len(kena_ss))
    print("near-miss (angka sama, akhiran beda):", len(near))
    for h in kena_arsip:
        print("  ARSIP", h["format_db"], "-> id", h["arsip"]["id"], h["arsip"]["judul"][:60])
    for h in near:
        print("  NEAR ", h["plat_bazar"], "vs DB", h["plat_db"], "|", h["judul"][:55])

    json.dump({"bazar_total": len(bazar), "arsip_total": len(arsip),
               "kena_arsip": kena_arsip, "kena_ss": kena_ss, "near_miss": near},
              open(OUT, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    print("tulis:", OUT)


if __name__ == "__main__":
    main()
