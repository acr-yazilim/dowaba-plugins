/**
 * DoWaba screen for shop back offices
 *
 * Texts and local routes come from the escaped data-config attribute.
 *
 * How it works:
 *   - Every click sends {action, fields} to the shop (config.endpoint). The shop asks DoWaba and gives back
 *     the new state. This script never talks to DoWaba itself.
 *   - The state says which stage the shop is in: setup, code, link or ready. Before the shop is registered
 *     there is no state, that is the stage "start".
 *   - A stage is a list of cards. After every answer only the cards that changed are drawn again.
 *   - Text from the server is always written as text, never as HTML.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
(function () {
  'use strict';

  const CODE_POLL = 10000;
  const LINK_POLL = 5000;
  const FOCUS_PAUSE = 3000; // coming back to the tab asks for the new state, but not more often than this

  // ------------------------------------------------------------------ small helpers

  /** Makes an element. Names that begin with "on" are events, null and false leave the attribute out. */
  function el(tag, props, ...children) {
    const node = document.createElement(tag);
    Object.entries(props || {}).forEach(([name, value]) => {
      if (name.startsWith('on')) node.addEventListener(name.slice(2), value);
      else if (value !== null && value !== undefined && value !== false) node.setAttribute(name, value === true ? '' : value);
    });
    children.flat(Infinity).forEach((child) => {
      if (child === null || child === undefined || child === false) return;
      if (child instanceof Node) node.append(child);
      else {
        const text = document.createTextNode('');
        text.textContent = String(child);
        node.append(text);
      }
    });
    return node;
  }

  /** Substitute translated placeholders. */
  const fill = (text, values) => text.replace(/\{(\w+)\}/g, (all, name) => (name in values ? values[name] : all));

  function safeUrl(value) {
    if (typeof value !== 'string' || !value.startsWith('https://')) return '';
    try {
      const url = new URL(value);
      return url.protocol === 'https:' && !url.username && !url.password ? url.href : '';
    } catch (error) { return ''; }
  }

  function paymentUrl(provider, answer) {
    if (provider === 'paytr') {
      const url = answer.iframe_url;
      return typeof url === 'string' && /^https:\/\/www\.paytr\.com\/odeme\/guvenli\/[A-Za-z0-9_-]+$/.test(url) ? url : '';
    }
    const url = safeUrl(answer.checkout_url);
    return provider === 'stripe' && url && new URL(url).origin === 'https://checkout.stripe.com' ? url : '';
  }

  // Answers of the assistant come in the style of WhatsApp. Only *bold* and https addresses are changed,
  // everything else stays plain text.
  const LINK = /(https:\/\/[^\s<>"]*[^\s<>".,;:!?)\]}*'_])/;
  const BOLD = /(\*[^\s*](?:[^*\n]*[^\s*])?\*)(?![\w*])/;
  const bold = (text) => text.split(BOLD).map((part, i) => (i % 2 ? el('strong', {}, part.slice(1, -1)) : part));
  const rich = (text) => String(text).split(/(\[[^\]\n]{1,200}\]\(https:\/\/[^\s<>"]+?\))/).flatMap((piece, index) => {
    const anchor = (label, url) => safeUrl(url) ? el('a', { href: safeUrl(url), target: '_blank', rel: 'noopener noreferrer nofollow' }, label) : label;
    if (index % 2) {
      const end = piece.indexOf('](');
      return anchor(piece.slice(1, end), piece.slice(end + 2, -1));
    }
    return piece.split(LINK).flatMap((part, i) => (i % 2 ? anchor(part, part) : bold(part)));
  });

  function begin(root) {
    const config = JSON.parse(root.getAttribute('data-config'));
    const t = config.texts;
    const endpoint = new URL(config.endpoint, location.href);
    if (endpoint.origin !== location.origin) return;
    endpoint.searchParams.set('user_token', new URL(location.href).searchParams.get('user_token') || '');
    const advanced = document.getElementById(config.fallback);
    if (config.problem === 'local' && !config.registered && advanced) {
      advanced.open = true;
      root.hidden = true;
      return;
    }
    let locale; // for dates and amounts; without a valid one the browser uses its own
    try { [locale] = Intl.getCanonicalLocales(config.locale); } catch (error) { /* stays empty */ }

    let state = null; // last state of the server
    let registered = config.registered;
    let failed = ''; // error code of the first request, when there is no state to show
    let busy = false; // a click is being worked on
    let turn = 0; // number of clicks; an answer that began before the last click is old
    let notice = null; // {card, code}: error text inside a card
    let sent = null; // what the setup form sent, to ask for the code again
    let newAccount = false; // a shop that was here before opens a new account, so it has to accept the terms
    let opened = false; // the connection of a channel was opened in another tab
    let lastRefresh = 0;
    let payment = null;
    let conversation = null; // number of the test chat

    const cards = el('div', { class: 'dowaba-cards' });
    root.replaceChildren(cards);

    // ---------------------------------------------------------------- requests

    async function send(action, fields) {
      let answer = null;
      try {
        const response = await fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ action, fields: fields || {} }),
        });
        const text = await response.text();
        try {
          answer = JSON.parse(text);
        } catch (error) {
          return { error: 'signed_out' }; // the shop answered with its sign-in page
        }
      } catch (error) {
        return { error: 'unavailable' }; // no internet connection
      }
      return answer && typeof answer === 'object' ? answer : { error: 'unavailable' };
    }

    /** Work of a button. All buttons are closed until the answer is there. */
    async function run(button, action, fields, done) {
      if (busy) return;
      busy = true;
      turn += 1;
      const card = button.closest('.dowaba-card').dataset.card;
      const buttons = [...root.querySelectorAll('button:not(:disabled)')];
      buttons.forEach((one) => { one.disabled = true; });
      button.setAttribute('aria-busy', 'true');
      showNotice(null);

      const answer = await send(action, fields);

      busy = false;
      buttons.forEach((one) => { one.disabled = false; });
      button.removeAttribute('aria-busy');
      if (answer.error) fail(answer, card);
      else if (done) done(answer);
      else accept(answer);
      // A closed button loses the focus. It goes back to the button, or to the heading of the new card.
      if (document.activeElement === document.body) {
        const target = button.isConnected ? button : cards.querySelector(`[data-card="${card}"] h2`) || cards.querySelector('h2');
        if (target) target.focus();
      }
    }

    /** Asks for the new state without a click: at the beginning, while waiting, and back in this tab. */
    async function refresh() {
      if (busy || !registered) return;
      const before = ++turn;
      lastRefresh = Date.now();
      const answer = await send('state');
      if (before !== turn) return;
      if (!answer.error) {
        const waiting = stage() === 'code' || stage() === 'link';
        accept(answer);
        if (waiting && stage() === 'setup') showNotice({ card: 'setup', code: 'expired' });
      } else if (!state || ['unknown_install', 'not_available'].includes(answer.error)) fail(answer, '');
    }

    function accept(answer) {
      const before = stage();
      if (!registered) root.dispatchEvent(new Event('dowaba-registered'));
      state = answer;
      registered = true;
      failed = '';
      draw(before);
    }

    function fail(answer, card) {
      const before = stage();
      if (answer.error === 'unknown_install') {
        config.replaces_key = false;
        registered = false;
        state = null;
        conversation = null;
        sent = null;
        newAccount = false;
      } else if (answer.error === 'manager_required' && state) {
        state = { ...state, manager: false };
      } else if (answer.error === 'consent_required' && state && state.returning) {
        newAccount = true;
        state = { ...state, stage: 'setup' };
      } else if (answer.state) {
        state = answer.state;
      } else if (registered && !state) {
        failed = answer.error;
      }
      if (answer.error === 'not_available') {
        if (advanced) advanced.open = true;
        if (!card || card === 'start') {
          stopPayment();
          registered = false;
          state = null;
          cards.replaceChildren(el('p', { class: 'dowaba-warning', role: 'alert' }, t.errors.not_available));
          return;
        }
      }
      draw(before);
      showNotice({ card, code: answer.error });
    }

    // ---------------------------------------------------------------- drawing

    function stage() {
      if (!registered) return 'start';
      if (!state) return failed ? 'failed' : 'loading';
      return state.stage;
    }

    /**
     * Cards of a stage: [name, values the card shows, function that builds it].
     * A card is built again only when its values changed, so typed text and the chat stay.
     */
    function list() {
      const s = state || {};
      switch (stage()) {
        case 'start': return [['start', [], startCard]];
        case 'loading': return [['loading', [], loadingCard]];
        case 'failed': return [['failed', failed, failedCard]];
        case 'ready': return readyCards(s);
        default:
          if (!s.owner) return [['owner', [], ownerCard]];
          if (s.stage === 'code' && s.code) return [['code', s.code, codeCard]];
          if (s.stage === 'link' && s.link) return [['link', s.link, linkCard]];
          return [['setup', [s.returning, newAccount], setupCard]];
      }
    }

    function draw(stageBefore) {
      const old = new Map([...cards.children].map((card) => [card.dataset.card, card]));
      let lostFocus = false;
      const next = list().filter(Boolean).map(([name, values, build]) => {
        const signature = JSON.stringify(values);
        const card = old.get(name);
        if (card && card.dowabaSignature === signature) return card;
        lostFocus = lostFocus || Boolean(card && card.contains(document.activeElement));
        const fresh = el('section', { class: 'dowaba-card', 'data-card': name, 'aria-labelledby': 'dowaba-title-' + name }, build(name));
        fresh.dowabaSignature = signature;
        fresh.dowabaNew = Boolean(card);
        return fresh;
      });
      // Cards that stay keep their place in the page. Moving them would close the keyboard of a phone.
      next.forEach((card, i) => { if (cards.children[i] !== card) cards.insertBefore(card, cards.children[i] || null); });
      [...cards.children].slice(next.length).forEach((card) => card.remove());

      if (payment && !payment.box.isConnected) stopPayment();
      if (state && state.credit) updateBalance(state.credit);
      else if (state && !payment) {
        const summary = root.querySelector('.dowaba-credit-summary');
        if (summary) summary.replaceChildren();
      }

      const changed = stageBefore !== undefined && stageBefore !== 'loading' && stageBefore !== stage();
      if (changed || lostFocus) {
        const target = changed ? next[0] : next.find((card) => card.dowabaNew) || next[0];
        target.querySelector('h2').focus();
      }
      next.forEach((card) => { card.dowabaNew = false; });
    }

    /** On a phone the fixed bar of the back office can cover the first heading. This moves the cards below it. */
    function clearBar() {
      root.style.paddingTop = '';
      const bars = config.bar ? [...document.querySelectorAll(config.bar)].filter((bar) => getComputedStyle(bar).position === 'fixed') : [];
      const covered = Math.max(0, ...bars.map((bar) => bar.getBoundingClientRect().bottom)) - (root.getBoundingClientRect().top + window.scrollY);
      if (covered > 0) root.style.paddingTop = Math.ceil(covered) + 12 + 'px';
    }

    /** Error text at the end of the card in which it happened. */
    function showNotice(next) {
      notice = next;
      root.querySelectorAll('.dowaba-notice').forEach((node) => node.remove());
      if (!notice) return;
      const card = [...cards.children].find((one) => one.dataset.card === notice.card) || cards.firstElementChild;
      const paymentErrors = ['credit_not_available', 'stripe_disabled', 'paytr_disabled', 'shopify_managed',
        'reseller_wallet_managed', 'internal_entitlement_required', 'invalid_provider'];
      const text = paymentErrors.includes(notice.code) ? t.credit_unavailable
        : typeof t.errors[notice.code] === 'string' ? t.errors[notice.code] : t.errors.unavailable;
      const node = el('div', { class: 'dowaba-notice', role: 'alert' }, el('strong', {}, t.error_title), el('p', {}, text));
      card.append(node);
      node.scrollIntoView({ block: 'nearest' });
    }

    // ---------------------------------------------------------------- parts of a card

    const title = (name, text, badge) => el('h2', { id: 'dowaba-title-' + name, tabindex: '-1' }, text, badge && ' ', badge);
    // Not <h3>: back offices draw their own bars and margins around it.
    const subtitle = (...children) => el('div', { class: 'dowaba-subtitle', role: 'heading', 'aria-level': '3' }, ...children);
    const badge = (text, kind) => el('span', { class: 'dowaba-badge dowaba-badge-' + kind }, text);
    const muted = (text) => el('p', { class: 'dowaba-muted' }, text);
    const button = (text, onclick, kind) => el('button', { type: 'button', class: 'dowaba-button' + (kind ? ' dowaba-' + kind : ''), onclick: (event) => onclick(event.currentTarget) }, text);
    const newTab = () => el('span', { class: 'dowaba-hidden' }, ' (' + t.new_tab + ')');
    const link = (text, url, kind) => safeUrl(url) && el('a', { href: safeUrl(url), target: '_blank', rel: 'noopener noreferrer', class: kind ? 'dowaba-button dowaba-' + kind : null }, text, newTab());
    const row = (...children) => el('div', { class: 'dowaba-row' }, ...children);

    function checkbox(name, text, required) {
      const input = el('input', { type: 'checkbox', id: 'dowaba-' + name, required });
      return { input, node: el('div', { class: 'dowaba-check' }, input, el('label', { for: 'dowaba-' + name }, text)) };
    }

    /**
     * Opens a page of DoWaba in a new tab. The tab must open in the moment of the click, a browser blocks it
     * later. The address comes from the server and is filled in when it is there.
     */
    function openPage(pressed, action, fields, done) {
      if (busy) return;
      let tab = null;
      let used = false;
      try { tab = window.open('about:blank', '_blank'); } catch (error) { /* blocked */ }
      try { tab.document.body.textContent = t.loading; } catch (error) { /* only a nicety */ }
      run(pressed, action, fields, (answer) => {
        const url = safeUrl(answer.url);
        pressed.parentNode.querySelectorAll('.dowaba-open').forEach((node) => node.remove());
        if (tab && !tab.closed && url) {
          tab.opener = null;
          tab.location.href = url;
          used = true;
        } else if (url) {
          const again = el('span', { class: 'dowaba-open' }, link(t.open_page, url));
          pressed.after(again);
          again.firstChild.focus();
        }
        if (done) done();
      }).then(() => { if (tab && !used) tab.close(); });
    }

    // ---------------------------------------------------------------- stage "start"

    function startCard(name) {
      const problem = { local: t.problem_local, http: t.problem_http }[config.problem] || (config.owner ? '' : t.owner_only);
      const [shopName, ...details] = config.shop.filter(Boolean);
      const wait = el('p', { class: 'dowaba-muted', role: 'status' });
      const start = button(t.start_button, async (pressed) => {
        if (config.replaces_key && !window.confirm(t.replace_connection)) return;
        wait.textContent = t.start_wait;
        await run(pressed, 'register');
        wait.textContent = '';
      }, 'primary');
      start.disabled = Boolean(problem);

      return [
        title(name, t.start_title),
        el('p', {}, t.start_intro),
        config.old_address && el('p', { class: 'dowaba-warning' }, fill(t.start_moved, { address: config.old_address })),
        subtitle(t.start_sent_title),
        el('ul', {},
          el('li', {}, t.start_sent_shop, el('div', { class: 'dowaba-values' }, el('strong', {}, shopName), details.map((one) => [el('br'), one]))),
          el('li', {}, t.start_sent_email),
          el('li', {}, t.start_sent_chat)),
        muted(t.start_sent_nothing),
        subtitle(t.start_cost_title),
        el('p', {}, t.start_cost, ' ', link(t.prices, config.links.prices)),
        config.closed && el('p', { class: 'dowaba-warning' }, t.shop_closed),
        problem && el('p', { class: 'dowaba-warning' }, problem),
        row(start),
        wait,
        muted(link(t.support, config.links.support)),
      ];
    }

    const loadingCard = (name) => [title(name, t.loading)];
    const ownerCard = (name) => [title(name, t.setup_title), el('p', {}, t.owner_only)];
    const failedCard = (name) => [title(name, 'DoWaba'), row(button(t.retry, (pressed) => run(pressed, 'state'), 'primary'))];

    // ---------------------------------------------------------------- stages "setup", "code" and "link"

    function setupCard(name) {
      const links = state.links || {};
      const known = state.returning && !newAccount; // accepted everything the first time
      const email = el('input', { type: 'email', id: 'dowaba-email', required: true, autocomplete: 'email', maxlength: '190', value: (sent && sent.email) || config.email });
      const terms = checkbox('terms', t.terms, true);
      const transfer = checkbox('transfer', t.transfer, true);
      const ai = checkbox('ai', t.ai_label);
      const submit = el('button', { type: 'submit', class: 'dowaba-button dowaba-primary' }, t.send_code);

      return [
        title(name, t.setup_title),
        el('p', {}, known ? t.setup_returning : t.setup_intro),
        el('form', {
          onsubmit: (event) => {
            event.preventDefault();
            sent = { email: email.value.trim(), terms: terms.input.checked, yurtdisi: transfer.input.checked, ai_data: ai.input.checked, privacy_notice: !known };
            run(submit, 'start', sent);
          },
        },
        el('label', { for: 'dowaba-email' }, t.email_label), email,
        !known && [
          terms.node,
          transfer.node,
          el('p', { class: 'dowaba-links' }, t.read, ' ', link(t.link_terms, links.terms), ' ', link(t.link_transfer, links.transfer), ' ', link(t.link_privacy, links.privacy)),
          muted(t.privacy_line),
          el('fieldset', {}, el('legend', {}, t.ai_title), el('p', {}, t.ai_info), ai.node, muted(t.ai_off)),
        ],
        row(submit)),
      ];
    }

    /**
     * Field for the 6 digits, used for the account and for a new browser.
     * code: {email, expires_at, resend_at}
     */
    function codeForm(id, code, action, again) {
      const input = el('input', { type: 'text', id: 'dowaba-' + id, class: 'dowaba-code', required: true, inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '20' });
      const submit = el('button', { type: 'submit', class: 'dowaba-button dowaba-primary' }, t.code_confirm);
      const time = new Date(code.expires_at).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' });
      const resend = button(t.code_again, again);
      const wait = muted('');

      // The clock of the computer can be wrong, so never wait longer than the 60 seconds of DoWaba.
      const readyAt = Date.now() + Math.min(60000, Math.max(0, new Date(code.resend_at) - Date.now()));
      const count = () => {
        const seconds = Math.ceil((readyAt - Date.now()) / 1000);
        resend.hidden = seconds > 0;
        wait.textContent = seconds > 0 ? fill(t.code_wait, { seconds }) : '';
        if (seconds > 0) setTimeout(count, 1000);
      };
      count();

      return [
        el('p', {}, fill(t.code_sent, { email: code.email, time })),
        el('form', {
          onsubmit: (event) => {
            event.preventDefault();
            run(submit, action, { code: input.value.replace(/\D/g, '') }).then(() => { if (input.isConnected) input.select(); });
          },
        }, el('label', { for: 'dowaba-' + id }, t.code_label), row(input, submit)),
        muted(t.code_spam),
        row(resend, wait),
      ];
    }

    function codeCard(name) {
      // After a reload of the page the address is gone, so the form comes back first.
      const again = (pressed) => (sent ? run(pressed, 'start', sent) : run(pressed, 'cancel'));
      return [title(name, t.code_title), codeForm('code', state.code, 'verify', again), otherEmail()];
    }

    function linkCard(name) {
      return [
        title(name, t.link_title),
        el('p', {}, fill(t.link_text, { email: state.link.email })),
        row(link(t.link_open, state.link.url, 'primary')),
        muted(t.link_wait),
        otherEmail(),
      ];
    }

    const otherEmail = () => row(button(t.other_email, (pressed) => run(pressed, 'cancel', {}, (answer) => { sent = null; accept(answer); }), 'plain'));

    // ---------------------------------------------------------------- stage "ready"

    function readyCards(s) {
      const assistant = s.assistant || {};
      const channels = s.channels || {};
      const connected = ['whatsapp', 'instagram'].some((one) => channels[one] && channels[one].connected);
      const gate = isStore() && !s.manager && ['manager', [s.manager_code, s.account], managerCard];
      const consent = assistant.needs_consent;
      return [
        ['assistant', [assistant, connected, s.manager, s.account], () => assistantCard(assistant, connected)],
        consent && gate,
        !consent && ['try', [assistant.sample_product], (name) => tryCard(name, assistant.sample_product)],
        !consent && gate,
        ['channels', [channels, s.manager, s.account, s.links], () => channelsCard(channels)],
        (s.credit || (isStore() && s.manager)) && ['credit', [s.manager, s.account, s.links], creditCard],
        ['account', [s.account, s.manager, s.links], accountCard],
      ];
    }

    const isStore = () => Boolean(state && state.account && state.account.kind === 'store');

    /** An account that existed before ("linked") is changed only in the DoWaba panel, where its owner signs in. */
    function panelButton(text, target, url, kind) {
      if (!isStore()) return link(text, url, kind || 'secondary');
      return state.manager && button(text, (pressed) => openPage(pressed, 'panel-login', { target }), kind);
    }

    const inPanel = () => !isStore() && [muted(t.errors.manage_in_panel), row(panelButton(t.panel_open, 'home', (state.links && state.links.panel) || config.links.panel))];

    function assistantCard(assistant, connected) {
      const name = 'assistant';
      if (assistant.needs_consent) {
        return [
          title(name, t.consent_title),
          el('p', {}, t.ai_info, ' ', state.links && link(t.link_privacy, state.links.privacy)),
          isStore() && state.manager && row(button(t.consent_allow, (pressed) => run(pressed, 'ai-consent'), 'primary')),
          inPanel(),
        ];
      }
      const [word, kind, text] = !assistant.enabled ? [t.assistant_off, 'off', t.assistant_off_text]
        : assistant.stopped ? [t.assistant_stopped, 'bad', t.credit_empty]
          : [t.assistant_on, 'good', connected ? t.assistant_on_text : t.assistant_no_channel];
      return [
        title(name, t.assistant_title, badge(word, kind)),
        el('p', {}, text),
        isStore() && row(button(assistant.enabled ? t.assistant_turn_off : t.assistant_turn_on, (pressed) => run(pressed, 'assistant', { enabled: !assistant.enabled }), assistant.enabled ? '' : 'primary')),
      ];
    }

    function managerCard(name) {
      const request = (pressed) => run(pressed, 'manager-code');
      return [
        title(name, t.manager_title),
        el('p', {}, fill(t.manager_text, { email: (state.account && state.account.email) || '' })),
        state.manager_code ? codeForm('manager-code', state.manager_code, 'manager-verify', request) : row(button(t.send_code, request, 'primary')),
      ];
    }

    function tryCard(name, product) {
      const log = el('div', { class: 'dowaba-chat', role: 'log', 'aria-label': t.try_title, tabindex: '0', hidden: true });
      const input = el('input', { type: 'text', id: 'dowaba-question', maxlength: '500', required: true, autocomplete: 'off' });
      const submit = el('button', { type: 'submit', class: 'dowaba-button dowaba-primary' }, t.try_send);
      const left = muted('');

      const say = (who, kind, ...content) => {
        const message = el('div', { class: 'dowaba-message dowaba-' + kind }, el('span', { class: 'dowaba-hidden' }, who + ': '), ...content);
        log.hidden = false;
        log.append(message);
        log.scrollTop = log.scrollHeight;
        return message;
      };
      const image = (url) => safeUrl(url) && el('img', { src: safeUrl(url), alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' });

      const ask = (question) => {
        if (busy || !question.trim()) return;
        const mine = say(t.try_you, 'mine', question);
        const waiting = say(t.assistant_title, 'theirs', t.try_waiting);
        input.value = '';
        let answered = false;
        run(submit, 'test', { message: question, conversation_id: conversation }, (answer) => {
          answered = true;
          conversation = answer.conversation_id;
          waiting.remove();
          say(t.assistant_title, 'theirs', rich(answer.reply || ''), (answer.images || []).map(image));
          if (typeof answer.remaining === 'number') left.textContent = fill(t.try_left, { count: answer.remaining });
          refresh(); // the answer used credit
        }).then(() => {
          if (answered) return;
          mine.remove();
          waiting.remove();
          log.hidden = !log.children.length;
          input.value = question;
        });
      };

      const examples = [product && fill(t.try_product, { product }), t.try_recommend, t.try_order].filter(Boolean);
      return [
        title(name, t.try_title),
        muted(t.try_note),
        row(examples.map((question) => button(question, () => ask(question), 'example'))),
        log,
        el('form', { onsubmit: (event) => { event.preventDefault(); ask(input.value); } },
          el('label', { for: 'dowaba-question' }, t.try_label), row(input, submit)),
        left,
      ];
    }

    function channelsCard(channels) {
      const remaining = ['whatsapp', 'instagram'].some((id) => !channels[id] || !channels[id].connected);
      const documents = (remaining && isStore() && state.manager && channels.documents) || [];
      const boxes = documents.map((document) => checkbox('document-' + document.slug, fill(t.channels_accept, { title: document.title })));
      const info = el('p', { class: 'dowaba-muted', role: 'status' }, opened ? t.channels_opened : '');

      const connect = (channel) => (pressed) => {
        const open = boxes.find((box) => !box.input.checked);
        if (open) {
          showNotice({ card: 'channels', code: 'documents_required' });
          open.input.focus();
          return;
        }
        const accepted = {};
        documents.forEach((document) => { accepted[document.slug] = document.sha256; });
        openPage(pressed, 'channel-link', { channel, documents: accepted }, () => {
          opened = true;
          lastRefresh = 0;
          info.textContent = t.channels_opened;
        });
      };
      const channel = (id, label, text, hint) => {
        const one = channels[id] || {};
        return el('div', { class: 'dowaba-channel' },
          subtitle(label, ' ', badge(one.connected ? t.channels_connected : t.channels_not_connected, one.connected ? 'good' : 'off')),
          one.connected && one.label && el('p', {}, one.label),
          !one.connected && hint && muted(hint),
          !one.connected && isStore() && state.manager && row(button(text, connect(id), 'primary')));
      };

      return [
        title('channels', t.channels_title),
        el('p', {}, t.channels_intro),
        documents.length > 0 && el('div', { class: 'dowaba-documents' }, el('p', {}, t.channels_documents),
          documents.map((document, i) => el('div', {}, boxes[i].node, link(t.channels_read, document.url)))),
        channel('whatsapp', 'WhatsApp', t.channels_whatsapp),
        channel('instagram', 'Instagram', t.channels_instagram, t.channels_instagram_hint),
        inPanel(),
        info,
      ];
    }

    function updateBalance(credit) {
      const box = root.querySelector('.dowaba-credit-summary');
      if (!box) return;
      let balance = credit.balance;
      try { balance = new Intl.NumberFormat(locale, { style: 'currency', currency: credit.currency }).format(balance); } catch (error) { /* plain number */ }
      box.replaceChildren(el('p', { class: 'dowaba-balance' }, balance));
      if (credit.own_key) box.append(muted(t.credit_own_key));
      if (typeof credit.replies === 'number') box.append(el('p', {}, fill(t.credit_replies, { count: credit.replies.toLocaleString(locale) })));
      if (credit.low && !credit.own_key) box.append(el('p', { class: 'dowaba-warning' }, credit.balance > 0 ? t.credit_low : t.credit_empty));
    }

    function creditCard() {
      const links = state.links || {};
      const buy = el('div', { class: 'dowaba-purchase' });
      if (isStore() && state.manager) purchaseButton(buy);
      return [
        title('credit', t.credit_title),
        el('div', { class: 'dowaba-credit-summary' }),
        buy,
        row(panelButton(isStore() ? t.credit_panel_link : t.credit_add, 'credit', links.credit, 'plain')),
        !isStore() && muted(t.credit_where),
        muted(link(t.prices, links.prices || config.links.prices)),
      ];
    }

    function purchaseButton(box, message) {
      const buy = button(t.buy_credit, (pressed) => run(pressed, 'credit-catalog', {}, (catalog) => {
        if (catalog.credit) updateBalance(catalog.credit);
        const options = [['TRY', 'paytr'], ['USD', 'stripe']].filter(([currency, provider]) => {
          const estimate = catalog.estimators && catalog.estimators[currency];
          return catalog.providers && catalog.providers[provider] === true && estimate && estimate.currency === currency
            && Number.isSafeInteger(estimate.min) && estimate.min > 0 && Number.isSafeInteger(estimate.max) && estimate.max >= estimate.min;
        });
        if (!options.length) return purchaseButton(box, t.credit_unavailable);
        const selected = options.find(([code]) => code === catalog.default_currency) || options[0];
        amountForm(box, catalog, options, selected);
      }), 'primary');
      box.replaceChildren(row(buy));
      if (message) box.prepend(el('p', { role: 'status', class: message === t.credit_paid ? 'dowaba-paid' : 'dowaba-warning' }, message));
    }

    function amountForm(box, catalog, options, selected) {
      const [currency, provider] = selected;
      const estimate = catalog.estimators[currency];
      const { min, max } = estimate;
      const money = (value) => new Intl.NumberFormat(locale, { style: 'currency', currency, maximumFractionDigits: 0 }).format(value);
      const range = fill(t.credit_range, { min: money(min), max: money(max) });
      const input = el('input', { id: 'dowaba-amount', type: 'number', required: true, inputmode: 'numeric', min, max, step: 1, 'aria-describedby': 'dowaba-range' });
      const result = el('p', { role: 'status', class: 'dowaba-estimate' });
      const submit = el('button', { type: 'submit', class: 'dowaba-button dowaba-primary' }, provider === 'paytr' ? t.credit_pay_paytr : t.credit_pay_stripe);
      const valid = (value) => Number.isSafeInteger(value) && value >= min && value <= max;
      const amounts = (estimate.quick_amounts || []).filter(valid);
      const rates = (estimate.models || []).filter(Boolean).map((model) => Number(model.replies_per_unit) || estimate.credit_per_unit / model.credit_per_reply)
        .filter((value) => Number.isFinite(value) && value > 0);
      const quick = amounts.map((amount) => button(money(amount), () => { input.value = amount; calculate(); }, 'quick'));
      function calculate() {
        const amount = input.valueAsNumber;
        quick.forEach((node, index) => node.setAttribute('aria-pressed', String(amounts[index] === amount)));
        submit.disabled = !valid(amount);
        result.textContent = '';
        if (submit.disabled || !rates.length) return;
        const counts = [Math.floor(amount * Math.min(...rates)), Math.floor(amount * Math.max(...rates))];
        const count = [...new Set(counts)].map((n) => n.toLocaleString(locale)).join('–');
        result.textContent = fill(t.credit_est_replies, { count });
      }
      input.addEventListener('input', calculate);
      input.value = amounts[0] || min;
      calculate();
      const currencies = options.map((option) => {
        const node = button(option[0], () => amountForm(box, catalog, options, option), 'currency');
        node.setAttribute('aria-pressed', String(option === selected));
        return node;
      });
      const form = el('form', {
        onsubmit: (event) => {
          event.preventDefault();
          if (!busy && !payment && valid(input.valueAsNumber)) checkout(box, submit, provider, input.valueAsNumber);
        },
      }, subtitle(t.credit_amount), options.length > 1 && row(currencies), row(quick),
      el('label', { for: input.id }, fill(t.credit_custom, { currency })), input, el('p', { class: 'dowaba-muted', id: 'dowaba-range' }, range),
      result, row(submit, button(t.credit_cancel, () => purchaseButton(box), 'plain')));
      box.replaceChildren(form);
      input.focus({ preventScroll: true });
      box.scrollIntoView({ block: 'nearest' });
    }

    function checkout(box, pressed, provider, amount) {
      const paytr = provider === 'paytr';
      const field = paytr ? 'amount_try' : 'amount_usd';
      let tab = null;
      if (!paytr) {
        try {
          tab = window.open('about:blank', '_blank');
          if (tab) { tab.opener = null; tab.document.body.textContent = t.loading; }
        } catch (error) { /* The fallback link stays available. */ }
      }
      run(pressed, 'credit-checkout', { provider, [field]: amount }, (answer) => {
        const url = paymentUrl(provider, answer);
        if (!url || answer.provider !== provider || !/^[a-zA-Z0-9_-]{1,128}$/.test(String(answer.order_id || ''))
            || Number(answer[field]) !== amount) {
          showNotice({ card: 'credit', code: 'payment_url' });
          return;
        }
        const status = el('p', { role: 'status' }, t.credit_waiting);
        const cancel = button(t.credit_cancel, () => { stopPayment(); purchaseButton(box); }, 'plain');
        const frame = paytr && el('iframe', {
          title: t.credit_pay_paytr, src: url, referrerpolicy: 'no-referrer',
          sandbox: 'allow-scripts allow-forms allow-same-origin allow-top-navigation-by-user-activation',
        });
        payment = { box, frame, status, provider, order_id: answer.order_id, timer: setInterval(checkPayment, paytr ? 3000 : 4000) };
        box.replaceChildren(status, row(link(t.credit_open_new_tab, url), cancel));
        if (frame) box.append(frame);
        status.scrollIntoView({ block: 'nearest' });
        if (tab && !tab.closed) { tab.location.replace(url); tab = null; }
      }).finally(() => { if (tab && !tab.closed) tab.close(); });
    }

    function stopPayment() {
      if (payment) clearInterval(payment.timer);
      payment = null;
    }

    // A message or tab change only triggers a lookup. Only our server can confirm this exact order.
    async function checkPayment() {
      const order = payment;
      if (!order || order.checking || busy) return;
      order.checking = true;
      const answer = await send('credit-status', { provider: order.provider, order_id: order.order_id });
      if (order !== payment) return;
      order.checking = false;
      if (['unknown_install', 'manager_required', 'not_available', 'signed_out', 'not_found', 'forbidden', 'credit_not_available'].includes(answer.error)) {
        stopPayment();
        purchaseButton(order.box);
        fail(answer.error === 'not_found' ? { error: 'invalid_order' } : answer, 'credit');
        return;
      }
      if (answer.provider !== order.provider || String(answer.order_id) !== String(order.order_id)
          || !['pending', 'paid', 'failed', 'expired'].includes(answer.status)) {
        order.status.textContent = t.credit_checking;
        return;
      }
      if (answer.status === 'pending') return;
      stopPayment();
      if (answer.credit) updateBalance(answer.credit);
      purchaseButton(order.box, answer.status === 'paid' ? t.credit_paid : t.credit_failed);
      refresh();
    }

    window.addEventListener('message', (event) => {
      if (payment && payment.frame && event.source === payment.frame.contentWindow && event.origin === 'https://dowaba.com'
          && event.data && event.data.type === 'dowaba_payment_done' && ['ok', 'fail'].includes(event.data.status)) checkPayment();
    });

    function accountCard(name) {
      const account = state.account || {};
      const links = state.links || {};
      return [
        title(name, t.account_title),
        el('p', {}, el('strong', {}, account.business || ''), [state.shop && state.shop.url, account.email].filter(Boolean).map((one) => [el('br'), one])),
        el('p', {}, isStore() ? t.account_text : fill(t.account_linked, { business: account.business || '' })),
        row(panelButton(t.panel_open, 'home', links.panel || config.links.panel)),
        muted(link(t.support, links.support || config.links.support)),
      ];
    }

    // ---------------------------------------------------------------- waiting and coming back

    const visible = () => document.visibilityState === 'visible';
    const comeBack = () => {
      if (!visible()) return;
      if (payment) checkPayment();
      else if (opened || stage() === 'link' || Date.now() - lastRefresh > FOCUS_PAUSE) {
        opened = false;
        refresh();
      }
    };
    window.addEventListener('focus', comeBack);
    document.addEventListener('visibilitychange', comeBack);
    setInterval(() => {
      const every = { code: CODE_POLL, link: LINK_POLL }[stage()];
      if (every && visible() && Date.now() - lastRefresh >= every) refresh();
    }, 1000);

    draw();
    clearBar();
    window.addEventListener('load', clearBar);
    window.addEventListener('resize', clearBar);
    refresh();
  }

  function start() {
    const root = document.getElementById('dowaba-screen');
    if (root) begin(root);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
