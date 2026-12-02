import assert from 'node:assert/strict';
import test from 'node:test';
import { filterByPresets, filterByRanges, filterHelpPosts, sortByEstimate } from '../assets/marketplace.js';

const posts = [
  { title: 'Move desk', type: 'Delivery', details: 'Stairs', from_location: 'Graham', to_location: 'Cowell', weight_lb: 40, duration_minutes: 30, price: 20 },
  { title: 'Drive chair', type: 'Driving', details: 'Car', from_location: 'Safeway', to_location: 'Graham', weight_lb: null, duration_minutes: 10, price: 5 },
  { title: 'Move table', type: 'Delivery', details: '', from_location: '', to_location: '', weight_lb: 80, duration_minutes: null, price: 15 }
];

test('range filters exclude unknown values only when a limit is applied', () => {
  assert.equal(filterByRanges(posts, [{ field: 'weight_lb', min: '', max: '' }]).length, 3);
  assert.deepEqual(filterByRanges(posts, [{ field: 'weight_lb', min: '', max: '50' }]), [posts[0]]);
  assert.deepEqual(filterByRanges(posts, [{ field: 'price', min: '10', max: '20' }]), [posts[0], posts[2]]);
});

test('help filters search locations and match type', () => {
  assert.deepEqual(filterHelpPosts(posts, 'graham', 'Delivery'), [posts[0]]);
});

test('sorting handles prices and places unknown times last', () => {
  assert.deepEqual(sortByEstimate(posts, 'price', 'low'), [posts[1], posts[2], posts[0]]);
  assert.deepEqual(sortByEstimate(posts, 'duration_minutes', 'longest'), [posts[0], posts[1], posts[2]]);
  assert.deepEqual(posts.map(post => post.title), ['Move desk', 'Drive chair', 'Move table']);
});

test('multiple presets match either range while unknown values remain excluded', () => {
  const ranges = [{ min: '0', max: '50' }, { min: '75', max: '100' }];
  assert.deepEqual(filterByPresets(posts, 'weight_lb', ranges), [posts[0], posts[2]]);
  assert.deepEqual(filterByPresets(posts, 'weight_lb', []), posts);
  assert.deepEqual(filterByPresets(posts, 'price', [{ min: '0', max: '10' }]), [posts[1]]);
});
