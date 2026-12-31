#!/usr/bin/env node
// Generate partial Blade peta Indonesia stylized untuk homepage product-tour.
// Dekoratif — TIDAK memuat titik data SPKLU nyata (spec 2026-12-31).
// Outline: GeoJSON publik domain johan/world.geo.json (IDN), disederhanakan
// dengan Douglas-Peucker per sisi ring (ring dibelah di 2 anchor lat ekstrem
// agar poligon tertutup tidak kolaps).
// Regenerate: node scripts/generate_indonesia_map_svg.mjs
import { writeFileSync } from 'node:fs';

const URL_GEOJSON = 'https://raw.githubusercontent.com/johan/world.geo.json/master/countries/IDN.geo.json';
const OUTPUT = new URL('../resources/views/partials/indonesia-map.blade.php', import.meta.url);

// Proyeksi equirectangular sederhana → viewBox 1000 x 375.
const LON_MIN = 94.0;
const LAT_MAX = 6.5;
const LAT_SPAN = 18;
const K = 1000 / 48;
const HEIGHT = Math.round(LAT_SPAN * K);
const px = (lon) => (lon - LON_MIN) * K;
const py = (lat) => (LAT_MAX - lat) * K;

// [nama, lon, lat, delay pulse (s), dxLabel, dyLabel, textAnchor]
// dxLabel/dyLabel mencegah label tumpang tindih di klaster Pulau Jawa.
const KOTA = [
  ['Medan',       98.68,   3.59, 0.00,  14,  6, 'start'],
  ['Palembang',  104.75,  -2.98, 0.15,  14,  6, 'start'],
  ['Jakarta',    106.85,  -6.20, 0.30, -14,  6, 'end'],
  ['Bandung',    107.60,  -6.90, 0.45,  14, 26, 'start'],
  ['Semarang',   110.42,  -7.00, 0.60,  14, -8, 'start'],
  ['Yogyakarta', 110.37,  -7.80, 0.75, -14, 18, 'end'],
  ['Surabaya',   112.75,  -7.25, 0.90,  14, -8, 'start'],
  ['Denpasar',   115.20,  -8.65, 1.05,  14,  6, 'start'],
  ['Balikpapan', 116.85,  -1.25, 1.20,  14,  6, 'start'],
  ['Makassar',   119.43,  -5.15, 1.35,  14,  6, 'start'],
  ['Manado',     124.85,   1.48, 1.50,  14,  6, 'start'],
];

function rdpOpen(points, eps) {
  if (points.length < 3) return points;
  let dmax = 0, idx = 0;
  const [ax, ay] = points[0], [bx, by] = points[points.length - 1];
  const dx = bx - ax, dy = by - ay;
  const den = Math.hypot(dx, dy) || 1e-12;
  for (let i = 1; i < points.length - 1; i++) {
    const [qx, qy] = points[i];
    const d = Math.abs(dy * qx - dx * qy + bx * ay - by * ax) / den;
    if (d > dmax) { dmax = d; idx = i; }
  }
  if (dmax > eps) {
    const left = rdpOpen(points.slice(0, idx + 1), eps);
    const right = rdpOpen(points.slice(idx), eps);
    return left.slice(0, -1).concat(right);
  }
  return [points[0], points[points.length - 1]];
}

// Ring GeoJSON tertutup tidak boleh langsung di-RDP (titik awal = akhir).
// Belah ring di 2 titik lat ekstrem, RDP per sisi, gabung kembali.
function simplifyRing(ring, eps) {
  const r = ring.slice(0, -1);
  let iMin = 0, iMax = 0;
  for (let i = 1; i < r.length; i++) {
    if (r[i][1] < r[iMin][1]) iMin = i;
    if (r[i][1] > r[iMax][1]) iMax = i;
  }
  if (iMin === iMax) return [r[0], r[0]];
  const [a, b] = iMin < iMax ? [iMin, iMax] : [iMax, iMin];
  const side1 = r.slice(a, b + 1);
  const side2 = r.slice(b).concat(r.slice(0, a + 1));
  return rdpOpen(side1, eps).slice(0, -1).concat(rdpOpen(side2, eps));
}

const geo = await (await fetch(URL_GEOJSON)).json();
const features = geo.type === 'FeatureCollection' ? geo.features : [geo];
const polys = [];
for (const f of features) {
  if (f.geometry.type === 'Polygon') polys.push(f.geometry.coordinates);
  if (f.geometry.type === 'MultiPolygon') polys.push(...f.geometry.coordinates);
}

const bboxArea = (r) => {
  let a = 180, b = -180, c = 90, d = -90;
  for (const [lon, lat] of r) {
    a = Math.min(a, lon); b = Math.max(b, lon);
    c = Math.min(c, lat); d = Math.max(d, lat);
  }
  return (b - a) * (d - c);
};

// Hanya pulau dengan bbox >= 1 derajat² — pulau kecil dihilangkan (dekoratif).
const rings = polys.map((p) => p[0]).filter((r) => bboxArea(r) >= 1.0);
const paths = rings.map((r) => {
  const pts = simplifyRing(r, 0.15);
  return pts.map(([lon, lat], i) => `${i === 0 ? 'M' : 'L'}${px(lon).toFixed(1)} ${py(lat).toFixed(1)}`).join('') + 'Z';
});
const landD = paths.join(' ');

const cities = KOTA.map(([name, lon, lat, delay, dx, dy, anchor]) =>
  `        <g class="indonesia-map__city" role="img" aria-label="${name}" tabindex="0" style="--pulse-delay: ${delay.toFixed(2)}s">
            <circle class="indonesia-map__halo" cx="${px(lon).toFixed(1)}" cy="${py(lat).toFixed(1)}" r="6"/>
            <circle class="indonesia-map__dot" cx="${px(lon).toFixed(1)}" cy="${py(lat).toFixed(1)}" r="6"/>
            <text class="indonesia-map__label" x="${(px(lon) + dx).toFixed(1)}" y="${(py(lat) + dy).toFixed(1)}" text-anchor="${anchor}">${name}</text>
        </g>`
).join('\n');

const daftarKota = KOTA.map(([name]) => name).join(', ');

const partial = `{{-- Partial peta Indonesia stylized — DIHASILKAN oleh scripts/generate_indonesia_map_svg.mjs.
     Dekoratif: TIDAK memuat titik data SPKLU nyata (spec 2026-12-31). Jangan edit manual;
     regenerate dengan: node scripts/generate_indonesia_map_svg.mjs --}}
<div class="indonesia-map-panel">
    <svg class="indonesia-map" viewBox="0 0 1000 ${HEIGHT}" xmlns="http://www.w3.org/2000/svg">
        <path class="indonesia-map__land" d="${landD}" aria-hidden="true"/>
${cities}
    </svg>
</div>
<ul class="product-tour-sr-only">
    <li>Kota pada ilustrasi jangkauan: ${daftarKota}.</li>
</ul>
`;

writeFileSync(OUTPUT, partial);
console.log(`partial ditulis: ${OUTPUT.pathname}`);
console.log(`ukuran: ${partial.length} byte | path d: ${landD.length} byte | pulau: ${rings.length}`);
