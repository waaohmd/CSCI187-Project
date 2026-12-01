const token = window.location.hash.slice(1);
if (/^[a-f0-9]{64}$/.test(token)) {
  const form = document.querySelector('#verify-email');
  form.elements.token.value = token;
  form.hidden = false;
  document.querySelector('#verification-instructions').textContent =
    'Confirm that you want to verify your Campus Marketplace email address.';
  window.history.replaceState(null, '', window.location.pathname);
}
