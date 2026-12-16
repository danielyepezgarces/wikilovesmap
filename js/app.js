/**
 * Wiki Loves Earth Colombia 2026 - Interactive Map & Photo Explorer
 * Modern Vanilla JS implementation with Leaflet & MarkerCluster
 * Optimizado para alto rendimiento y visualización de fotos con y sin GPS
 */

const WORLD_CENTER = [20, 0];
const WORLD_ZOOM = 2;

// Global State
const state = {
  map: null,
  currentEdition: 'wle',
  selectedYear: new URLSearchParams(window.location.search).get('edition') || '2026',
  allPoints: [],        // Fotografías con coordenadas para el mapa
  filteredPoints: [],   // Puntos filtrados activos en Leaflet
  allPhotos: [],        // Colección completa de las fotos (con y sin GPS)
  filteredPhotos: [],   // Colección filtrada activa para galería lateral y visor
  regionsGeoJSON: null,
  departmentsGeoJSON: null,
  regionsLayer: null,
  departmentsLayer: null,
  clusterGroup: null,
  activeRegion: 'all',
  activeDepartment: 'all',
  activeAuthor: 'all',
  activeCountry: 'all',
  activeMonumentType: 'all',
  countryHighlightSeq: 0,
  searchQuery: '',
  showRegionsLayer: false,
  showDepartmentsLayer: false,
  currentLightboxIndex: -1,
  stats: window.PHP_STATS || null,
  galleryPage: 1,
  galleryPageSize: 24,
  wlePoints: null,
  wlePhotos: null,
  wleStats: null
};

// Coordenadas de referencia
const COLOMBIA_CENTER = [4.570868, -74.297333];
// Quinta de Bolívar centrada exactamente según coordenadas solicitadas
const QUINTA_BOLIVAR_CENTER = [4.602750055311261, -74.06302009720528];

// Region color palette (High-contrast distinct chromatic palette)
const REGION_COLORS = {
  'Andina': '#2563eb',     // Azul Real
  'Caribe': '#f59e0b',     // Ámbar / Amarillo Sol
  'Pacífica': '#06b6d4',   // Turquesa / Cian Pacífico
  'Orinoquía': '#ea580c',  // Naranja Atardecer Llanero
  'Amazonía': '#16a34a',   // Verde Selva Amazónica
  'Insular': '#9333ea',     // Violeta / Púrpura
  'Sin Región': '#94a3b8'  // Gris Slate para fotos sin GPS
};

function t(key) {
  return (window.WLM_I18N && typeof window.WLM_I18N.t === 'function') ? window.WLM_I18N.t(key) : key;
}

document.addEventListener('DOMContentLoaded', async () => {
  if (window.WLM_I18N) {
    window.WLM_I18N.applyDomTranslations();
    const langSelect = document.getElementById('lang-selector');
    if (langSelect) {
      window.WLM_I18N.LANGUAGES.forEach(({ code, name }) => {
        const opt = document.createElement('option');
        opt.value = code;
        opt.textContent = name;
        if (code === window.WLM_I18N.getLang()) opt.selected = true;
        langSelect.appendChild(opt);
      });
      langSelect.addEventListener('change', (e) => {
        window.WLM_I18N.setLang(e.target.value);
        if (typeof window.refreshWlmFilters === 'function') {
          window.refreshWlmFilters(state.allPoints);
        }
        updateFilters(null);
      });
    }
  }
  // Detectar si se debe activar WikiDía por URL (/wikidia, ?edition=wikidia, o #wikidia)
  const urlParams = new URLSearchParams(window.location.search);
  const isWikidiaRoute = 
    window.INITIAL_EDITION === 'wikidia' || 
    urlParams.get('edition') === 'wikidia' || 
    window.location.hash.toLowerCase() === '#wikidia' ||
    window.location.pathname.includes('/wikidia');

  initMap(isWikidiaRoute ? 'wikidia' : 'wle');
  setupEventListeners();

  if (isWikidiaRoute) {
    state.currentEdition = 'wikidia';
    // Carga diferida en background de los datos de WLE para cuando el usuario cambie de pestaña
    fetch('data/colombia_regiones.geojson').then(r => r.json()).then(res => { state.regionsGeoJSON = res; }).catch(() => {});
    Promise.all([
      fetch('data/wle_colombia_puntos.geojson').then(r => r.json()),
      fetch('data/wle_colombia_fotos.json').then(r => r.json()),
      fetch('data/wle_colombia_stats.json').then(r => r.json())
    ]).then(([pts, fotos, stats]) => {
      state.wlePoints = pts.features || [];
      state.wlePhotos = fotos || [];
      state.wleStats = stats;
    }).catch(() => {});

    await switchEdition('wikidia', false);
  } else {
    await loadData();
    populateFilterDropdowns();
    updateFilters();
  }

  // Responder a eventos de navegación atrás/adelante del navegador
  window.addEventListener('popstate', (e) => {
    const isWikidia = window.location.pathname.includes('/wikidia') || window.location.search.includes('edition=wikidia');
    switchEdition(isWikidia ? 'wikidia' : 'wle', false);
  });

  // Responder a cambios de hash en vivo (#wikidia / #wle)
  window.addEventListener('hashchange', () => {
    if (window.location.hash.toLowerCase() === '#wikidia') {
      switchEdition('wikidia');
    } else if (window.location.hash.toLowerCase() === '#wle') {
      switchEdition('wle');
    }
  });
});

/**
 * Initialize Leaflet Map
 */
function initMap(initialMode = 'wle') {
  const isWikidia = initialMode === 'wikidia' || state.currentEdition === 'wikidia';

  state.map = L.map('map', {
    center: isWikidia ? QUINTA_BOLIVAR_CENTER : WORLD_CENTER,
    zoom: isWikidia ? 18 : WORLD_ZOOM,
    zoomControl: false,
    minZoom: 2,
    maxZoom: 20,
    worldCopyJump: true
  });

  // Zoom control on top-left
  L.control.zoom({ position: 'topleft' }).addTo(state.map);

  // Recenter Colombia / Quinta de Bolivar Control
  const RecenterControl = L.Control.extend({
    options: { position: 'topleft' },
    onAdd: function() {
      const container = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-recenter-bar');
      const btn = L.DomUtil.create('a', 'leaflet-control-recenter-btn', container);
      btn.id = 'recenter-btn';
      btn.href = '#';
      btn.title = 'Centrar mapa';
      btn.setAttribute('role', 'button');
      btn.setAttribute('aria-label', 'Centrar mapa');
      btn.innerHTML = '<i class="fa-solid fa-crosshairs"></i>';
      L.DomEvent.disableClickPropagation(container);
      L.DomEvent.on(btn, 'click', (e) => {
        L.DomEvent.preventDefault(e);
        const inWikidia = state.currentEdition === 'wikidia' || window.location.pathname.includes('/wikidia') || window.location.search.includes('edition=wikidia');
        if (inWikidia) {
          state.map.setView(QUINTA_BOLIVAR_CENTER, 18);
        } else {
          state.map.setView(WORLD_CENTER, WORLD_ZOOM);
        }
      });
      return container;
    }
  });
  state.map.addControl(new RecenterControl());

  // 100% Free / Open Source Tile Layers
  const wikimedia = L.tileLayer('https://maps.wikimedia.org/osm-intl/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors, &copy; <a href="https://wikimediafoundation.org/wiki/Maps_Terms_of_Use" target="_blank">Wikimedia Maps</a>',
    maxZoom: 20,
    maxNativeZoom: 19
  });

  const osm = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
    maxZoom: 20,
    maxNativeZoom: 19
  });

  const openTopo = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a>, SRTM | &copy; <a href="https://opentopomap.org" target="_blank">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/" target="_blank">CC-BY-SA</a>)',
    subdomains: 'abc',
    maxZoom: 20,
    maxNativeZoom: 17
  });

  // Basemap por defecto: Wikimedia Maps Oficial
  wikimedia.addTo(state.map);

  // Control de capas para mapas base (100% funcionales y Open Source)
  const baseMaps = {
    '<i class="fa-solid fa-earth-americas"></i> Wikimedia Maps (Oficial)': wikimedia,
    '<i class="fa-solid fa-map"></i> OpenStreetMap (Estándar)': osm,
    '<i class="fa-solid fa-mountain-sun"></i> OpenTopoMap (Relieve)': openTopo
  };

  L.control.layers(baseMaps, null, { position: 'topright' }).addTo(state.map);

  // Initialize MarkerClusterGroup
  state.clusterGroup = L.markerClusterGroup({
    showCoverageOnHover: false,
    maxClusterRadius: 45,
    spiderfyOnMaxZoom: true,
    zoomToBoundsOnClick: true,
    iconCreateFunction: function(cluster) {
      const count = cluster.getChildCount();
      let c = 'marker-cluster-';
      if (count < 10) c += 'small';
      else if (count < 50) c += 'medium';
      else c += 'large';

      return new L.DivIcon({
        html: `<div><span>${count}</span></div>`,
        className: 'marker-cluster ' + c,
        iconSize: new L.Point(40, 40)
      });
    }
  });

  state.map.addLayer(state.clusterGroup);
}

