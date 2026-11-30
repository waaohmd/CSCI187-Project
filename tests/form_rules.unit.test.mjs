// Unit tests for the help-post scheduling rule and the "Other" category label.
// Each test passes a fixed "now" so results do not depend on when the suite runs.
import assert from 'node:assert/strict';
import test from 'node:test';
import { categoryLabel, filterListings, isPastSchedule, localDateString, localTimeString } from '../assets/marketplace.js';

// November 4, 2026 at 1:30 PM in the browser's local time zone.
const now = new Date(2026, 10, 4, 13, 30);

test('local date and time strings are zero-padded and use the local clock', () => {
  assert.equal(localDateString(new Date(2026, 0, 5, 23, 59)), '2026-01-05');
  assert.equal(localTimeString(new Date(2026, 0, 5, 9, 7)), '09:07');
});

test('a later time today is allowed', () => {
  assert.equal(isPastSchedule('2026-11-04', '15:00', now), false);
});

test('an earlier time today is blocked', () => {
  assert.equal(isPastSchedule('2026-11-04', '10:00', now), true);
});

test('the current minute is still allowed', () => {
  assert.equal(isPastSchedule('2026-11-04', '13:30', now), false);
});

test('one minute ago is blocked', () => {
  assert.equal(isPastSchedule('2026-11-04', '13:29', now), true);
});

test('an early time on a future date is allowed', () => {
  assert.equal(isPastSchedule('2026-11-05', '06:00', now), false);
});

test('any time on a past date is blocked', () => {
  assert.equal(isPastSchedule('2026-11-03', '23:59', now), true);
});

test('an incomplete date or time is left to the required-field check', () => {
  assert.equal(isPastSchedule('', '10:00', now), false);
  assert.equal(isPastSchedule('2026-11-04', '', now), false);
});

test('an "Other" listing shows the category name the seller typed', () => {
  assert.equal(categoryLabel({ category: 'Other', category_detail: 'Sports equipment' }), 'Sports equipment');
});

test('an "Other" listing without a typed name falls back to "Other"', () => {
  assert.equal(categoryLabel({ category: 'Other' }), 'Other');
  assert.equal(categoryLabel({ category: 'Other', category_detail: '   ' }), 'Other');
});

test('a listed category ignores any typed category name', () => {
  assert.equal(categoryLabel({ category: 'Furniture', category_detail: 'Sports equipment' }), 'Furniture');
});

test('search matches a typed category name, and the "Other" filter still includes it', () => {
  const listings = [
    { id: 'bike', name: 'Bike', description: '', location: '', category: 'Other', category_detail: 'Sports equipment', condition: 'Good' },
    { id: 'desk', name: 'Desk', description: '', location: '', category: 'Furniture', category_detail: '', condition: 'Good' }
  ];
  assert.deepEqual(filterListings(listings, { query: 'sports' }).map(item => item.id), ['bike']);
  assert.deepEqual(filterListings(listings, { category: 'Other' }).map(item => item.id), ['bike']);
});
