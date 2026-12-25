/*
 * Shows a reading screen written by an AI, inside a sandboxed frame of the app (src/components/Screen/ScreenFrame.tsx).
 * What a screen can use is written for the AI in src/Infrastructure/AI/OllamaScreenWriter.php: change both together.
 *
 * The code runs in a worker, so it cannot touch any page. It only describes elements, which this script checks
 * and draws. A screen that never answers is stopped.
 */
(() => {
  const host = window.parent;
  // Outside the sandbox this page would share the session of the app. Then it runs nothing.
  if (host === window || window.origin !== 'null') return;

  const MAX_ANSWER_TIME = 4000;
  const MAX_ELEMENTS = 20000;
  const MAX_TEXT_LENGTH = 1000000;
  const MAX_STYLE_LENGTH = 2000;
  const MAX_DRAWS_PER_SECOND = 60;
  const MAX_STATE_LENGTH = 100000;
  const TAGS = new Set(
    (
      'a abbr article aside b blockquote br button caption code dd del details div dl dt em fieldset figcaption figure ' +
      'footer h1 h2 h3 h4 h5 h6 header hr i input ins label legend li main mark meter nav ol optgroup option p pre ' +
      'progress s section select small span strong sub summary sup table tbody td textarea tfoot th thead time tr u ul'
    ).split(' ')
  );
  const ATTRIBUTES =
    /^(?:aria-[a-z]+|class|cols|colspan|datetime|disabled|for|high|href|id|label|low|max|maxlength|min|multiple|name|open|optimum|placeholder|role|rows|rowspan|scope|selected|step|style|tabindex|title|type)$/;

  /** Runs in the worker, next to the code of the AI. It uses nothing from outside. */
  function runScreen(view) {
    const MAX_KEPT_DRAWS = 20;
    const isElement = (value) => value !== null && typeof value === 'object' && 'tag' in value;
    const flat = (children) =>
      children
        .flat(Infinity)
        .filter((child) => child != null && typeof child !== 'boolean')
        .map((child) => (isElement(child) ? child : String(child)));
    let articles = [];
    let state = {};
    let isDrawing = false;
    let nextHandler = 0;
    // The page may still show an older drawing: its handlers stay for a while.
    const draws = [];

    function el(tag, props, ...children) {
      const isProps = props !== null && typeof props === 'object' && !Array.isArray(props) && !isElement(props);
      const element = { tag: String(tag).toLowerCase(), props: {}, on: {}, children: flat(isProps ? children : [props, ...children]) };
      for (const [name, value] of Object.entries(isProps ? props : {})) {
        if (value == null) continue;
        if (typeof value === 'function') {
          draws.at(-1)?.set(++nextHandler, value);
          element.on[name.replace(/^on/i, '').toLowerCase()] = nextHandler;
        } else if (name === 'style' && typeof value === 'object') {
          element.props.style = Object.entries(value)
            .map(([key, part]) => `${key.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}:${part}`)
            .join(';');
        } else {
          const attribute = { classname: 'class', htmlfor: 'for' }[name.toLowerCase()] ?? name.toLowerCase();
          element.props[attribute] = typeof value === 'boolean' ? value : String(value);
        }
      }

      return element;
    }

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

    const openMail = (mail) => postMessage({ type: 'mail', mail });

    function draw(event = 0) {
      draws.push(new Map());
      if (draws.length > MAX_KEPT_DRAWS) draws.shift();
      isDrawing = true;
      try {
        const elements = flat([
          view({ articles: structuredClone(articles), state, update, el, link, groupBy, openMail }),
        ]);
        postMessage({ type: 'draw', elements, state: JSON.stringify(state), event });
      } finally {
        isDrawing = false;
      }
    }

    let currentEvent = 0;
    function update(change) {
      if (isDrawing) throw new Error('update() was called while drawing. Call it only from an event.');
      state = { ...state, ...change };
      draw(currentEvent);
    }

    const fail = (error) => postMessage({ type: 'failed', error: String(error?.message ?? error) });
    addEventListener('unhandledrejection', (event) => fail(event.reason));
    addEventListener('message', ({ data }) => {
      try {
        if (data.type === 'start') {
          articles = data.articles;
          state = data.state;
          try {
            draw();
          } catch (error) {
            if (Object.keys(state).length === 0) throw error;
            // What was kept on this device may come from an older version of the screen.
            state = {};
            draw();
          }

          return;
        }
        currentEvent = data.event;
        const handler = draws.map((handlers) => handlers.get(data.handler)).find(Boolean);
        const nothing = () => undefined;
        handler?.({ ...data.details, currentTarget: data.details.target, preventDefault: nothing, stopPropagation: nothing });
        postMessage({ type: 'done', event: data.event });
      } catch (error) {
        fail(error);
      }
    });
  }

  const root = document.getElementById('screen');
  const send = (message) => host.postMessage(message, '*');
  /** What each element shows and does now. */
  const drawn = new WeakMap();
  let worker = null;
  let articles = [];
  let isShown = false;
  let isNew = false;
  let timer = 0;
  let lastEvent = 0;
  let recentDraws = [];

  /**
   * Finds the articles a reader can see. A closed <details> counts: a click opens it.
   * A link to one article does not count for another one whose title is part of its text.
   */
  function shownArticles() {
    const titles = new Map(articles.map(({ url, title }) => [url, title]));
    const linked = new Set();
    let text = '';
    const read = (parent) => {
      const isHidden = getComputedStyle(parent).visibility !== 'visible';
      for (const child of parent.childNodes) {
        if (child.nodeType === Node.TEXT_NODE) {
          if (!isHidden) text += child.data;
        } else if (getComputedStyle(child).display !== 'none') {
          const url = child.localName === 'a' ? child.getAttribute('href') : null;
          const isTitle = titles.has(url) && child.textContent.includes(titles.get(url));
          if (!isTitle) read(child);
          else {
            if (getComputedStyle(child).visibility === 'visible') linked.add(url);
            text += '\n';
          }
        }
      }
    };
    read(root);

    return new Set(articles.filter(({ url, title }) => linked.has(url) || text.includes(title)));
  }

  function fail(error) {
    clearTimeout(timer);
    worker?.terminate();
    worker = null;
    send({ type: 'failed', error: String(error).slice(0, 300) });
  }

  function waitForAnswer() {
    clearTimeout(timer);
    timer = setTimeout(() => fail('The code takes too long. It may never end.'), MAX_ANSWER_TIME);
  }

  function handleEvent(event) {
    const element = event.currentTarget;
    const handler = drawn.get(element)?.on[event.type];
    if (handler === undefined || !worker) return;
    if (event.type === 'submit') event.preventDefault();
    const { value, checked, name } = element;
    lastEvent += 1;
    worker.postMessage({
      type: 'event',
      event: lastEvent,
      handler,
      details: { type: event.type, key: event.key, target: { value, checked, name } },
    });
    waitForAnswer();
  }

  /** Changes an element in place, so the field in use keeps its cursor and what is being typed. */
  function applyProps(element, { tag, props, on }, isUpToDate) {
    const before = drawn.get(element) ?? { props: {}, on: {} };
    for (const name of Object.keys(before.props)) {
      if (!(name in props) && ATTRIBUTES.test(name)) element.removeAttribute(name);
    }
    for (const [name, value] of Object.entries(props)) {
      if (!ATTRIBUTES.test(name) || before.props[name] === value) continue;
      const isRefused =
        (name === 'href' && !articles.some(({ url }) => url === value)) ||
        (name === 'style' && String(value).length > MAX_STYLE_LENGTH);
      if (value === false || isRefused) element.removeAttribute(name);
      // The frame takes the height of its content: a height taken from the frame would grow without end.
      else if (name === 'style') element.style.cssText = String(value).replace(/([\d.]+)[dls]?vh\b/g, (_, size) => `${size * 8}px`);
      else element.setAttribute(name, value === true ? '' : value);
    }
    for (const type of Object.keys(on)) element.addEventListener(type, handleEvent);
    drawn.set(element, { props, on });

    // While a newer event is on its way, the field knows better than this drawing.
    if (!isUpToDate && element === document.activeElement) return;
    if (tag === 'input' && 'checked' in element) element.checked = Boolean(props.checked);
    const value = 'value' in props ? String(props.value) : null;
    if (value !== null && 'value' in element && element.value !== value) element.value = value;
  }

  const isSame = (node, tag, type) => node.localName === tag && drawn.get(node)?.props.type === type;

  /** Finds the element to reuse at this place. Elements added or removed above a field must not replace it. */
  function elementAt(parent, index, tag, type) {
    const current = parent.childNodes[index];
    if (current && isSame(current, tag, type)) return current;

    let next = current?.contains(document.activeElement) ? null : current?.nextSibling;
    while (next && !isSame(next, tag, type)) next = next.nextSibling;
    if (next) {
      while (parent.childNodes[index] !== next) parent.childNodes[index].remove();

      return next;
    }

    return parent.insertBefore(document.createElement(tag), current ?? null);
  }

  function patch(parent, children, isUpToDate) {
    children.forEach((child, index) => {
      const current = parent.childNodes[index];
      if (typeof child === 'string') {
        if (current?.nodeType === Node.TEXT_NODE) {
          if (current.data !== child) current.data = child;
        } else parent.insertBefore(document.createTextNode(child), current ?? null);

        return;
      }
      const tag = TAGS.has(child.tag) ? child.tag : 'div';
      const element = elementAt(parent, index, tag, child.props.type);
      const isText = tag === 'textarea';
      // The options of a list come before its value.
      if (!isText) patch(element, child.children, isUpToDate);
      const props = isText && !('value' in child.props) ? { ...child.props, value: child.children.join('') } : child.props;
      applyProps(element, { ...child, tag, props }, isUpToDate);
    });
    while (parent.childNodes.length > children.length) parent.lastChild.remove();
  }

  /** Stops at the limit: a few lines of code can describe a tree that takes hours to walk. */
  function isTooBig(elements) {
    let count = 0;
    let length = 0;
    const stack = [...elements];
    while (stack.length > 0) {
      const child = stack.pop();
      count += 1;
      if (typeof child === 'string') length += child.length;
      else {
        for (const value of Object.values(child.props)) length += String(value).length;
        if (child.children.length > MAX_ELEMENTS) return true;
        stack.push(...child.children);
      }
      if (count > MAX_ELEMENTS || length > MAX_TEXT_LENGTH) return true;
    }

    return false;
  }

  function report() {
    if (!isShown) return;
    const shown = shownArticles();
    const missing = articles.filter((article) => !shown.has(article)).map(({ title }) => title);
    send({ type: 'shown', height: Math.ceil(root.getBoundingClientRect().height), missing });
  }

  function draw({ elements, state, event }) {
    const now = Date.now();
    recentDraws = [...recentDraws.filter((time) => now - time < 1000), now];
    if (recentDraws.length > MAX_DRAWS_PER_SECOND) return fail('update() is called without end.');
    if (elements.length > MAX_ELEMENTS || isTooBig(elements)) return fail('The screen has too many elements.');
    patch(root, elements, event === lastEvent);

    if (!isShown) {
      if (!root.textContent.trim()) return fail('The screen is empty.');
      // On a first visit nothing is filtered yet: a screen without any article is a mistake.
      if (isNew && shownArticles().size === 0) {
        return fail('No article shows while state is {}. Show all the articles, and add what they ask above.');
      }
      isShown = true;
      new ResizeObserver(report).observe(root);
    } else if (String(state).length <= MAX_STATE_LENGTH) {
      send({ type: 'state', state });
    }
    report();
  }

  function start({ code, articles: list, state, locale }) {
    document.documentElement.lang = locale;
    articles = list;
    isNew = Object.keys(state).length === 0;
    const script = `(${runScreen})(function view({ articles, state, update, el, link, groupBy, openMail }) {\n${code}\n});`;
    worker = new Worker(URL.createObjectURL(new Blob([script], { type: 'text/javascript' })));
    worker.addEventListener('error', (event) => {
      event.preventDefault();
      fail(event.message ?? 'The code cannot be read.');
    });
    worker.addEventListener('message', ({ data }) => {
      if (!worker) return;
      if (data.type === 'failed') fail(data.error);
      if (data.type === 'draw') {
        if (!isShown) clearTimeout(timer);
        try {
          draw(data);
        } catch (error) {
          fail(error.message);
        }
      }
      if (data.type === 'done' && data.event === lastEvent) clearTimeout(timer);
      // Only a click in this screen opens an email: it must not leave by itself.
      if (data.type === 'mail' && navigator.userActivation?.isActive !== false) send({ type: 'mail', mail: data.mail });
    });
    worker.postMessage({ type: 'start', articles, state });
    waitForAnswer();
  }

  function openLink(event) {
    // The middle button too. The right one keeps its menu.
    if (event.button > 1) return;
    const anchor = event.target instanceof Element && event.target.closest('a[href]');
    if (!anchor) return;
    event.preventDefault();
    send({ type: 'open', url: anchor.getAttribute('href') });
  }
  document.addEventListener('click', openLink);
  document.addEventListener('auxclick', openLink);

  window.addEventListener('message', ({ source, data }) => {
    if (source === host && !worker) start(data);
  });

  send({ type: 'ready' });
})();