function normalizeWlmFeatures(features) {
  if (!Array.isArray(features)) return [];
  return features.map((f, idx) => {
    const p = f.properties || {};
    const coords = (f.geometry && Array.isArray(f.geometry.coordinates)) ? f.geometry.coordinates : [0, 0];
    const lon = Number(coords[0]);
    const lat = Number(coords[1]);
    const hasCoords = Number.isFinite(lat) && Number.isFinite(lon) && (lat !== 0 || lon !== 0);
    const id = p.id || (idx + 1);
    const thumb = p.thumbnail_url || p.miniatura || p.thumb_url || p.img_url || '';
    const commonsUrl = p.commons_url || p.url_commons || '#';
    const monumentName = p.monument_name || p.nombre_monumento || p.nombre || t('monument');
    const monumentType = p.monument_type || p.tipo_monumento || p.desc || t('heritage');
    const monumentId = p.monument_id || p.id_monumento || '';
    const author = p.author || p.autor || t('anonymous');
    const country = p.country || p.departamento || t('unknown');
    const props = {
      ...p,
      id,
      country,
      monument_id: monumentId,
      monument_name: monumentName,
      monument_type: monumentType,
      author,
      nombre: monumentName,
      desc: monumentType,
      departamento: country,
      region: p.region || country,
      autor: author,
      fecha: p.fecha || p.edition || state.selectedYear || '2026',
      commons_url: commonsUrl,
      thumb_url: thumb,
      img_url: p.img_url || thumb,
      map_url: p.map_url || (hasCoords ? `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}#map=16/${lat}/${lon}` : '#'),
      has_gps: hasCoords,
      lat: hasCoords ? lat : null,
      lng: hasCoords ? lon : null
    };
    return {
      ...f,
      properties: props
    };
  });
}

/**
 * Load Data files asynchronously
 */
async function loadData() {
  try {
    showLoading(true);

    const yearParam = encodeURIComponent(state.selectedYear || '2026');
    const [pointsRes, statsRes] = await Promise.all([
      fetch(`api.php?action=points&edition=${yearParam}`).then(r => r.ok ? r.json() : { features: [] }).catch(() => ({ features: [] })),
      fetch(`api.php?action=stats&edition=${yearParam}`).then(r => r.ok ? r.json() : null).catch(() => null)
    ]);

    const normalized = normalizeWlmFeatures(pointsRes.features || []);
    state.allPoints = normalized;
    state.filteredPoints = normalized;
    state.allPhotos = normalized.map(f => f.properties);
    state.filteredPhotos = [...state.allPhotos];
    if (statsRes) {
      state.stats = statsRes;
    }

    renderStatsSummary();
    renderRegionsLayer();
    if (typeof window.refreshWlmFilters === 'function') {
      window.refreshWlmFilters(state.allPoints);
    }
    updateFilters(null);
    showLoading(false);
  } catch (error) {
    console.error('Error cargando datos:', error);
    showLoading(false);
  }
}

/**
 * Render Region Polygons Layer
 */
function renderRegionsLayer() {
  if (state.regionsLayer) {
    state.map.removeLayer(state.regionsLayer);
  }

  state.regionsLayer = L.geoJSON(state.regionsGeoJSON, {
    style: function(feature) {
      const regName = feature.properties.nombre_region;
      const color = REGION_COLORS[regName] || feature.properties.color || '#2563eb';
      return {
        fillColor: color,
        weight: 2,
        opacity: 0.85,
        color: color,
        dashArray: '3',
        fillOpacity: 0.2
      };
    },
    onEachFeature: function(feature, layer) {
      const props = feature.properties;
      const regColor = REGION_COLORS[props.nombre_region] || props.color || '#2563eb';
      const count = (state.stats?.conteo_regiones && state.stats.conteo_regiones[props.nombre_region]) || 0;
      
      layer.bindTooltip(`
        <div style="font-weight:700; color:#ffffff; font-size:13px; margin-bottom:2px;"><span style="display:inline-block; width:10px; height:10px; border-radius:50%; background:${regColor}; margin-right:6px; vertical-align:middle;"></span>Región ${props.nombre_region}</div>
        <div style="font-size:12px; color:#38bdf8; font-weight:600;">${count} fotos geolocalizadas</div>
        <div style="font-size:11px; color:#e2e8f0; margin-top:4px;">Departamentos: ${props.departamentos.slice(0, 4).join(', ')}${props.departamentos.length > 4 ? '...' : ''}</div>
      `, { sticky: true, className: 'region-tooltip' });

      layer.on({
        mouseover: function(e) {
          const l = e.target;
          l.setStyle({
            weight: 3,
            fillOpacity: 0.35
          });
          l.bringToFront();
        },
        mouseout: function(e) {
          state.regionsLayer.resetStyle(e.target);
        },
        click: function(e) {
          const chip = document.querySelector(`.chip-btn[data-region="${props.nombre_region}"]`);
          if (chip) chip.click();
        }
      });
    }
  });

  if (state.showRegionsLayer) {
    state.regionsLayer.addTo(state.map);
  }
}

/**
 * Render Departments Polygons Layer (Lazy loaded)
 */
function renderDepartmentsLayer() {
  if (state.departmentsLayer) {
    state.map.removeLayer(state.departmentsLayer);
  }

  state.departmentsLayer = L.geoJSON(state.departmentsGeoJSON, {
    style: function(feature) {
      return {
        fillColor: '#64748b',
        weight: 1.5,
        opacity: 0.7,
        color: '#94a3b8',
        fillOpacity: 0.08
      };
    },
    onEachFeature: function(feature, layer) {
      const props = feature.properties;
      const count = (state.stats?.conteo_departamentos && state.stats.conteo_departamentos[props.nombre_formato]) || 0;

      layer.bindTooltip(`
        <div style="font-weight:700; color:#ffffff; font-size:12px;">${props.nombre_formato}</div>
        <div style="font-size:11px; color:#38bdf8; margin-top:2px;">Región ${props.region} &bull; ${count} fotos</div>
      `, { sticky: true, className: 'dept-tooltip' });

      layer.on({
        mouseover: function(e) {
          e.target.setStyle({ weight: 2.5, color: '#38bdf8', fillOpacity: 0.25 });
        },
        mouseout: function(e) {
          state.departmentsLayer.resetStyle(e.target);
        },
        click: function(e) {
          const select = document.getElementById('filter-department');
          if (select) {
            select.value = props.nombre_formato;
            select.dispatchEvent(new Event('change'));
          }
        }
      });
    }
  });

  if (state.showDepartmentsLayer) {
    state.departmentsLayer.addTo(state.map);
  }
}

/**
 * Create custom colored Leaflet icon based on region
 */
function createMarkerIcon(regionName) {
  const color = REGION_COLORS[regionName] || '#10b981';
  return L.divIcon({
    className: 'custom-photo-marker',
    html: `
      <div style="
        background-color: ${color};
        width: 14px;
        height: 14px;
        border-radius: 50%;
        border: 2px solid #ffffff;
        box-shadow: 0 0 6px rgba(0,0,0,0.5), 0 0 10px ${color}80;
        cursor: pointer;
        transition: transform 0.2s ease;
      "></div>
    `,
    iconSize: [14, 14],
    iconAnchor: [7, 7]
  });
}

const commonsExtMetaCache = new Map();

function stripHtmlTags(html) {
  if (!html) return '';
  const tmp = document.createElement('div');
  tmp.innerHTML = html;
  return (tmp.textContent || tmp.innerText || '').trim();
}

function extractCommonsFileTitle(commonsUrl) {
  if (!commonsUrl || !commonsUrl.includes('/wiki/')) return '';
  const idx = commonsUrl.indexOf('/wiki/');
  let title = commonsUrl.slice(idx + 6).split('#')[0].split('?')[0];
  try {
    title = decodeURIComponent(title);
  } catch (_) {}
  return title.startsWith('File:') ? title : '';
}

