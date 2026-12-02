import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { test } from 'node:test';
import { displayPostPhotos } from '../assets/marketplace.js';

test('the five sample posts resolve to local photo assets', () => {
  const listings = [['lst_1001', 'mini-fridge'], ['lst_1002', 'desk'], ['lst_1003', 'chair']];
  for (const [id, name] of listings) {
    const original = [`assets/${name}.svg`];
    const [photo] = displayPostPhotos({ id, photos: original }, 'listings');
    assert.equal(photo, `assets/sample-photos/${name}.jpg`);
    assert.ok(existsSync(new URL(`../${photo}`, import.meta.url)));
    assert.deepEqual(original, [`assets/${name}.svg`]);
  }
  for (const id of ['hlp_2001', 'hlp_2002']) {
    const [photo] = displayPostPhotos({ id }, 'help');
    assert.ok(existsSync(new URL(`../${photo}`, import.meta.url)));
  }
});

test('photography added by users stays in place', () => {
  const photos = ['data:image/jpeg;base64,example'];
  assert.deepEqual(displayPostPhotos({ id: 'lst_1001', photos }, 'listings'), photos);
  assert.deepEqual(displayPostPhotos({ id: 'hlp_2001', photos }, 'help'), photos);
  assert.deepEqual(displayPostPhotos({ id: 'other', photos: ['assets/desk.svg'] }, 'listings'), ['assets/desk.svg']);
});
