/*
 * Runs the code of a reading screen, inside a sandboxed frame of the app (src/components/Screen/ScreenFrame.tsx).
 * What a screen can use is written for the AI in src/Infrastructure/AI/OllamaScreenWriter.php: change both together.
 */
(() => {
  const host = window.parent;
  // Outside the sandbox this page would share the session of the app. Then it runs nothing.
  if (host === window || window.origin !== 'null') return;

  // The policy of this page blocks every request, except these direct connections.
  for (const name of ['RTCPeerConnection', 'webkitRTCPeerConnection', 'WebTransport']) {
    Reflect.deleteProperty(window, name);
  }

  const root = document.getElementById('screen');
  const send = (message) => host.postMessage(message, '*');
  let isStarted = false;

  const flat = (children) =>
    children.flat(Infinity).filter((child) => child != null && typeof child !== 'boolean');

  function el(tag, props, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(props ?? {})) {
      if (value == null || value === false) continue;
      if (typeof value === 'function') {
        element.addEventListener(name.replace(/^on/i, '').toLowerCase(), value);
      } else if (name === 'class' || name === 'className') {
        element.className = value;
      } else if (name === 'style') {
        if (typeof value === 'string') element.style.cssText = value;
        else Object.assign(element.style, value);
      } else if (name !== 'value' && name !== 'checked') {
        element.setAttribute(name, value === true ? '' : value);
      }
    }
    element.append(...flat(children));
    // After the children: a list needs its options to get a value.
    if (props?.value != null) element.value = props.value;
    if (props?.checked != null) element.checked = Boolean(props.checked);

    return element;
  }

  const isVisible = ({ title }) => root.textContent.includes(title);

  const link = (article) => el('a', { href: article.url }, article.title);

  function groupBy(list, getKey) {
    const groups = new Map();
    for (const item of list) {
      const key = getKey(item);
      if (groups.has(key)) groups.get(key).push(item);
      else groups.set(key, [item]);
    }

    return [...groups].map(([key, items]) => ({ key, items }));
  }

  /** Each update makes new elements: the cursor goes back to where it was. */
  function keepFocus(change) {
    const active = document.activeElement;
    const isInside = active !== document.body && root.contains(active);
    const sameTag = () => [...root.querySelectorAll(active.localName)];
    const index = isInside ? sameTag().indexOf(active) : -1;
    const cursor = isInside && typeof active.selectionStart === 'number' ? active.selectionStart : null;
    change();
    if (index === -1) return;

    const next = sameTag()[index];
    next?.focus({ preventScroll: true });
    if (cursor !== null) next?.setSelectionRange?.(cursor, cursor);
  }

  function start({ code, articles, state: saved, locale }) {
    document.documentElement.lang = locale;
    // On a first visit nothing is filtered yet: a screen without any article is a mistake.
    const isNew = Object.keys(saved).length === 0;
    const view = new Function('{ articles, state, update, el, link, groupBy, openMail }', code);
    const openMail = (mail) => send({ type: 'mail', mail });
    let state = saved;
    let isDrawing = false;

    function draw() {
      isDrawing = true;
      try {
        const elements = flat([
          view({ articles: structuredClone(articles), state, update, el, link, groupBy, openMail }),
        ]);
        keepFocus(() => root.replaceChildren(...elements));
      } finally {
        isDrawing = false;
      }
    }

    function report() {
      const missing = articles.filter((article) => !isVisible(article)).map(({ title }) => title);
      send({ type: 'shown', height: Math.ceil(root.getBoundingClientRect().height), missing });
    }

    function update(change) {
      if (isDrawing) throw new Error('update() was called while drawing. Call it only from an event.');
      state = { ...state, ...change };
      draw();
      send({ type: 'state', state });
      report();
    }

    try {
      draw();
    } catch (error) {
      if (Object.keys(state).length === 0) throw error;
      // What was kept on this device may come from an older version of the screen.
      state = {};
      draw();
    }
    if (articles.length > 0 && !root.textContent.trim()) throw new Error('The screen is empty.');
    if (isNew && articles.length > 0 && !articles.some(isVisible)) {
      throw new Error('No article shows while state is {}. Show all the articles, and add what they ask above.');
    }

    document.fonts.ready.then(report);
    new ResizeObserver(report).observe(root);
  }

  const fail = (error) => send({ type: 'failed', error: String(error?.message ?? error).slice(0, 300) });
  window.addEventListener('error', (event) => {
    // The browser says this when a size changes twice in a row. Nothing is broken.
    if (!event.message.startsWith('ResizeObserver')) fail(event.error ?? event.message);
  });
  window.addEventListener('unhandledrejection', (event) => fail(event.reason));

  document.addEventListener('click', (event) => {
    const anchor = event.target instanceof Element && event.target.closest('a[href]');
    if (!anchor) return;
    event.preventDefault();
    send({ type: 'open', url: anchor.getAttribute('href') });
  });

  window.addEventListener('message', ({ source, data }) => {
    if (source !== host || isStarted) return;
    isStarted = true;
    try {
      start(data);
    } catch (error) {
      fail(error);
    }
  });

  send({ type: 'ready' });
})();