async function enrichMonumentInfobox(props, containerId) {
  const el = document.getElementById(containerId);
  if (!el) return;
  const fileTitle = extractCommonsFileTitle(props.commons_url || props.url_commons || '');
  if (!fileTitle) return;

  try {
    let meta = commonsExtMetaCache.get(fileTitle);
    if (!meta) {
      const apiUrl = `https://commons.wikimedia.org/w/api.php?action=query&titles=${encodeURIComponent(fileTitle)}&prop=imageinfo&iiprop=extmetadata&format=json&origin=*`;
      const res = await fetch(apiUrl);
      if (!res.ok) return;
      const data = await res.json();
      const pages = (data && data.query && data.query.pages) || {};
      const firstPage = Object.values(pages)[0];
      meta = (firstPage && firstPage.imageinfo && firstPage.imageinfo[0] && firstPage.imageinfo[0].extmetadata) || {};
      commonsExtMetaCache.set(fileTitle, meta);
    }

    const targetEl = document.getElementById(containerId);
    if (!targetEl) return;

    const descText = stripHtmlTags(meta.ImageDescription && meta.ImageDescription.value);
    const licenseText = stripHtmlTags(meta.LicenseShortName && meta.LicenseShortName.value);
    const dateText = stripHtmlTags(meta.DateTimeOriginal && meta.DateTimeOriginal.value);

    const rows = [];
    if (dateText) rows.push(`<tr><th scope="row">${escapeHTML(t('date'))}</th><td>${escapeHTML(dateText.slice(0, 32))}</td></tr>`);
    if (licenseText) rows.push(`<tr><th scope="row">${escapeHTML(t('license'))}</th><td>${escapeHTML(licenseText)}</td></tr>`);
    if (descText) {
      const shortDesc = descText.length > 160 ? descText.slice(0, 157) + '...' : descText;
      rows.push(`<tr><td colspan="2" class="cdx-infobox-desc">${escapeHTML(shortDesc)}</td></tr>`);
    }

    if (rows.length > 0) {
      targetEl.insertAdjacentHTML('beforeend', rows.join(''));
    }
  } catch (_) {
    // Silent if external Commons lookup fails
  }
}

/**
 * Build rich interactive popup HTML
 */
function createPopupContent(props) {
  const safeTitle = escapeHTML(props.monument_name || props.nombre || t('monument'));
  const safeAuthor = escapeHTML(props.author || props.autor || t('anonymous'));
  const safeCountry = escapeHTML(props.country || props.departamento || t('unknown'));
  const safeType = escapeHTML(props.monument_type || props.tipo_monumento || props.desc || t('heritage'));
  const safeRegion = escapeHTML(props.region || safeCountry);
  const regColor = REGION_COLORS[props.region] || '#9e2a2b';
  const thumbUrl = props.thumb_url || props.img_url;
  const badgeLabel = safeRegion === safeCountry ? safeCountry : `${safeRegion} &bull; ${safeCountry}`;
  const hasCoords = props.has_gps && props.lat != null && props.lng != null;
  const coordsLabel = hasCoords ? `${Number(props.lat).toFixed(5)}, ${Number(props.lng).toFixed(5)}` : 'N/A';
  const monumentId = props.monument_id || props.id_monumento || '';
  const infoboxId = `infobox-${props.id}-${Math.random().toString(36).slice(2, 7)}`;

  setTimeout(() => enrichMonumentInfobox(props, infoboxId), 30);

  return `
    <div class="popup-card">
      <div class="popup-img-wrapper" onclick="openLightboxById(${props.id})">
        <img 
          src="${thumbUrl}" 
          alt="${safeTitle}" 
          loading="lazy" 
          decoding="async"
          onerror="this.onerror=null; this.src='${props.img_url}';" 
        />
        <div class="popup-badge-region">
          <span class="dot-indicator" style="background:${regColor};"></span>
          <span>${badgeLabel}</span>
        </div>
      </div>
      <div class="popup-body">
        <div class="popup-title">${safeTitle}</div>
        <table class="cdx-infobox">
          <tbody id="${infoboxId}">
            <tr><th scope="row">${escapeHTML(t('country'))}</th><td>${safeCountry}</td></tr>
            <tr><th scope="row">${escapeHTML(t('type'))}</th><td>${safeType}</td></tr>
            ${monumentId ? `<tr><th scope="row">${escapeHTML(t('monument_id'))}</th><td>${escapeHTML(monumentId)}</td></tr>` : ''}
            <tr><th scope="row">${escapeHTML(t('coordinates'))}</th><td>${coordsLabel}</td></tr>
            <tr><th scope="row">${escapeHTML(t('edition'))}</th><td>${escapeHTML(String(props.edition || props.fecha || '2026'))}</td></tr>
            ${props.monument_photo_count > 1 ? `<tr><th scope="row">${escapeHTML(t('photos_grouped'))}</th><td>${props.monument_photo_count}</td></tr>` : ''}
          </tbody>
        </table>
        <div class="popup-meta">
          <div class="popup-meta-item">
            <i class="fa-solid fa-user"></i>
            <a href="https://commons.wikimedia.org/wiki/User:${encodeURIComponent(props.author || props.autor || '')}" target="_blank" rel="noopener noreferrer" class="author-user-link">
              <strong>${safeAuthor}</strong>
            </a>
          </div>
          <div class="popup-meta-item">
            <i class="fa-solid fa-calendar-day"></i>
            <span>${escapeHTML(String(props.fecha || '2026'))}</span>
          </div>
        </div>
        <div class="popup-actions">
          <button class="btn-popup btn-popup-primary" onclick="openLightboxById(${props.id})">
            <i class="fa-solid fa-eye"></i> ${escapeHTML(t('view_photo'))}
          </button>
          <a class="btn-popup btn-popup-outline" href="${props.commons_url}" target="_blank" rel="noopener noreferrer">
            <i class="fa-solid fa-arrow-up-right-from-square"></i> Commons
          </a>
          <a class="btn-popup btn-popup-outline" href="${props.map_url}" target="_blank" rel="noopener noreferrer">
            <i class="fa-solid fa-location-dot"></i> Maps
          </a>
        </div>
      </div>
    </div>
  `;
}

/**
 * Update and filter markers on the map
 */
function updateMapMarkers() {
  state.clusterGroup.clearLayers();

  const markers = [];
  const bounds = L.latLngBounds();

  // Actualizar markers únicamente con fotos que disponen de coordenadas válidas
  state.filteredPoints.forEach(feature => {
    const coords = feature.geometry.coordinates; // [lng, lat]
    const latLng = [coords[1], coords[0]];
    const props = feature.properties;

    const marker = L.marker(latLng, {
      icon: createMarkerIcon(props.region)
    });

    marker.bindPopup(() => createPopupContent(props), {
      maxWidth: 340,
      className: 'custom-photo-popup'
    });

    markers.push(marker);
    bounds.extend(latLng);
  });

  state.clusterGroup.addLayers(markers);

  // Centrar mapa según selección
  if (markers.length > 0 && bounds.isValid()) {
    if (state.activeRegion !== 'all' || state.activeDepartment !== 'all' || state.activeAuthor !== 'all') {
      state.map.fitBounds(bounds, { padding: [50, 50], maxZoom: 12 });
    } else if (state.searchQuery.trim() !== '') {
      state.map.fitBounds(bounds, { padding: [50, 50], maxZoom: 13 });
    }
  }
}

/**
 * Dynamic Faceted Filtering Engine
 * Filtra en tiempo real fotos CON y SIN ubicación para el sidebar y mapa
 */
