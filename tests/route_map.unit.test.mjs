import assert from 'node:assert/strict';
import test from 'node:test';
import { createItemMap, createPickupPicker, createPublishedMap, createRoutePicker, sampleLocationPoint, straightLineDistanceKm } from '../assets/route-map.js';

test('identical points have zero distance', () => {
  const point = { lat: 37.3496, lng: -121.939 };
  assert.equal(straightLineDistanceKm(point, point), 0);
});

test('one degree of latitude is about 111 km', () => {
  const km = straightLineDistanceKm({ lat: 0, lng: 0 }, { lat: 1, lng: 0 });
  assert.ok(km > 111 && km < 112);
});

test('distance is symmetric and handles the date line', () => {
  const a = { lat: 0, lng: 179.9 };
  const b = { lat: 0, lng: -179.9 };
  assert.ok(straightLineDistanceKm(a, b) < 23);
  assert.ok(Math.abs(straightLineDistanceKm(a, b) - straightLineDistanceKm(b, a)) < 1e-9);
});

test('known sample names resolve without guessing unknown addresses', () => {
  assert.deepEqual(sampleLocationPoint(' Cowell Health Center '), { lat: 37.3481965, lng: -121.9356542 });
  assert.equal(sampleLocationPoint('an unknown address'), null);
});

test('the detail map labels both locations and shows distance without pins', () => {
  const status = { textContent: '' };
  const calls = [];
  const map = { setView: () => map, invalidateSize() {}, remove() {}, fitBounds: () => calls.push('fit') };
  const leaflet = {
    map: () => map,
    tileLayer: () => ({ addTo() {} }),
    tooltip: () => ({ setLatLng(point) { calls.push(point); return this; }, setContent(label) { calls.push(label); return this; }, addTo() {} }),
    polyline: () => ({ addTo() { calls.push('line'); } }),
    marker: () => { throw new Error('The map must not create pins'); }
  };
  const container = { querySelector: selector => selector === '.route-map-status' ? status : {} };
  createPublishedMap(container, { pickup: { lat: 0, lng: 0 }, dropoff: { lat: 1, lng: 0 } }, leaflet);
  assert.equal(status.textContent, 'Distance: 111.20 km (69.09 miles)');
  assert.deepEqual(calls, [{ lat: 0, lng: 0 }, 'Pickup', { lat: 1, lng: 0 }, 'Drop-off', 'line', 'fit']);
});

test('the map hides distance when one location is missing', () => {
  const status = { textContent: 'Loading map…' };
  const map = { setView: () => map, invalidateSize() {}, remove() {} };
  const leaflet = { map: () => map, tileLayer: () => ({ addTo() {} }), tooltip: () => ({ setLatLng() { return this; }, setContent() { return this; }, addTo() {} }) };
  const container = { querySelector: selector => selector === '.route-map-status' ? status : {} };
  createPublishedMap(container, { pickup: { lat: 0, lng: 0 }, dropoff: null }, leaflet);
  assert.equal(status.textContent, '');
});

test('the route picker sets and replaces pickup and drop-off pins', () => {
  let click;
  const updates = [];
  const removed = [];
  const map = { setView: () => map, on: (event, handler) => { click = handler; }, removeLayer: marker => removed.push(marker), invalidateSize() {}, remove() {} };
  const leaflet = {
    map: () => map,
    tileLayer: () => ({ addTo() {} }),
    marker: point => ({ point, addTo() { return this; }, bindTooltip() { return this; } })
  };
  const picker = createRoutePicker({}, {}, (points, selected) => updates.push({ points, selected }), leaflet);
  click({ latlng: { lat: 1, lng: 2 } });
  click({ latlng: { lat: 3, lng: 4 } });
  assert.deepEqual(updates.at(-1).points, { pickup: { lat: 1, lng: 2 }, dropoff: { lat: 3, lng: 4 } });
  picker.select('dropoff');
  click({ latlng: { lat: 5, lng: 6 } });
  assert.deepEqual(updates.at(-1).points.dropoff, { lat: 5, lng: 6 });
  assert.equal(removed.length, 1);
});

test('the pickup picker selects and replaces a location', () => {
  let click;
  let removed = 0;
  const selected = [];
  const map = { setView: () => map, on: (event, handler) => { click = handler; }, removeLayer: () => { removed++; }, invalidateSize() {}, remove() {} };
  const leaflet = { map: () => map, tileLayer: () => ({ addTo() {} }), marker: () => ({ addTo() { return this; } }) };
  const picker = createPickupPicker({}, null, point => selected.push(point), leaflet);
  click({ latlng: { lat: 1, lng: 2 } });
  click({ latlng: { lat: 3, lng: 4 } });
  assert.deepEqual(selected, [{ lat: 1, lng: 2 }, { lat: 3, lng: 4 }]);
  assert.equal(removed, 1);
  picker.destroy();
  assert.equal(createPickupPicker({}, null, () => {}, null), null);
});

test('item map shows mapped listings with text labels and skips unknown locations', () => {
  const originalDocument = globalThis.document;
  globalThis.document = { createElement: () => ({ textContent: '' }) };
  try {
    const markers = [];
    const layer = { addTo() { return this; }, clearLayers() { markers.length = 0; } };
    const map = { setView: () => map, invalidateSize() {} };
    const leaflet = {
      map: () => map,
      tileLayer: () => ({ addTo() {} }),
      layerGroup: () => layer,
      marker: point => ({ bindTooltip(label) { this.label = label.textContent; return this; }, addTo() { markers.push({ point, label: this.label }); } })
    };
    const itemMap = createItemMap({}, [{ name: '<Desk>', map_points: { pickup_lat: 37.3, pickup_lng: -121.9 } }, { name: 'Unknown', location: 'Unknown' }], leaflet);
    assert.deepEqual(markers, [{ point: { lat: 37.3, lng: -121.9 }, label: '<Desk>' }]);
    itemMap.update([]);
    assert.equal(markers.length, 0);
    assert.equal(createItemMap({}, [], null), null);
  } finally { globalThis.document = originalDocument; }
});
