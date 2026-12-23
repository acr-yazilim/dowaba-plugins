/* Setup screen of DoWaba AI Chatbot for WooCommerce. The texts come from PHP (window.dowabaAiAdmin). */
(function () {
  'use strict';

  const config = window.dowabaAiAdmin;
  const byId = (id) => document.getElementById(id);

  async function post(action) {
    const body = new URLSearchParams({ action, nonce: config.nonce });
    const response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
    return response.json();
  }

  // Ask before a form that stops the current connection is sent.
  document.querySelectorAll('.dowaba-ai form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(config.text[form.dataset.confirm])) {
        event.preventDefault();
      }
    });
  });

  // DoWaba opens in a new tab. When the user comes back, show the new state of the connection.
  document.querySelectorAll('.dowaba-ai-connect').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!event.defaultPrevented) {
        window.addEventListener('focus', () => window.location.reload(), { once: true });
      }
    });
  });

  document.querySelectorAll('.dowaba-ai [data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
      const input = byId(button.dataset.copy);
      const label = button.textContent;
      input.select();
      try {
        await navigator.clipboard.writeText(input.value);
        button.textContent = config.text.copied;
      } catch (error) {
        button.textContent = config.text.copyFailed; // The browser allows copying only on https pages.
      }
      setTimeout(() => { button.textContent = label; }, 2500);
    });
  });

  byId('dowaba-ai-new-key').addEventListener('click', async () => {
    const connected = document.querySelector('.dowaba-ai form[data-confirm="confirmDisconnect"]');
    if (connected && !window.confirm(config.text.confirmReconnect)) {
      return;
    }
    try {
      const result = await post('dowaba_ai_new_key');
      byId('dowaba-ai-key').value = result.data.key || '';
      byId('dowaba-ai-key-box').hidden = !result.data.key;
    } catch (error) {
      window.alert(config.text.failed);
    }
  });

  byId('dowaba-ai-test').addEventListener('click', async () => {
    const output = byId('dowaba-ai-test-result');
    output.textContent = config.text.testing;
    try {
      const result = await post('dowaba_ai_test');
      output.textContent = result.data.message;
    } catch (error) {
      output.textContent = config.text.failed;
    }
  });
})();
