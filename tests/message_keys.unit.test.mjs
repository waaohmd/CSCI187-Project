import assert from 'node:assert/strict';
import test from 'node:test';
import { shouldSendMessageOnKey } from '../assets/marketplace.js';

test('Enter sends the message, but Shift+Enter and composition do not', () => {
  assert.equal(shouldSendMessageOnKey({ key: 'Enter' }), true);
  assert.equal(shouldSendMessageOnKey({ key: 'Enter', shiftKey: true }), false);
  assert.equal(shouldSendMessageOnKey({ key: 'Enter', isComposing: true }), false);
  assert.equal(shouldSendMessageOnKey({ key: 'a' }), false);
});
