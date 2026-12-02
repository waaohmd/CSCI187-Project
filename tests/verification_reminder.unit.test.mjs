import assert from 'node:assert/strict';
import { test } from 'node:test';
import { verificationBadge, verificationReminder } from '../assets/marketplace.js';

test('only verified accounts show the SCU email verified badge', () => {
  assert.equal(verificationBadge({ verified: true }), '<span class="badge verified">SCU email verified</span>');
  assert.equal(verificationBadge({ verified: false }), '');
  assert.equal(verificationBadge(null), '');
});

test('verification reminders are hidden for visitors and verified accounts', () => {
  assert.equal(verificationReminder(null), '');
  assert.equal(verificationReminder({ verified: true, verification_email: 'sent' }), '');
});

test('a newly sent verification email prompts users to check inbox and spam', () => {
  const reminder = verificationReminder({ verified: false, verification_email: 'sent' });
  assert.match(reminder, /sent you a verification link/i);
  assert.match(reminder, /spam or junk folder/i);
});

test('an unverified returning user is directed to the most recent verification email', () => {
  for (const status of [undefined]) {
    const reminder = verificationReminder({ verified: false, verification_email: status });
    assert.match(reminder, /most recent verification link/i);
    assert.match(reminder, /spam or junk folder/i);
  }
});

test('a delivery failure gives a retry instruction without claiming an email was sent', () => {
  const reminder = verificationReminder({ verified: false, verification_email: 'unavailable' });
  assert.match(reminder, /couldn’t send a new link/i);
  assert.match(reminder, /spam or junk folder/i);
  assert.match(reminder, /try resending later/i);
});