function updateFilters(sourceEvent = null) {
  const query = state.searchQuery.toLowerCase().trim();

  // Helper de búsqueda textual en título, descripción, autor, departamento y región
  function matchesText(item) {
    if (!query) return true;
    const tTitle = (item.nombre || '').toLowerCase();
    const tDesc = (item.desc || '').toLowerCase();
    const tAuthor = (item.autor || '').toLowerCase();
    const tDept = (item.departamento || '').toLowerCase();
    const tRegion = (item.region || '').toLowerCase();
    return tTitle.includes(query) || tDesc.includes(query) || tAuthor.includes(query) || tDept.includes(query) || tRegion.includes(query);
  }

  // Resetear paginación de galería
  state.galleryPage = 1;

  // 1. Filtrar la totalidad de fotografías (con y sin GPS)
  state.filteredPhotos = state.allPhotos.filter(photo => {
    if (state.currentEdition !== 'wikidia') {
      // Filtro por región o "Sin Región" (fotos sin GPS)
      if (state.activeRegion !== 'all') {
        if (state.activeRegion === 'Sin Región') {
          if (photo.has_gps && photo.region !== 'Sin Región') return false;
        } else if (photo.region !== state.activeRegion) {
          return false;
        }
      }

      // Filtro por departamento o "Sin GPS"
      if (state.activeDepartment !== 'all') {
        if (state.activeDepartment === 'Sin GPS') {
          if (photo.has_gps && photo.departamento !== 'Sin GPS') return false;
        } else if (photo.departamento !== state.activeDepartment) {
          return false;
        }
      }
    }

    // Filtro por país y tipo de monumento (WLM)
    if (state.activeCountry !== 'all' && (photo.country || photo.country_code || '') !== state.activeCountry) {
      return false;
    }
    if (state.activeMonumentType !== 'all' && (photo.tipo_monumento || photo.monument_type || '') !== state.activeMonumentType) {
      return false;
    }

    // Filtro por autor
    if (state.activeAuthor !== 'all' && photo.autor !== state.activeAuthor) {
      return false;
    }

    return matchesText(photo);
  });

  // 2. Extraer puntos para el mapa de las fotos filtradas que sí tienen coordenadas GPS
  const basePoints = state.filteredPhotos
    .filter(p => p.has_gps && p.lat != null && p.lng != null)
    .map(p => ({
      type: 'Feature',
      geometry: {
        type: 'Point',
        coordinates: [p.lng, p.lat]
      },
      properties: p
    }));
  state.filteredPoints = (typeof window.groupWlmPointsByMonument === 'function')
    ? window.groupWlmPointsByMonument(basePoints)
    : basePoints;

  // 3. Conteos dinámicos facetados para REGIONES (incluye "Sin Región" / Sin GPS)
  const regionFacetCounts = {
    'Andina': 0, 'Caribe': 0, 'Pacífica': 0, 'Orinoquía': 0, 'Amazonía': 0, 'Insular': 0, 'Sin Región': 0
  };
  let totalForRegions = 0;

  state.allPhotos.forEach(p => {
    if (state.activeDepartment !== 'all') {
      if (state.activeDepartment === 'Sin GPS') {
        if (p.has_gps && p.departamento !== 'Sin GPS') return;
      } else if (p.departamento !== state.activeDepartment) {
        return;
      }
    }
    if (state.activeAuthor !== 'all' && p.autor !== state.activeAuthor) return;
    if (!matchesText(p)) return;

    totalForRegions++;
    const regKey = p.region && regionFacetCounts[p.region] !== undefined ? p.region : 'Sin Región';
    regionFacetCounts[regKey] = (regionFacetCounts[regKey] || 0) + 1;
  });

  // Actualizar botones / chips de regiones
  const chips = document.querySelectorAll('.chip-btn');
  chips.forEach(chip => {
    const reg = chip.dataset.region;
    const countSpan = chip.querySelector('.chip-count');
    if (reg === 'all') {
      if (countSpan) countSpan.innerText = `(${totalForRegions.toLocaleString()})`;
      chip.classList.toggle('active', state.activeRegion === 'all');
    } else {
      const count = regionFacetCounts[reg] || 0;
      if (countSpan) countSpan.innerText = `(${count.toLocaleString()})`;
      chip.classList.toggle('active', state.activeRegion === reg);
      chip.classList.toggle('disabled', count === 0 && state.activeRegion !== reg);
    }
  });

  // 4. Conteos dinámicos facetados para DEPARTAMENTOS
  const deptFacetCounts = {};
  let totalForDepts = 0;

  state.allPhotos.forEach(p => {
    if (state.activeRegion !== 'all') {
      if (state.activeRegion === 'Sin Región') {
        if (p.has_gps && p.region !== 'Sin Región') return;
      } else if (p.region !== state.activeRegion) {
        return;
      }
    }
    if (state.activeAuthor !== 'all' && p.autor !== state.activeAuthor) return;
    if (!matchesText(p)) return;

    totalForDepts++;
    const dpt = p.departamento || 'Sin GPS';
    deptFacetCounts[dpt] = (deptFacetCounts[dpt] || 0) + 1;
  });

  // Actualizar dropdown de departamentos
  if (sourceEvent !== 'department') {
    const deptSelect = document.getElementById('filter-department');
    const currentVal = state.activeDepartment;
    deptSelect.options.length = 0;

    const defaultDeptOpt = document.createElement('option');
    defaultDeptOpt.value = 'all';
    defaultDeptOpt.textContent = `Todos los Departamentos (${totalForDepts.toLocaleString()})`;
    if (currentVal === 'all') defaultDeptOpt.selected = true;
    deptSelect.appendChild(defaultDeptOpt);

    // Opción explícita de fotos sin GPS si existen fotos coincidentes
    const sinGpsCount = deptFacetCounts['Sin GPS'] || 0;
    if (sinGpsCount > 0) {
      const sinGpsOpt = document.createElement('option');
      sinGpsOpt.value = 'Sin GPS';
      sinGpsOpt.textContent = `Sin Coordenadas GPS (${sinGpsCount.toLocaleString()})`;
      if (currentVal === 'Sin GPS') sinGpsOpt.selected = true;
      deptSelect.appendChild(sinGpsOpt);
    }

    const sortedDepts = Object.entries(deptFacetCounts)
      .filter(([dept]) => dept !== 'Sin GPS' && dept !== 'Desconocido')
      .sort((a, b) => b[1] - a[1]);

    let stillValid = currentVal === 'all' || (currentVal === 'Sin GPS' && sinGpsCount > 0);

    sortedDepts.forEach(([dept, count]) => {
      const opt = document.createElement('option');
      opt.value = dept;
      opt.textContent = `${dept} (${count.toLocaleString()})`;
      if (dept === currentVal) {
        opt.selected = true;
        stillValid = true;
      }
      deptSelect.appendChild(opt);
    });

    if (!stillValid && currentVal !== 'all') {
      state.activeDepartment = 'all';
      defaultDeptOpt.selected = true;
    }
  }

  // 5. Conteos dinámicos facetados para AUTORES
  const authorFacetCounts = {};
  let totalMatchingPhotos = 0;

  state.allPhotos.forEach(p => {
    if (state.activeCountry !== 'all' && (p.country || p.country_code || '') !== state.activeCountry) return;
    if (state.activeMonumentType !== 'all' && (p.tipo_monumento || p.monument_type || '') !== state.activeMonumentType) return;
    if (state.activeRegion !== 'all') {
      if (state.activeRegion === 'Sin Región') {
        if (p.has_gps && p.region !== 'Sin Región') return;
      } else if (p.region !== state.activeRegion) {
        return;
      }
    }
    if (state.activeDepartment !== 'all') {
      if (state.activeDepartment === 'Sin GPS') {
        if (p.has_gps && p.departamento !== 'Sin GPS') return;
      } else if (p.departamento !== state.activeDepartment) {
        return;
      }
    }
    if (!matchesText(p)) return;

    totalMatchingPhotos++;
    const autor = p.autor;
    if (autor) {
      authorFacetCounts[autor] = (authorFacetCounts[autor] || 0) + 1;
    }
  });

  // Actualizar dropdown de autores
  if (sourceEvent !== 'author') {
    const authorSelect = document.getElementById('filter-author');
    const currentVal = state.activeAuthor;
    authorSelect.options.length = 0;

    const defaultAuthorOpt = document.createElement('option');
    defaultAuthorOpt.value = 'all';
    defaultAuthorOpt.textContent = `${t('all_authors')} (${totalMatchingPhotos.toLocaleString()})`;
    if (currentVal === 'all') defaultAuthorOpt.selected = true;
    authorSelect.appendChild(defaultAuthorOpt);

    const sortedAuthors = Object.entries(authorFacetCounts).sort((a, b) => b[1] - a[1]);
    let stillValid = currentVal === 'all';

    sortedAuthors.forEach(([author, count]) => {
      const opt = document.createElement('option');
      opt.value = author;
      opt.textContent = `${author} (${count.toLocaleString()})`;
      if (author === currentVal) {
        opt.selected = true;
        stillValid = true;
      }
      authorSelect.appendChild(opt);
    });

    if (!stillValid && currentVal !== 'all') {
      state.activeAuthor = 'all';
      defaultAuthorOpt.selected = true;
    }
  }

  // Actualizar mapa, avisos, galería y etiquetas
  updateMapMarkers();
  updateNotices();
  renderGalleryPreview();
  updateFilteredCountBadge();
  updateExportBadge();
}

/**
 * Actualizar avisos destacados de fotos sin GPS tanto en el Sidebar como en el Mapa
 */
