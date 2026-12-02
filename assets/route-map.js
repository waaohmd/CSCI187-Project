const EARTH_RADIUS_KM = 6371.0088;
const SCU_CAMPUS = [37.3496, -121.9390];

// Approximate building coordinates for the bundled sample locations only.
const SAMPLE_LOCATIONS = {
  'cowell health center': { lat: 37.3481965, lng: -121.9356542 },
  'campisi residence hall': { lat: 37.347778, lng: -121.936667 },
  'graham residence hall': { lat: 37.3475, lng: -121.937222 },
  'leavey event center': { lat: 37.34917, lng: -121.93524 },
  'safeway, 2605 the alameda': { lat: 37.3451853, lng: -121.9364534 }
};

export function sampleLocationPoint(location) {
  return SAMPLE_LOCATIONS[String(location ?? '').trim().toLowerCase()] ?? null;
}

export function createItemMap(element, items, leaflet = globalThis.L) {
  if (!leaflet) return null;
  const map = leaflet.map(element).setView(SCU_CAMPUS, 15);
  leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>' }).addTo(map);
  const markers = leaflet.layerGroup().addTo(map);
  function update(itemsToShow) {
    markers.clearLayers();
    for (const item of itemsToShow) {
      const point = item.map_points ? { lat: Number(item.map_points.pickup_lat), lng: Number(item.map_points.pickup_lng) } : sampleLocationPoint(item.location);
      if (!point || !Number.isFinite(point.lat) || !Number.isFinite(point.lng)) continue;
      const label = document.createElement('span');
      label.textContent = item.name;
      leaflet.marker(point).bindTooltip(label, { permanent: true, direction: 'top' }).addTo(markers);
    }
  }
  update(items);
  return { update, refresh: () => map.invalidateSize() };
}

export function createPickupPicker(element, initialPoint, onChange, leaflet = globalThis.L) {
  if (!leaflet) return null;
  const map = leaflet.map(element).setView(initialPoint || SCU_CAMPUS, initialPoint ? 17 : 15);
  leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>' }).addTo(map);
  let marker = null;
  function place(point) {
    if (marker) map.removeLayer(marker);
    marker = leaflet.marker(point).addTo(map);
    onChange({ lat: point.lat, lng: point.lng });
  }
  if (initialPoint) place(initialPoint);
  map.on('click', event => place(event.latlng));
  return { refresh: () => map.invalidateSize(), destroy: () => map.remove() };
}

export function straightLineDistanceKm(first, second) {
  const radians = degrees => degrees * Math.PI / 180;
  const latitudeDelta = radians(second.lat - first.lat);
  const longitudeDelta = radians(second.lng - first.lng);
  const a = Math.sin(latitudeDelta / 2) ** 2 + Math.cos(radians(first.lat)) *
    Math.cos(radians(second.lat)) * Math.sin(longitudeDelta / 2) ** 2;
  return 2 * EARTH_RADIUS_KM * Math.asin(Math.min(1, Math.sqrt(a)));
}

export function createRoutePicker(element, initialPoints, onChange, leaflet = globalThis.L) {
  if (!leaflet) return null;
  const map = leaflet.map(element).setView(SCU_CAMPUS, 15);
  leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
  }).addTo(map);
  const points = { pickup: initialPoints?.pickup ?? null, dropoff: initialPoints?.dropoff ?? null };
  const markers = {};
  let selected = points.pickup ? 'dropoff' : 'pickup';
  function placePoint(kind, point) {
    points[kind] = { lat: point.lat, lng: point.lng };
    if (markers[kind]) map.removeLayer(markers[kind]);
    markers[kind] = leaflet.marker(points[kind]).addTo(map).bindTooltip(kind === 'pickup' ? 'Pickup' : 'Drop-off', { permanent: true, direction: 'top' });
  }
  for (const kind of ['pickup', 'dropoff']) if (points[kind]) placePoint(kind, points[kind]);
  if (points.pickup && points.dropoff) map.fitBounds([points.pickup, points.dropoff], { padding: [50, 50], maxZoom: 17 });
  else if (points.pickup) map.setView(points.pickup, 17);
  map.on('click', event => {
    placePoint(selected, event.latlng);
    selected = selected === 'pickup' ? 'dropoff' : 'pickup';
    onChange({ ...points }, selected);
  });
  onChange({ ...points }, selected);
  return {
    select: kind => { selected = kind; onChange({ ...points }, selected); },
    refresh: () => map.invalidateSize(),
    destroy: () => map.remove()
  };
}

export function createPublishedMap(container, { pickup, dropoff }, leaflet = globalThis.L) {
  const status = container.querySelector('.route-map-status');
  if (!leaflet) {
    status.textContent = 'The map could not load. Check your internet connection and reload the page.';
    return null;
  }
  const map = leaflet.map(container.querySelector('.route-map')).setView(SCU_CAMPUS, 15);
  leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>'
  }).addTo(map);
  for (const [point, label] of [[pickup, 'Pickup'], [dropoff, 'Drop-off']]) {
    if (!point) continue;
    leaflet.tooltip({ permanent: true, direction: 'top', className: 'route-location-label', offset: [0, -2] })
      .setLatLng(point).setContent(label).addTo(map);
  }
  if (pickup && dropoff) {
    const points = [pickup, dropoff];
    leaflet.polyline(points, { color: '#2457d6', dashArray: '6 6' }).addTo(map);
    const km = straightLineDistanceKm(pickup, dropoff);
    status.textContent = `Distance: ${km.toFixed(2)} km (${(km * 0.621371).toFixed(2)} miles)`;
    map.fitBounds(points.map(point => [point.lat, point.lng]), { padding: [55, 55], maxZoom: 17 });
  } else {
    status.textContent = '';
    const point = pickup ?? dropoff;
    if (point) map.setView([point.lat, point.lng], 17);
  }
  return { refresh: () => map.invalidateSize(), destroy: () => map.remove() };
}
