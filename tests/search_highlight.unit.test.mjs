import assert from 'node:assert/strict';
import test from 'node:test';
import { splitSearchMatches } from '../assets/marketplace.js';

test('highlights repeated matches without changing their case', () => {
  assert.deepEqual(splitSearchMatches('Desk and DESK', 'desk'), [
    { text: 'Desk', match: true }, { text: ' and ', match: false }, { text: 'DESK', match: true }
  ]);
});

test('treats special characters as text and handles empty queries', () => {
  assert.deepEqual(splitSearchMatches('A [desk]', '['), [
    { text: 'A ', match: false }, { text: '[', match: true }, { text: 'desk]', match: false }
  ]);
  assert.deepEqual(splitSearchMatches('Desk', ' '), [{ text: 'Desk', match: false }]);
});