function updateNotices() {
  if (state.currentEdition === 'wikidia') {
    const sidebarNotice = document.getElementById('sidebar-no-gps-notice');
    if (sidebarNotice) sidebarNotice.classList.add('hidden');
    const mapNotice = document.getElementById('map-no-gps-notice');
    if (mapNotice) mapNotice.classList.add('hidden');
    return;
  }

  const isNoGpsFiltered = 
    state.activeRegion === 'Sin Región' || 
    state.activeDepartment === 'Sin GPS' || 
    (state.filteredPoints.length === 0 && state.filteredPhotos.length > 0);

  const countStr = state.filteredPhotos.length.toLocaleString();

  // 1. Notice en el Sidebar (para móvil)
  const sidebarNotice = document.getElementById('sidebar-no-gps-notice');
  const sidebarTitle = document.getElementById('sidebar-notice-title');
  if (sidebarNotice) {
    if (isNoGpsFiltered) {
      if (sidebarTitle) sidebarTitle.innerText = `Mostrando fotos sin GPS (${countStr})`;
      sidebarNotice.classList.remove('hidden');
    } else {
      sidebarNotice.classList.add('hidden');
    }
  }

  // 2. Notice flotante sobre el Mapa (centrado en la parte superior en escritorio)
  const mapNotice = document.getElementById('map-no-gps-notice');
  const mapText = document.getElementById('map-no-gps-text');
  if (mapNotice) {
    if (isNoGpsFiltered) {
      if (mapText) mapText.innerText = `Mostrando ${countStr} fotos sin coordenadas GPS en la galería lateral`;
      mapNotice.classList.remove('hidden');
    } else {
      mapNotice.classList.add('hidden');
    }
  }
}

function updateExportBadge() {
  const exportBadge = document.getElementById('export-count-badge');
  if (exportBadge) {
    exportBadge.innerText = state.filteredPhotos.length.toLocaleString();
  }
}

/**
 * Render Quick Stats Bar in Sidebar
 */
function renderStatsSummary() {
  if (!state.stats) return;
  const total = Number(state.stats.total_photos ?? state.stats.total_fotos ?? 0);
  const gps = Number(state.stats.gps_photos ?? state.stats.fotos_con_gps ?? state.stats.fotos_gps ?? 0);
  const authors = Number(state.stats.total_authors ?? state.stats.total_autores ?? 0);
  const elTotal = document.getElementById('stat-total-photos');
  const elGps = document.getElementById('stat-gps-photos');
  const elAuthors = document.getElementById('stat-authors');
  if (elTotal) elTotal.innerText = total.toLocaleString();
  if (elGps) elGps.innerText = gps.toLocaleString();
  if (elAuthors) elAuthors.innerText = authors.toLocaleString();
}

/**
 * Initial population of filter dropdowns
 */
function populateFilterDropdowns() {
  updateFilters(null);
}

/**
 * Render sidebar gallery thumbnails with pagination
 * Muestra tanto fotos con GPS como fotos sin GPS
 */
function renderGalleryPreview() {
  const grid = document.getElementById('gallery-grid');
  grid.innerHTML = '';

  const photos = state.filteredPhotos;
  const countToShow = state.galleryPage * state.galleryPageSize;
  const photosToShow = photos.slice(0, countToShow);

  if (photosToShow.length === 0) {
    grid.innerHTML = `<div style="grid-column: 1/-1; text-align:center; color:#9ca3af; padding:20px; font-size:12px;">${escapeHTML(t('no_matching_photos'))}</div>`;
    return;
  }

  photosToShow.forEach(photo => {
    const card = document.createElement('div');
    card.className = 'gallery-card';
    card.title = `${photo.nombre} - ${photo.autor}` + (photo.has_gps ? '' : ' (Sin ubicación GPS)');

    card.onclick = () => {
      if (photo.has_gps && photo.lat != null && photo.lng != null) {
        state.map.flyTo([photo.lat, photo.lng], 14, { duration: 1 });
        setTimeout(() => {
          openLightboxById(photo.id);
        }, 450);
      } else {
        openLightboxById(photo.id);
      }
    };

    const thumb = photo.thumb_url || photo.img_url;
    const noGpsBadge = !photo.has_gps 
      ? '<span class="card-badge-no-gps" title="Foto sin coordenadas GPS"><i class="fa-solid fa-location-crosshairs-slash"></i> Sin GPS</span>' 
      : '';

    card.innerHTML = `
      ${noGpsBadge}
      <img src="${thumb}" alt="${escapeHTML(photo.nombre)}" loading="lazy" decoding="async" onerror="this.onerror=null; this.src='${photo.img_url}';" />
      <div class="card-caption">${escapeHTML(photo.nombre)}</div>
    `;
    grid.appendChild(card);
  });

  // Botón para cargar más fotos de manera progresiva
  if (photos.length > countToShow) {
    const loadMoreBtn = document.createElement('button');
    loadMoreBtn.className = 'gallery-load-more';
    loadMoreBtn.innerHTML = `<i class="fa-solid fa-plus"></i> Cargar más fotos (${(photos.length - countToShow).toLocaleString()} restantes)`;
    loadMoreBtn.onclick = () => {
      state.galleryPage++;
      renderGalleryPreview();
    };
    grid.appendChild(loadMoreBtn);
  }
}

function updateFilteredCountBadge() {
  const badge = document.getElementById('filtered-count-badge');
  if (badge) {
    const unit = t('photos_count');
    if (state.filteredPhotos.length === state.filteredPoints.length) {
      badge.innerText = `${state.filteredPhotos.length.toLocaleString()} ${unit}`;
    } else {
      badge.innerText = `${state.filteredPhotos.length.toLocaleString()} ${unit} (${state.filteredPoints.length.toLocaleString()})`;
    }
  }
}

/**
 * Setup UI Event Listeners
 */
function setupEventListeners() {
  // Region chips
  const chips = document.querySelectorAll('.chip-btn');
  chips.forEach(chip => {
    chip.addEventListener('click', (e) => {
      if (chip.classList.contains('disabled')) return;

      chips.forEach(c => c.classList.remove('active'));
      chip.classList.add('active');

      state.activeRegion = chip.dataset.region;

      // Resaltar polígono si es una región geográfica válida
      if (state.activeRegion !== 'all' && state.activeRegion !== 'Sin Región' && state.regionsGeoJSON) {
        const regionFeature = state.regionsGeoJSON.features.find(
          f => f.properties.nombre_region === state.activeRegion
        );
        if (regionFeature) {
          const bboxLayer = L.geoJSON(regionFeature);
          state.map.fitBounds(bboxLayer.getBounds(), { padding: [40, 40] });
        }
      } else if (state.activeRegion === 'all') {
        state.map.setView([4.570868, -74.297333], 6);
      }

      updateFilters('region');
    });
  });

  // Department Select
  const deptSelect = document.getElementById('filter-department');
  deptSelect.addEventListener('change', (e) => {
    state.activeDepartment = e.target.value;
    updateFilters('department');
  });

  // Author Select
  const authorSelect = document.getElementById('filter-author');
  authorSelect.addEventListener('change', (e) => {
    state.activeAuthor = e.target.value;
    updateFilters('author');
  });

  // Search input con debounce
  const searchInput = document.getElementById('search-input');
  const clearBtn = document.getElementById('clear-search-btn');

  let debounceTimer;
  searchInput.addEventListener('input', (e) => {
    state.searchQuery = e.target.value;
    clearBtn.style.display = state.searchQuery ? 'block' : 'none';

    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
      updateFilters('search');
    }, 200);
  });

  clearBtn.addEventListener('click', () => {
    searchInput.value = '';
    state.searchQuery = '';
    clearBtn.style.display = 'none';
    updateFilters('search');
  });

  // Toggle de capas con carga diferida (lazy load de departamentos)
  const toggleRegionsBtn = document.getElementById('toggle-regions-layer');
  const toggleDeptsBtn = document.getElementById('toggle-depts-layer');

  toggleRegionsBtn.addEventListener('click', () => {
    state.showRegionsLayer = !state.showRegionsLayer;
    if (state.showRegionsLayer) {
      state.showDepartmentsLayer = false;
      toggleDeptsBtn.classList.remove('active');
      if (state.departmentsLayer && state.map.hasLayer(state.departmentsLayer)) {
        state.map.removeLayer(state.departmentsLayer);
      }
      if (state.regionsLayer) {
        state.regionsLayer.addTo(state.map);
      }
    } else {
      if (state.regionsLayer && state.map.hasLayer(state.regionsLayer)) {
        state.map.removeLayer(state.regionsLayer);
      }
    }
    toggleRegionsBtn.classList.toggle('active', state.showRegionsLayer);
  });

  toggleDeptsBtn.addEventListener('click', async () => {
    state.showDepartmentsLayer = !state.showDepartmentsLayer;
    if (state.showDepartmentsLayer) {
      state.showRegionsLayer = false;
      toggleRegionsBtn.classList.remove('active');
      if (state.regionsLayer && state.map.hasLayer(state.regionsLayer)) {
        state.map.removeLayer(state.regionsLayer);
      }
      if (!state.departmentsGeoJSON) {
        showLoading(true);
        try {
          state.departmentsGeoJSON = await fetch('data/colombia_departamentos.geojson').then(r => r.json());
          renderDepartmentsLayer();
        } catch (err) {
          console.error('Error al cargar departamentos:', err);
        } finally {
          showLoading(false);
        }
      } else if (state.departmentsLayer) {
        state.departmentsLayer.addTo(state.map);
      }
    } else {
      if (state.departmentsLayer && state.map.hasLayer(state.departmentsLayer)) {
        state.map.removeLayer(state.departmentsLayer);
      }
    }
    toggleDeptsBtn.classList.toggle('active', state.showDepartmentsLayer);
  });

  // Reset Filters Button
  document.getElementById('reset-filters-btn').addEventListener('click', resetAllFilters);

  // Export to Excel Button
  const exportBtn = document.getElementById('export-excel-btn');
  if (exportBtn) {
    exportBtn.addEventListener('click', exportToExcel);
  }

  // Recenter Map Button
  const recenterBtn = document.getElementById('recenter-btn');
  if (recenterBtn) {
    recenterBtn.addEventListener('click', () => {
      state.map.setView([4.570868, -74.297333], 6);
    });
  }

  // Mobile sidebar handlers
  const mobileToggle = document.getElementById('mobile-sidebar-toggle');
  const sidebar = document.getElementById('sidebar');
  const sidebarClose = document.getElementById('sidebar-close-btn');
  const backdrop = document.getElementById('sidebar-backdrop');

  function openMobileSidebar() {
    sidebar.classList.add('open');
    if (backdrop) backdrop.classList.add('active');
    document.body.classList.add('sidebar-open');
  }

  function closeMobileSidebar() {
    sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('active');
    document.body.classList.remove('sidebar-open');
  }

  if (mobileToggle) mobileToggle.addEventListener('click', openMobileSidebar);
  if (sidebarClose) sidebarClose.addEventListener('click', closeMobileSidebar);
  if (backdrop) backdrop.addEventListener('click', closeMobileSidebar);

  // Lightbox keyboard navigation
  document.addEventListener('keydown', (e) => {
    const dialog = document.getElementById('lightbox-dialog');
    if (!dialog.open) return;

    if (e.key === 'ArrowRight') navigateLightbox(1);
    else if (e.key === 'ArrowLeft') navigateLightbox(-1);
    else if (e.key === 'Escape') dialog.close();
  });

  // Selector de Edición WLE 2026 vs WikiDía 2026
  const tabWle = document.getElementById('tab-wle');
  const tabWikidia = document.getElementById('tab-wikidia');
  const btnSync = document.getElementById('btn-sync-wikidia');

  if (tabWle) tabWle.addEventListener('click', () => switchEdition('wle'));
  if (tabWikidia) tabWikidia.addEventListener('click', () => switchEdition('wikidia'));

  if (btnSync) {
    btnSync.addEventListener('click', syncWikidiaFromCommons);
  }
}

