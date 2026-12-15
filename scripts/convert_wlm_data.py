#!/usr/bin/env python3
"""
Conversor de datos para Wiki Loves Monuments (vista mundial y por edición).
Genera:
  - data/<year>/wlm_puntos.geojson
  - data/<year>/wlm_stats.json

Uso:
  python scripts/convert_wlm_data.py --year 2026 --input ruta/al/archivo.csv
"""

import argparse
import csv
import json
from collections import Counter
from pathlib import Path


def parse_args():
    parser = argparse.ArgumentParser(description="Genera GeoJSON y stats para WLM por edición.")
    parser.add_argument("--year", default="2026", help="Año de la edición (por defecto: 2026)")
    parser.add_argument("--input", required=True, help="Ruta al archivo CSV de entrada")
    parser.add_argument("--data-dir", default="data", help="Directorio base de datos (por defecto: data)")
    return parser.parse_args()


def to_float(value):
    if value is None:
        return None
    try:
        return float(str(value).strip().replace(",", "."))
    except ValueError:
        return None


def main():
    args = parse_args()
    input_path = Path(args.input)
    if not input_path.exists():
        raise FileNotFoundError(f"No se encontró el archivo de entrada: {input_path}")

    out_dir = Path(args.data_dir) / str(args.year)
    out_dir.mkdir(parents=True, exist_ok=True)

    features = []
    countries = Counter()
    monument_types = Counter()
    authors = Counter()
    monuments = set()
    total_rows = 0

    with input_path.open("r", encoding="utf-8-sig", newline="") as f:
        reader = csv.DictReader(f)
        for row in reader:
            total_rows += 1
            lat = to_float(row.get("lat") or row.get("latitude"))
            lon = to_float(row.get("lon") or row.get("longitude"))
            if lat is None or lon is None:
                continue

            country = (row.get("country") or row.get("country_code") or "Desconocido").strip()
            monument_id = (row.get("id_monumento") or row.get("monument_id") or "").strip()
            monument_name = (row.get("nombre_monumento") or row.get("monument_name") or row.get("title") or "Monumento").strip()
            monument_type = (row.get("tipo_monumento") or row.get("monument_type") or "Patrimonio").strip()
            author = (row.get("autor") or row.get("author") or "Anónimo").strip()
            url_commons = (row.get("url_commons") or row.get("commons_url") or "").strip()
            thumb = (row.get("miniatura") or row.get("thumb") or "").strip()

            countries[country] += 1
            monument_types[monument_type] += 1
            authors[author] += 1
            if monument_id:
                monuments.add(monument_id)

            features.append({
                "type": "Feature",
                "geometry": {
                    "type": "Point",
                    "coordinates": [lon, lat]
                },
                "properties": {
                    "edition": str(args.year),
                    "country": country,
                    "id_monumento": monument_id,
                    "nombre_monumento": monument_name,
                    "tipo_monumento": monument_type,
                    "autor": author,
                    "url_commons": url_commons,
                    "miniatura": thumb
                }
            })

    geojson_path = out_dir / "wlm_puntos.geojson"
    with geojson_path.open("w", encoding="utf-8") as f:
        json.dump({"type": "FeatureCollection", "features": features}, f, ensure_ascii=False)

    stats = {
        "edition": str(args.year),
        "total_fotos": total_rows,
        "fotos_gps": len(features),
        "total_monumentos": len(monuments),
        "total_autores": len(authors),
        "conteo_paises": dict(countries.most_common()),
        "conteo_tipos": dict(monument_types.most_common())
    }
    stats_path = out_dir / "wlm_stats.json"
    with stats_path.open("w", encoding="utf-8") as f:
        json.dump(stats, f, ensure_ascii=False, indent=2)

    print(f"Generado {geojson_path} ({len(features)} puntos) y {stats_path}")


if __name__ == "__main__":
    main()
