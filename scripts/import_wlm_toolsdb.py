#!/usr/bin/env python3
"""
Importador de fotos de Wiki Loves Monuments a Toolforge ToolsDB (MariaDB)
sin duplicados usando UNIQUE KEY (edition, url_commons) y ON DUPLICATE KEY UPDATE.

Uso:
  python scripts/import_wlm_toolsdb.py --year 2026 --input wlm_2026.csv --db <nombre_bd>
"""

import argparse
import configparser
import csv
from pathlib import Path
import pymysql


def parse_args():
    parser = argparse.ArgumentParser(description="Importa CSV de WLM a ToolsDB sin duplicados.")
    parser.add_argument("--year", type=int, default=2026, help="Año de la edición (por defecto: 2026)")
    parser.add_argument("--input", required=True, help="Ruta al archivo CSV")
    parser.add_argument("--db", required=True, help="Nombre de la base de datos en ToolsDB")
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


def main():
    args = parse_args()
    input_path = Path(args.input)
    if not input_path.exists():
        raise FileNotFoundError(f"No se encontró el archivo: {input_path}")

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

    batch = []
    total = 0
    with conn.cursor() as cur:
        cur.execute(schema_path.read_text(encoding="utf-8"))
        with input_path.open("r", encoding="utf-8-sig", newline="") as f:
            for row in csv.DictReader(f):
                lat = to_float(row.get("lat") or row.get("latitude"))
                lon = to_float(row.get("lon") or row.get("longitude"))
                url_commons = (row.get("url_commons") or row.get("commons_url") or "").strip()
                if lat is None or lon is None or not url_commons:
                    continue

                batch.append((
                    args.year,
                    (row.get("country") or row.get("country_code") or "Desconocido").strip()[:100],
                    (row.get("id_monumento") or row.get("monument_id") or "").strip()[:64],
                    (row.get("nombre_monumento") or row.get("monument_name") or row.get("title") or "Monumento").strip()[:255],
                    (row.get("tipo_monumento") or row.get("monument_type") or "Patrimonio").strip()[:100],
                    (row.get("autor") or row.get("author") or "Anónimo").strip()[:128],
                    lat,
                    lon,
                    url_commons[:512],
                    (row.get("miniatura") or row.get("thumb") or "").strip()[:512],
                ))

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