/**
 * Switch between WLE Colombia and WikiDía 2026 editions
 */
async function switchEdition(edition, updateUrl = true) {
  state.currentEdition = edition;

  // Actualizar la URL dinámicamente con History API sin recargar la página
  if (updateUrl && window.history && window.history.pushState) {
    const targetUrl = edition === 'wikidia' ? '/wikidia/' : '/';
    if (window.location.pathname !== targetUrl) {
      window.history.pushState({ edition }, '', targetUrl);
    }
  }

  const tabWle = document.getElementById('tab-wle');
  const tabWikidia = document.getElementById('tab-wikidia');
  const banner = document.getElementById('wikidia-banner');
  const brandTitle = document.getElementById('brand-title');
  const brandSubtitle = document.getElementById('brand-subtitle');
  const groupRegion = document.getElementById('group-filter-region');
  const groupDept = document.getElementById('group-filter-department');
  const groupCarto = document.getElementById('group-carto-layers');
  const mapLegend = document.getElementById('map-legend');

  // Reset text search
  state.searchQuery = '';
  const searchInput = document.getElementById('search-input');
  if (searchInput) searchInput.value = '';
  const clearSearchBtn = document.getElementById('clear-search-btn');
  if (clearSearchBtn) clearSearchBtn.style.display = 'none';

  if (edition === 'wikidia') {
    if (tabWle) { tabWle.classList.remove('active'); tabWle.style.background = 'transparent'; tabWle.style.color = '#94a3b8'; }
    if (tabWikidia) { tabWikidia.classList.add('active'); tabWikidia.style.background = '#4f46e5'; tabWikidia.style.color = '#ffffff'; }
    if (banner) banner.classList.remove('hidden');

    if (brandTitle) brandTitle.innerHTML = 'WikiDía <span class="year-tag" style="background:#4f46e5;">2026</span>';
    if (brandSubtitle) brandSubtitle.innerText = 'Caminata Casa Museo Quinta de Bolívar';

    // Cambiar logo y favicons dinámicamente
    const brandLogo = document.getElementById('brand-logo');
    if (brandLogo) {
      brandLogo.src = 'logo_wikidia.png';
      brandLogo.alt = 'Logo WikiDía 2026';
    }
    updateDocumentMetadata('wikidia');

    // Ocultar filtros regionales y capas cartográficas innecesarias para la caminata
    if (groupRegion) groupRegion.classList.add('hidden');
    if (groupDept) groupDept.classList.add('hidden');
    if (groupCarto) groupCarto.classList.add('hidden');
    if (mapLegend) mapLegend.classList.add('hidden');

    // Remover polígonos del mapa
    if (state.regionsLayer && state.map.hasLayer(state.regionsLayer)) {
      state.map.removeLayer(state.regionsLayer);
    }
    if (state.departmentsLayer && state.map.hasLayer(state.departmentsLayer)) {
      state.map.removeLayer(state.departmentsLayer);
    }

    if (!state.wlePoints) {
      state.wlePoints = [...state.allPoints];
      state.wlePhotos = [...state.allPhotos];
      state.wleStats = { ...state.stats };
    }

    state.activeRegion = 'all';
    state.activeDepartment = 'all';
    state.activeAuthor = 'all';

    showLoading(true);
    try {
      const [ptsRes, fotosRes, statsRes] = await Promise.all([
        fetch('index.php?api=wikidia').then(r => r.json()).catch(() => ({ features: [] })),
        fetch('data/wikidia_fotos.json').then(r => r.json()).catch(() => []),
        fetch('index.php?api=wikidia_stats').then(r => r.json()).catch(() => ({ total_fotos: 0, fotos_con_gps: 0, total_autores: 0 }))
      ]);

      state.allPoints = ptsRes.features || [];
      state.allPhotos = fotosRes || [];
      state.filteredPhotos = [...state.allPhotos];
      state.stats = statsRes;

      renderStatsSummary();
      populateFilterDropdowns();
      updateFilters();

      // Enfocar Casa Museo Quinta de Bolívar con zoom cercano detallado y centrado
      state.map.setView(QUINTA_BOLIVAR_CENTER, 18);

      const bannerText = document.getElementById('wikidia-banner-text');
      if (bannerText) {
        if (state.allPhotos.length === 0) {
          bannerText.innerHTML = 'Aún no se han registrado fotos en Commons para esta caminata. Cuando los asistentes suban imágenes, presiona <strong>Sincronizar</strong> para verlas aquí.';
        } else {
          bannerText.innerHTML = `<strong>${state.allPhotos.length} fotos</strong> sincronizadas de la Quinta de Bolívar.`;
        }
      }
    } catch (e) {
      console.error(e);
    } finally {
      showLoading(false);
    }
  } else {
    // Restaurar WLE Colombia
    if (tabWikidia) { tabWikidia.classList.remove('active'); tabWikidia.style.background = 'transparent'; tabWikidia.style.color = '#94a3b8'; }
    if (tabWle) { tabWle.classList.add('active'); tabWle.style.background = '#10b981'; tabWle.style.color = '#ffffff'; }
    if (banner) banner.classList.add('hidden');

    if (brandTitle) brandTitle.innerHTML = 'Wiki Loves Earth <span class="year-tag">2026</span>';
    if (brandSubtitle) brandSubtitle.innerText = 'Fotografías de la biodiversidad de Colombia';

    // Restaurar logo de WLE Colombia
    const brandLogo = document.getElementById('brand-logo');
    if (brandLogo) {
      brandLogo.src = 'https://upload.wikimedia.org/wikipedia/commons/c/ca/Biodiversidad_esfera.png';
      brandLogo.alt = 'Biodiversidad Esfera';
    }
    updateDocumentMetadata('wle');

    // Restaurar filtros y capas cartográficas
    if (groupRegion) groupRegion.classList.remove('hidden');
    if (groupDept) groupDept.classList.remove('hidden');
    if (groupCarto) groupCarto.classList.remove('hidden');
    if (mapLegend) mapLegend.classList.remove('hidden');

    if (state.showRegionsLayer && state.regionsLayer && !state.map.hasLayer(state.regionsLayer)) {
      state.map.addLayer(state.regionsLayer);
    }

    state.activeRegion = 'all';
    state.activeDepartment = 'all';
    state.activeAuthor = 'all';

    if (state.wlePoints) {
      state.allPoints = [...state.wlePoints];
      state.allPhotos = [...state.wlePhotos];
      state.filteredPhotos = [...state.allPhotos];
      state.stats = { ...state.wleStats };

      renderStatsSummary();
      populateFilterDropdowns();
      updateFilters();
      state.map.setView([4.570868, -74.297333], 6);
    }
  }
}

