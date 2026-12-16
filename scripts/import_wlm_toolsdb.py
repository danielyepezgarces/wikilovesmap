#!/usr/bin/env python3
"""
Importador de fotos de Wiki Loves Monuments a Toolforge ToolsDB (MariaDB)
sin duplicados usando UNIQUE KEY (edition, url_commons) y ON DUPLICATE KEY UPDATE.

Soporta:
  1) Desde CSV local:
     python3 scripts/import_wlm_toolsdb.py --year 2026 --input wlm_2026.csv --db s58514__wlm
  2) Directo desde categorías de Wikimedia Commons (sin guardar CSV):
     python3 scripts/import_wlm_toolsdb.py --year 2026 --from-commons --db s58514__wlm
"""

import argparse
import configparser
import csv
import json
import re
import urllib.parse
import urllib.request
from pathlib import Path
import pymysql

COMMONS_API = "https://commons.wikimedia.org/w/api.php"
USER_AGENT = "WikiLovesMapBot/1.0 (https://wikilovemoments.toolforge.org)"


def parse_args():
    parser = argparse.ArgumentParser(description="Importa WLM a ToolsDB sin duplicados (CSV o Wikimedia Commons).")
    parser.add_argument("--year", type=int, default=2026, help="Año de la edición (por defecto: 2026)")
    parser.add_argument("--input", help="Ruta al archivo CSV (opcional si usas --from-commons)")
    parser.add_argument("--from-commons", action="store_true", help="Importar directo desde categorías de Wikimedia Commons")
    parser.add_argument("--category", help="Categoría raíz en Commons (por defecto: Category:Images from Wiki Loves Monuments <year>)")
    parser.add_argument("--db", required=True, help="Nombre de la base de datos en ToolsDB (ej. s58514__wlm)")
    parser.add_argument("--host", default="tools.db.svc.wikimedia.cloud", help="Host de ToolsDB")
    parser.add_argument("--cnf", default=str(Path.home() / "replica.my.cnf"), help="Ruta a replica.my.cnf")
    parser.add_argument("--batch-size", type=int, default=500, help="Tamaño de lote para INSERT")
    return parser.parse_args()


def to_float(value):
    if value is None:
        return None
    try:
        return float(str(value).strip().replace(",", "."))
    except ValueError:
        return None


def get_credentials(cnf_path):
    cfg = configparser.ConfigParser()
    cfg.read(cnf_path)
    return cfg["client"]["user"], cfg["client"]["password"]


