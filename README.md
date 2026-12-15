# 🗺️ WikiLovesMap

Núcleo compartido para mapas interactivos de concursos **Wiki Loves** (Leaflet + MarkerCluster + Lightbox + API PHP/Python).

---

## 🌿 Estructura de Ramas (Multi-Deploy)

Este repositorio está organizado en tres ramas para mantener despliegues independientes compartiendo el mismo motor base:

- **`main`** *(esta rama)*: Núcleo común (motor del mapa, *clustering*, *lightbox*, estilos base y API). No contiene datos específicos de ningún concurso.
- **`wle-colombia`**: Despliegue de **Wiki Loves Earth Colombia** (regiones naturales, departamentos, datos de WLE y WikiDía).
- **`wlm-world`**: Despliegue de **Wiki Loves Monuments (Vista Mundial)** (edición `2026` como principal + ediciones anteriores, filtros por país/tipo y agrupación por monumento).

### Flujo de actualización
Cuando se realizan mejoras generales en `main`, se propagan a cada despliegue con:
```bash
git checkout wle-colombia && git merge main
git checkout wlm-world && git merge main
```

---

## 🚀 Ejecución Local

### Con PHP
```bash
php -S 0.0.0.0:8080
```

### Con Python / Docker
```bash
docker run -d --name wikilovesmap -p 8080:8080 -v "$PWD":/app -w /app php:8.4-cli php -S 0.0.0.0:8080
```

Luego abre [http://localhost:8080/](http://localhost:8080/).