/**
 * Actualizar dinámicamente metadatos SEO, Open Graph y Twitter Cards en el navegador
 */
function updateDocumentMetadata(edition) {
  const host = 'https://wle-colombia.toolforge.org';
  const isWikidia = edition === 'wikidia';

  const title = isWikidia 
    ? 'WikiDía 2026 - Caminata Fotográfica Casa Museo Quinta de Bolívar | Wikimedia Colombia' 
    : 'Wiki Loves Earth Colombia 2026 - Mapa Interactivo y Biodiversidad';
  const desc = isWikidia 
    ? 'Mapa interactivo y visor fotográfico georreferenciado de la caminata en la Casa Museo Quinta de Bolívar durante el WikiDía 2026.' 
    : 'Visualizador cartográfico y explorador de fotografías georreferenciadas de la biodiversidad de Colombia por regiones naturales y departamentos.';
  const url = isWikidia ? `${host}/wikidia/` : `${host}/`;
  const img = isWikidia ? `${host}/logo_wikidia.png` : `${host}/biodiversidad_esfera.png`;
  const imgAlt = isWikidia ? 'Logo WikiDía 2026 - Caminata Casa Museo Quinta de Bolívar' : 'Biodiversidad Esfera - Wiki Loves Earth Colombia 2026';
  const favicon = isWikidia ? 'logo_wikidia.png' : 'biodiversidad_esfera.png';

  document.title = title;
  
  const setMeta = (id, attr, val) => {
    const el = document.getElementById(id);
    if (el) el.setAttribute(attr, val);
  };

  setMeta('meta-desc', 'content', desc);
  setMeta('meta-canonical', 'href', url);
  setMeta('og-url', 'content', url);
  setMeta('og-title', 'content', title);
  setMeta('og-desc', 'content', desc);
  setMeta('og-image', 'content', img);
  setMeta('og-image-secure', 'content', img);
  setMeta('og-image-alt', 'content', imgAlt);
  setMeta('tw-url', 'content', url);
  setMeta('tw-title', 'content', title);
  setMeta('tw-desc', 'content', desc);
  setMeta('tw-image', 'content', img);
  setMeta('tw-image-alt', 'content', imgAlt);
  setMeta('app-favicon', 'href', favicon);
  setMeta('app-apple-icon', 'href', favicon);
}

window.switchEdition = switchEdition;
window.syncWikidiaFromCommons = syncWikidiaFromCommons;

/**
 * Trigger Commons Sync via API
 */
async function syncWikidiaFromCommons() {
  const btn = document.getElementById('btn-sync-wikidia');
  const statusSpan = document.getElementById('wikidia-sync-status');
  if (btn) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sincronizando...';

  try {
    const res = await fetch('index.php?api=sync_wikidia');
    const data = await res.json();
    const timeStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    if (statusSpan) statusSpan.innerText = 'Sincronizado: ' + timeStr;

    await switchEdition('wikidia', false);

    const totalFotos = (data.stats && typeof data.stats.total_fotos !== 'undefined') 
      ? data.stats.total_fotos 
      : state.allPhotos.length;

    if (totalFotos === 0) {
      alert('Sincronización completada.\n\nAún no hay fotos registradas en Wikimedia Commons para esta caminata.');
    } else {
      alert(`¡Sincronización exitosa!\n\nSe cargaron ${totalFotos.toLocaleString()} fotos de la Quinta de Bolívar.`);
    }
  } catch (err) {
    alert('Error al sincronizar con Wikimedia Commons: ' + err.message);
  } finally {
    if (btn) btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Sincronizar';
  }
}

/**
 * Reset all filters to default
 */
function resetAllFilters() {
  state.activeRegion = 'all';
  state.activeDepartment = 'all';
  state.activeAuthor = 'all';
  state.searchQuery = '';

  document.querySelectorAll('.chip-btn').forEach(c => c.classList.remove('active'));
  document.querySelector('.chip-btn[data-region="all"]').classList.add('active');
  document.getElementById('filter-department').value = 'all';
  document.getElementById('filter-author').value = 'all';
  document.getElementById('search-input').value = '';
  document.getElementById('clear-search-btn').style.display = 'none';

  state.map.setView([4.570868, -74.297333], 6);
  updateFilters();
}

/**
 * Export filtered search results to Excel (.xlsx)
 * Incluye todas las fotos filtradas con indicación de coordenadas
 */
function exportToExcel() {
  if (typeof XLSX === 'undefined') {
    alert('Cargando la librería de exportación a Excel. Intenta de nuevo en unos segundos.');
    return;
  }

  const items = state.filteredPhotos;

  if (!items || items.length === 0) {
    alert('No hay registros coincidentes con los filtros actuales para exportar.');
    return;
  }

  const rows = items.map(item => {
    let gpsVal = item.gps_raw || '';
    if (!gpsVal && item.has_gps && item.lat && item.lng) {
      gpsVal = `${item.lat.toFixed(6)}, ${item.lng.toFixed(6)}`;
    } else if (!gpsVal || !item.has_gps) {
      gpsVal = 'Sin coordenadas GPS';
    }

    let mapLink = item.map_url || '';
    if (!mapLink && item.has_gps && item.lat && item.lng) {
      mapLink = `https://maps.google.com/?q=${item.lat},${item.lng}`;
    }

    return {
      'Usuario / Autor': item.autor || '',
      'Nombre de Archivo': item.nombre || '',
      'Fecha Subida (Hora Colombia COT)': item.fecha || '',
      'Descripción (Español)': item.desc || '',
      'Ubicación GPS': gpsVal,
      'Ver en Mapa': mapLink,
      'Enlace Directo Imagen': item.img_url || '',
      'Página Wikimedia Commons': item.commons_url || '',
      'Vista Previa': item.thumb_url || item.img_url || '',
      'Departamento': item.departamento || '',
      'Región Natural': item.region || ''
    };
  });

  const ws = XLSX.utils.json_to_sheet(rows);

  ws['!cols'] = [
    { wch: 20 },
    { wch: 36 },
    { wch: 24 },
    { wch: 50 },
    { wch: 25 },
    { wch: 35 },
    { wch: 45 },
    { wch: 45 },
    { wch: 45 },
    { wch: 22 },
    { wch: 18 }
  ];

  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Imágenes WLE Colombia 2026');

  const dateStr = new Date().toISOString().slice(0, 10);
  let filterPart = 'todas';
  if (state.activeRegion !== 'all') {
    filterPart = `region_${state.activeRegion.toLowerCase()}`;
  } else if (state.activeDepartment !== 'all') {
    filterPart = `dpto_${state.activeDepartment.toLowerCase().replace(/\s+/g, '_')}`;
  } else if (state.activeAuthor !== 'all') {
    filterPart = `autor_${state.activeAuthor.toLowerCase().replace(/\s+/g, '_')}`;
  }
  if (state.searchQuery) {
    filterPart += `_busqueda`;
  }

  const filename = `wle_2026_colombia_${filterPart}_${dateStr}.xlsx`;
  XLSX.writeFile(wb, filename);
}

/**
 * Open Native Lightbox Modal by Photo ID
 * Funciona para cualquier foto (con o sin coordenadas GPS)
 */
window.openLightboxById = function(id) {
  const index = state.filteredPhotos.findIndex(p => p.id === id);
  if (index !== -1) {
    state.currentLightboxIndex = index;
    renderLightboxContent();
    const dialog = document.getElementById('lightbox-dialog');
    dialog.showModal();
  }
};

/**
 * Render Lightbox Details
 */