def commons_get(params):
    query = urllib.parse.urlencode({**params, "format": "json"})
    req = urllib.request.Request(f"{COMMONS_API}?{query}", headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(req, timeout=30) as resp:
        return json.loads(resp.read().decode("utf-8"))


def iter_commons_subcategories(root_cat):
    """Devuelve la categoría raíz y sus subcategorías de países."""
    cats = [root_cat]
    cmcontinue = None
    while True:
        params = {
            "action": "query",
            "list": "categorymembers",
            "cmtitle": root_cat,
            "cmtype": "subcat",
            "cmlimit": "500",
        }
        if cmcontinue:
            params["cmcontinue"] = cmcontinue
        data = commons_get(params)
        for item in data.get("query", {}).get("categorymembers", []):
            cats.append(item["title"])
        cmcontinue = data.get("continue", {}).get("cmcontinue")
        if not cmcontinue:
            break
    return cats


def extract_country_from_cat(cat_title):
    m = re.search(r"in\s+(.+)$", cat_title)
    return m.group(1).strip()[:100] if m else "Desconocido"


def iter_commons_files(year, root_cat):
    """Genera tuplas listas para insertar directamente desde la API de Commons."""
    for cat in iter_commons_subcategories(root_cat):
        country = extract_country_from_cat(cat)
        gcmcontinue = None
        while True:
            params = {
                "action": "query",
                "generator": "categorymembers",
                "gcmtitle": cat,
                "gcmtype": "file",
                "gcmlimit": "50",
                "prop": "coordinates|imageinfo",
                "iiprop": "url|user",
                "iiurlwidth": "640",
            }
            if gcmcontinue:
                params["gcmcontinue"] = gcmcontinue
            data = commons_get(params)
            pages = data.get("query", {}).get("pages", {})
            for page in pages.values():
                coords = page.get("coordinates")
                ii = (page.get("imageinfo") or [{}])[0]
                if not coords or not ii.get("descriptionurl"):
                    continue
                lat = to_float(coords[0].get("lat"))
                lon = to_float(coords[0].get("lon"))
                if lat is None or lon is None:
                    continue
                title = page.get("title", "").replace("File:", "").rsplit(".", 1)[0]
                yield (
                    year,
                    country,
                    "",
                    title[:255] or "Monumento",
                    "Patrimonio",
                    (ii.get("user") or "Anónimo")[:128],
                    lat,
                    lon,
                    ii["descriptionurl"][:512],
                    (ii.get("thumburl") or "")[:512],
                )
            gcmcontinue = data.get("continue", {}).get("gcmcontinue")
            if not gcmcontinue:
                break


def iter_csv_files(year, input_path):
    with input_path.open("r", encoding="utf-8-sig", newline="") as f:
        for row in csv.DictReader(f):
            lat = to_float(row.get("lat") or row.get("latitude"))
            lon = to_float(row.get("lon") or row.get("longitude"))
            url_commons = (row.get("url_commons") or row.get("commons_url") or "").strip()
            if lat is None or lon is None or not url_commons:
                continue
            yield (
                year,
                (row.get("country") or row.get("country_code") or "Desconocido").strip()[:100],
                (row.get("id_monumento") or row.get("monument_id") or "").strip()[:64],
                (row.get("nombre_monumento") or row.get("monument_name") or row.get("title") or "Monumento").strip()[:255],
                (row.get("tipo_monumento") or row.get("monument_type") or "Patrimonio").strip()[:100],
                (row.get("autor") or row.get("author") or "Anónimo").strip()[:128],
                lat,
                lon,
                url_commons[:512],
                (row.get("miniatura") or row.get("thumb") or "").strip()[:512],
            )


def main():
    args = parse_args()
    if not args.from_commons and not args.input:
        raise ValueError("Debes indicar --input <archivo.csv> o --from-commons.")

    user, password = get_credentials(args.cnf)
    conn = pymysql.connect(
        host=args.host,
        user=user,
        password=password,
        database=args.db,
        charset="utf8mb4",
        autocommit=False,
    )

    schema_path = Path(__file__).parent / "schema_wlm_toolsdb.sql"
    upsert_sql = """
        INSERT INTO wlm_photos (
            edition, country, id_monumento, nombre_monumento,
            tipo_monumento, autor, lat, lon, url_commons, miniatura
        ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
        ON DUPLICATE KEY UPDATE
            country = VALUES(country),
            id_monumento = VALUES(id_monumento),
            nombre_monumento = VALUES(nombre_monumento),
            tipo_monumento = VALUES(tipo_monumento),
            autor = VALUES(autor),
            lat = VALUES(lat),
            lon = VALUES(lon),
            miniatura = VALUES(miniatura)
    """

    if args.from_commons:
        root_cat = args.category or f"Category:Images from Wiki Loves Monuments {args.year}"
        rows_iter = iter_commons_files(args.year, root_cat)
    else:
        input_path = Path(args.input)
        if not input_path.exists():
            raise FileNotFoundError(f"No se encontró el archivo: {input_path}")
        rows_iter = iter_csv_files(args.year, input_path)

    batch = []
    total = 0
    with conn.cursor() as cur:
        cur.execute(schema_path.read_text(encoding="utf-8"))
        for item in rows_iter:
            batch.append(item)
            if len(batch) >= args.batch_size:
                cur.executemany(upsert_sql, batch)
                conn.commit()
                total += len(batch)
                batch.clear()

        if batch:
            cur.executemany(upsert_sql, batch)
            conn.commit()
            total += len(batch)

    conn.close()
    print(f"Importación completada sin duplicados: {total} filas procesadas para edición {args.year}.")


if __name__ == "__main__":
    main()