function renderLightboxContent() {
  if (state.currentLightboxIndex < 0 || state.currentLightboxIndex >= state.filteredPhotos.length) return;

  const photo = state.filteredPhotos[state.currentLightboxIndex];

  document.getElementById('lightbox-title').innerText = photo.nombre;
  document.getElementById('lightbox-img').src = photo.img_url;

  const authorElem = document.getElementById('lightbox-author');
  if (authorElem) {
    const userCommonsUrl = `https://commons.wikimedia.org/wiki/User:${encodeURIComponent(photo.autor || '')}`;
    authorElem.innerHTML = `<a href="${userCommonsUrl}" target="_blank" rel="noopener noreferrer" class="author-user-link" title="Ver perfil de ${escapeHTML(photo.autor || '')} en Wikimedia Commons"><strong>${escapeHTML(photo.autor || 'Anónimo')}</strong> <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:0.75rem; margin-left:4px;"></i></a>`;
  }

  document.getElementById('lightbox-date').innerText = photo.fecha || 'Sin fecha';
  document.getElementById('lightbox-desc').innerText = photo.desc || 'Sin descripción disponible';

  // Manejo de ubicación para fotos con y sin GPS
  const mapsLink = document.getElementById('lightbox-maps-link');
  if (photo.has_gps && photo.lat != null && photo.lng != null) {
    document.getElementById('lightbox-location').innerText = `${photo.departamento}, Región ${photo.region}`;
    document.getElementById('lightbox-coords').innerText = `${photo.lat.toFixed(6)}, ${photo.lng.toFixed(6)}`;
    mapsLink.href = photo.map_url || `https://maps.google.com/?q=${photo.lat},${photo.lng}`;
    mapsLink.style.display = 'inline-flex';
  } else {
    document.getElementById('lightbox-location').innerText = 'Sin ubicación GPS registrada en metadatos';
    document.getElementById('lightbox-coords').innerText = 'No disponibles';
    mapsLink.style.display = 'none';
  }

  document.getElementById('lightbox-commons-link').href = photo.commons_url;
  document.getElementById('lightbox-download-link').href = photo.img_url;
  document.getElementById('lightbox-counter').innerText = `${state.currentLightboxIndex + 1} de ${state.filteredPhotos.length.toLocaleString()}`;
}

/**
 * Navigate through photos in Lightbox
 */
window.navigateLightbox = function(step) {
  const newIndex = state.currentLightboxIndex + step;
  if (newIndex >= 0 && newIndex < state.filteredPhotos.length) {
    state.currentLightboxIndex = newIndex;
    renderLightboxContent();
  }
};

window.closeLightbox = function() {
  document.getElementById('lightbox-dialog').close();
};

function showLoading(show) {
  const loader = document.getElementById('map-loader');
  if (loader) {
    loader.style.display = show ? 'flex' : 'none';
  }
}

function escapeHTML(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

// Selector de edición WLM (2026 como principal + ediciones anteriores)
document.addEventListener('DOMContentLoaded', () => {
  const editionSelect = document.getElementById('edition-year-select');
  const countrySelect = document.getElementById('filter-country');
  const monumentTypeSelect = document.getElementById('filter-monument-type');
  const groupMonumentsToggle = document.getElementById('toggle-group-monuments');

  function populateWlmFilters(features) {
    if (!Array.isArray(features)) return;
    if (countrySelect) {
      const countries = new Map();
      features.forEach(f => {
        const c = (f.properties && (f.properties.country || f.properties.country_code)) || '';
        if (c) countries.set(c, (countries.get(c) || 0) + 1);
      });
      const current = countrySelect.value;
      countrySelect.innerHTML = `<option value="all">${escapeHTML(t('all_countries'))}</option>`;
      Array.from(countries.entries()).sort((a, b) => b[1] - a[1]).forEach(([c, count]) => {
        const opt = document.createElement('option');
        opt.value = c;
        opt.textContent = `${c} (${count})`;
        countrySelect.appendChild(opt);
      });
      if (current && countries.has(current)) countrySelect.value = current;
    }
    if (monumentTypeSelect) {
      const types = new Map();
      features.forEach(f => {
        const typeVal = (f.properties && (f.properties.monument_type || f.properties.tipo_monumento)) || '';
        if (typeVal) types.set(typeVal, (types.get(typeVal) || 0) + 1);
      });
      const current = monumentTypeSelect.value;
      monumentTypeSelect.innerHTML = `<option value="all">${escapeHTML(t('all_types'))}</option>`;
      Array.from(types.entries()).sort((a, b) => b[1] - a[1]).forEach(([t, count]) => {
        const opt = document.createElement('option');
        opt.value = t;
        opt.textContent = `${t} (${count})`;
        monumentTypeSelect.appendChild(opt);
      });
      if (current && types.has(current)) monumentTypeSelect.value = current;
    }
  }

  function groupPointsByMonument(features) {
    if (!groupMonumentsToggle || !groupMonumentsToggle.checked) return features;
    const grouped = new Map();
    features.forEach(f => {
      const props = f.properties || {};
      const coords = f.geometry && f.geometry.coordinates ? f.geometry.coordinates : [0, 0];
      const key = props.id_monumento || props.monument_id || `${Number(coords[1]).toFixed(5)},${Number(coords[0]).toFixed(5)}`;
      if (!grouped.has(key)) {
        grouped.set(key, {
          ...f,
          properties: {
            ...props,
            monument_photo_count: 1,
            monument_photos: [f]
          }
        });
      } else {
        const entry = grouped.get(key);
        entry.properties.monument_photo_count += 1;
        entry.properties.monument_photos.push(f);
      }
    });
    return Array.from(grouped.values());
  }

  window.groupWlmPointsByMonument = groupPointsByMonument;

  async function highlightSelectedCountry(country) {
    if (!state.map) return;
    const seq = ++state.countryHighlightSeq;
    if (state.countryLayer) {
      state.map.removeLayer(state.countryLayer);
      state.countryLayer = null;
    }
    if (!country || country === 'all') {
      state.map.setView(WORLD_CENTER, WORLD_ZOOM);
      return;
    }
    try {
      if (!state.worldCountriesGeoJSON) {
        const res = await fetch('data/world_countries.geojson', { cache: 'force-cache' });
        if (!res.ok) return;
        state.worldCountriesGeoJSON = await res.json();
      }
      if (seq !== state.countryHighlightSeq) return;
      if (state.countryLayer) {
        state.map.removeLayer(state.countryLayer);
        state.countryLayer = null;
      }
      const target = country.toLowerCase();
      const match = (state.worldCountriesGeoJSON.features || []).find(f => {
        const p = f.properties || {};
        return (p.ISO_A2 && p.ISO_A2.toLowerCase() === target) ||
               (p.ISO_A3 && p.ISO_A3.toLowerCase() === target) ||
               (p.NAME && p.NAME.toLowerCase() === target) ||
               (p.ADMIN && p.ADMIN.toLowerCase() === target);
      });
      if (match) {
        state.countryLayer = L.geoJSON(match, {
          style: {
            color: '#9e2a2b',
            weight: 2,
            fillColor: '#9e2a2b',
            fillOpacity: 0.22
          }
        }).addTo(state.map);
        state.map.fitBounds(state.countryLayer.getBounds(), { padding: [30, 30] });
      }
    } catch (err) {
      console.warn('No se pudo cargar world_countries.geojson:', err);
    }
  }

  window.refreshWlmFilters = populateWlmFilters;
  if (Array.isArray(state.allPoints) && state.allPoints.length > 0) {
    populateWlmFilters(state.allPoints);
  }

  function applyWlmFilters() {
    if (!Array.isArray(state.allPoints)) return;
    const country = countrySelect ? countrySelect.value : 'all';
    const mType = monumentTypeSelect ? monumentTypeSelect.value : 'all';
    state.activeCountry = country;
    state.activeMonumentType = mType;
    highlightSelectedCountry(country);
    updateFilters('wlm');
  }

  if (countrySelect) countrySelect.addEventListener('change', applyWlmFilters);
  if (monumentTypeSelect) monumentTypeSelect.addEventListener('change', applyWlmFilters);
  if (groupMonumentsToggle) groupMonumentsToggle.addEventListener('change', applyWlmFilters);

  if (!editionSelect) return;

  editionSelect.addEventListener('change', async (e) => {
    const year = e.target.value || '2026';
    state.selectedYear = year;

    const url = new URL(window.location.href);
    url.searchParams.set('edition', year);
    window.history.replaceState({}, '', url.toString());

    const yearTag = document.getElementById('brand-year-tag');
    if (yearTag) {
      yearTag.textContent = year === 'all' ? 'Todas' : year;
    }

    showLoading(true);
    try {
      const [pointsRes, statsRes] = await Promise.all([
        fetch(`api.php?action=points&edition=${encodeURIComponent(year)}`).then(r => r.json()),
        fetch(`api.php?action=stats&edition=${encodeURIComponent(year)}`).then(r => r.json()).catch(() => null)
      ]);
      if (pointsRes && Array.isArray(pointsRes.features)) {
        const normalized = normalizeWlmFeatures(pointsRes.features);
        state.allPoints = normalized;
        state.allPhotos = normalized.map(f => f.properties);
        populateWlmFilters(state.allPoints);
        applyWlmFilters();
      }
      if (statsRes) {
        state.stats = statsRes;
        renderStatsSummary();
      }
    } catch (err) {
      console.error('Error al cambiar de edición:', err);
    } finally {
      showLoading(false);
    }
  });
});
