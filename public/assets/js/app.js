/* AVEENO SKINCARE AI — front-end application
 * Vanilla JS single-page app served by PHP (`public/api.php`).
 */
(() => {
  'use strict';

  const app = document.getElementById('app');
  const toastRoot = document.getElementById('toast-root');
  const device = document.getElementById('device');

  // ---------------------------------------------------------------------------
  // Responsive app shell. The app is full-bleed on every device (no phone
  // mockup frame): phones use the compact mobile layout, while tablets, laptops
  // and desktops switch to a spacious full-viewport layout in styles.css.
  // ---------------------------------------------------------------------------
  if (device) device.style.removeProperty('--phone-scale');

  // ---------------------------------------------------------------------------
  // Language / i18n. Static UI copy is translated through a phrase dictionary
  // (English source -> id/es/fr) applied after each render; multi-line and
  // dynamic sentences use templates. Backend content is already localised.
  // ---------------------------------------------------------------------------
  const I18N = window.AVEENO_I18N || { languages: [{ code: 'en', label: 'English', native: 'English' }], locales: { en: 'en-US' }, templates: {}, ui: {} };
  const SUPPORTED_LANGS = ['en', 'id', 'es', 'fr'];
  const EN_TEMPLATES = {
    authTagline: "Science-Backed Care\nfor Your Skin",
    authSub: "AI Skincare Match\n& Routine Advisor",
    greeting: "Hello,\nBeautiful!",
    dashSub: "Let's find your perfect\nskincare solution together.",
    startAnalysisTitle: "Start Your\nSkin Analysis",
    startAnalysisSub: "Discover your skin condition\nwith AI technology",
    recsTitle: "Your Personalized\nRecommendations",
    resultCta: "View Personalized\nRecommendation",
    closingTitle: "Your Skin Journey\nStarts Here",
    closingText: "With Aveeno,\nfor healthier, more radiant skin.",
    analysisInstruction: "Take a clear photo of your face\nfor accurate analysis",
    compatSub: "Check if your chosen products\nwork well together",
    matchCount: "{n} of 15 products matched your profile · ",
    engineNote: "{engine} · Photo confidence {confidence}% · Cosmetic insights, not a medical diagnosis.",
    metaSensitivity: "Sensitivity: {v}",
    metaHydration: "Hydration: {v}",
    metaUneven: "Uneven tone: indicated",
    welcomeBack: "Welcome back, {name}!",
    welcomeNew: "Welcome to Aveeno Skincare AI, {name}!",
    notifScore: "Your skin health score is {score}% · {label}",
    notifMatches: "{n} Aveeno matches are ready",
    profileHistorySkin: "{skin} skin · {label}",
    profileHistoryDate: "{date} · {engine}",
    profileRoutineSummary: "{m} morning · {n} night steps",
    profileRoutineSaved: "Saved {date} · Midday: {midday}",
    engineLocal: "Local Vision AI",
    engineAI: "Vision AI",
    socialNotice: "Social sign-in with {provider} needs OAuth credentials in this build. Use your email below to continue securely.",
    noFilterProducts: "No {filter} products in this view",
  };
  let currentLang = 'en';

  function normalizeLang(code) {
    return SUPPORTED_LANGS.includes(code) ? code : 'en';
  }
  function setLanguage(code) {
    currentLang = normalizeLang(code);
    document.documentElement.lang = currentLang;
  }
  function dictFor(lang = currentLang) {
    return (I18N.ui && I18N.ui[lang]) || {};
  }
  function tExact(english) {
    if (currentLang === 'en') return english;
    const dict = dictFor();
    return Object.prototype.hasOwnProperty.call(dict, english) ? dict[english] : english;
  }
  function tf(key, vars = {}) {
    const overrides = (currentLang !== 'en' && I18N.templates && I18N.templates[currentLang]) || {};
    const tpl = Object.prototype.hasOwnProperty.call(overrides, key) ? overrides[key] : (EN_TEMPLATES[key] || key);
    return String(tpl).replace(/\{(\w+)\}/g, (m, k) => (vars[k] != null ? String(vars[k]) : m));
  }
  function tHtml(key, vars = {}) {
    return e(tf(key, vars)).replace(/\n/g, '<br>');
  }
  function translatePhrase(raw) {
    if (currentLang === 'en' || raw == null) return null;
    const text = String(raw);
    const m = text.match(/^(\s*)([\s\S]*?)(\s*)$/);
    const core = m ? m[2].replace(/\s+/g, ' ').trim() : '';
    if (!core) return null;
    const dict = dictFor();
    if (Object.prototype.hasOwnProperty.call(dict, core)) return m[1] + dict[core] + m[3];
    return null;
  }
  function applyDomI18n(root = app) {
    document.documentElement.lang = currentLang;
    if (currentLang === 'en' || !root) return;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode(node) {
        const parent = node.parentElement;
        if (!parent || parent.closest('script, style, .no-i18n')) return NodeFilter.FILTER_REJECT;
        return NodeFilter.FILTER_ACCEPT;
      },
    });
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach((node) => {
      const translated = translatePhrase(node.nodeValue);
      if (translated !== null) node.nodeValue = translated;
    });
    root.querySelectorAll('[placeholder],[aria-label],[title]').forEach((el) => {
      ['placeholder', 'aria-label', 'title'].forEach((attr) => {
        if (!el.hasAttribute(attr)) return;
        const val = el.getAttribute(attr);
        const translated = translatePhrase(val);
        if (translated !== null) el.setAttribute(attr, translated.trim());
      });
    });
  }

  // ---------------------------------------------------------------------------
  // Icons (inline, currentColor so the CSS palette controls every state)
  // ---------------------------------------------------------------------------
  const s = (body, extra = '') => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" ${extra}>${body}</svg>`;
  const ICONS = {
    arrowLeft: s('<path d="M19 12H5M11 6l-6 6 6 6"/>'),
    arrowRight: s('<path d="M5 12h14M13 6l6 6-6 6"/>'),
    chevronRight: s('<path d="m9 5 7 7-7 7"/>'),
    bell: s('<path d="M18 8.5a6 6 0 0 0-12 0c0 6.4-2.8 6.6-2.8 8.5h17.6c0-1.9-2.8-2.1-2.8-8.5Z"/><path d="M9.8 20.5a2.4 2.4 0 0 0 4.4 0"/>'),
    camera: s('<path d="M4 8.2h2.7l1.25-2.2h8.1l1.25 2.2H20A1.6 1.6 0 0 1 21.6 9.8v8.4A1.6 1.6 0 0 1 20 19.8H4a1.6 1.6 0 0 1-1.6-1.6V9.8A1.6 1.6 0 0 1 4 8.2Z" stroke-width="1.9"/><circle cx="12" cy="14" r="3.7" stroke-width="1.9"/>'),
    tube: s('<path d="M9 3h6v2.8l1.9 1.9v11.1A2.2 2.2 0 0 1 14.7 21H9.3a2.2 2.2 0 0 1-2.2-2.2V7.7L9 5.8V3Z"/><path d="M7.4 10.6h9.2M10.2 3h3.6M9.5 17.3h5"/>'),
    flask: s('<path d="M9.2 3h5.6M10.2 3v6.1l-4.9 8.1A2.3 2.3 0 0 0 7.3 21h9.4a2.3 2.3 0 0 0 2-3.8l-4.9-8.1V3"/><path d="M8.3 14.6h7.4"/><circle cx="10.8" cy="17.8" r=".7" fill="currentColor" stroke="none"/><circle cx="14.3" cy="16.8" r=".45" fill="currentColor" stroke="none"/>'),
    calendar: s('<rect x="3.2" y="5" width="17.6" height="15.8" rx="3.2"/><path d="M8 3v4M16 3v4M3.2 10h17.6"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 17.4h.01M12 17.4h.01"/>'),
    bulb: s('<path d="M9.2 18.2h5.6M10.2 21h3.6"/><path d="M8.3 14.3a6 6 0 1 1 7.4 0c-.8.7-1.2 1.6-1.3 2.5h-4.8c-.1-.9-.5-1.8-1.3-2.5Z"/><path d="M12 2.2v1.2M4.7 5l.9.9M19.3 5l-.9.9M2.5 11.2h1.3M20.2 11.2h1.3"/>'),
    home: s('<path d="M3.4 10.6 12 3.5l8.6 7.1"/><path d="M5.5 9.5V20h13V9.5"/><path d="M9.5 20v-5.4h5V20"/>'),
    bag: s('<path d="M5.4 8h13.2l1 12.3H4.4L5.4 8Z"/><path d="M9 9V7.1a3 3 0 0 1 6 0V9"/>'),
    user: s('<circle cx="12" cy="8" r="3.6"/><path d="M4.7 20.1c.8-3.7 3.7-5.6 7.3-5.6s6.5 1.9 7.3 5.6"/>'),
    check: s('<path d="m5 12.6 4.4 4.3L19 6.9" stroke-width="2.1"/>'),
    alert: s('<circle cx="12" cy="12" r="8.8"/><path d="M12 7.6v5.1M12 16.2v.25" stroke-width="2"/>'),
    x: s('<path d="M6 6l12 12M18 6 6 18" stroke-width="1.9"/>'),
    lock: s('<rect x="5" y="10" width="14" height="10" rx="2.8"/><path d="M8.4 10V7.6a3.6 3.6 0 0 1 7.2 0V10"/><path d="M12 14v2.3"/>'),
    upload: s('<path d="M12 16.2V4.5M7.5 8.6 12 4.2l4.5 4.4"/><path d="M4.6 15.4v2.9A1.7 1.7 0 0 0 6.3 20h11.4a1.7 1.7 0 0 0 1.7-1.7v-2.9"/>'),
    trash: s('<path d="M4 7h16M9.5 7V4.8h5V7M6.4 7l.8 12.3h9.6L17.6 7M10 11v5M14 11v5"/>'),
    edit: s('<path d="M4 20h4.2L19 9.2a2.2 2.2 0 0 0-3.1-3.1L5 16.9V20Z"/><path d="m14.4 7.4 3.1 3.1"/>'),
    eye: s('<path d="M2.5 12s3.5-6.2 9.5-6.2S21.5 12 21.5 12s-3.5 6.2-9.5 6.2S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.9"/>'),
    eyeOff: s('<path d="m4 4 16 16"/><path d="M9.9 5.9c.7-.1 1.4-.2 2.1-.2 6 0 9.5 6.2 9.5 6.2a17 17 0 0 1-3.2 3.8M6.1 7.4A16.6 16.6 0 0 0 2.5 12s3.5 6.2 9.5 6.2c1.1 0 2.1-.2 3-.5"/><path d="M9.9 9.9a2.9 2.9 0 0 0 4.1 4.1"/>'),
    logout: s('<path d="M10 4H6.5A1.6 1.6 0 0 0 5 5.6v12.8A1.6 1.6 0 0 0 6.6 20H10"/><path d="m14 8 4 4-4 4M18 12H9"/>'),
    sparkles: s('<path d="m12 3 1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6L12 3ZM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15ZM5 14l.7 1.8 1.8.7-1.8.7L5 19l-.7-1.8L2.5 16.5l1.8-.7L5 14Z" fill="currentColor" stroke="none"/>'),
    heart: s('<path d="M12 20.5S3.5 15.4 3.5 9.3A4.8 4.8 0 0 1 12 6.4a4.8 4.8 0 0 1 8.5 2.9c0 6.1-8.5 11.2-8.5 11.2Z" stroke-width="1.45"/>'),
    leaf: s('<path d="M5 19c0-8.2 4.7-13.1 15-13.1 0 9.6-5 14.1-11.5 14.1C6.7 20 5 19.6 5 19Z"/><path d="M5 19c3.2-4.7 6.9-7.9 11.2-10.2"/>'),
    refresh: s('<path d="M20 11a8 8 0 0 0-14.7-3.8L4 9M4 4v5h5M4 13a8 8 0 0 0 14.7 3.8L20 15M20 20v-5h-5"/>'),
    info: s('<circle cx="12" cy="12" r="8.8"/><path d="M12 11v5M12 7.7v.2" stroke-width="1.9"/>'),
    globe: s('<circle cx="12" cy="12" r="8.7"/><path d="M3.5 12h17M12 3.3c2.3 2.4 3.5 5.3 3.5 8.7s-1.2 6.3-3.5 8.7c-2.3-2.4-3.5-5.3-3.5-8.7s1.2-6.3 3.5-8.7Z"/>'),
    clock: s('<circle cx="12" cy="12" r="8.7"/><path d="M12 7.4V12l3 1.8"/>'),
    shield: s('<path d="M12 3 5.2 6v5c0 4.5 2.8 7.8 6.8 10 4-2.2 6.8-5.5 6.8-10V6L12 3Z"/><path d="m8.8 12 2.2 2.2 4.2-4.5"/>'),
    star: s('<path d="m12 2.6 2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.6 9.4l6.5-.9L12 2.6Z" fill="currentColor" stroke="none"/>'),
    heartFill: s('<path d="M12 20.5S3.5 15.4 3.5 9.3A4.8 4.8 0 0 1 12 6.4a4.8 4.8 0 0 1 8.5 2.9c0 6.1-8.5 11.2-8.5 11.2Z" fill="currentColor" stroke="none"/>'),
    sun: `<svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="7.2" fill="#f0b246"/><circle cx="14" cy="14" r="3.2" fill="#ffd77e" opacity=".85"/><g stroke="#e3a13a" stroke-width="2.2" stroke-linecap="round"><path d="M16 3v3.2M16 25.8V29M3 16h3.2M25.8 16H29M6.8 6.8l2.3 2.3M22.9 22.9l2.3 2.3M25.2 6.8l-2.3 2.3M9.1 22.9l-2.3 2.3"/></g></svg>`,
    moon: `<svg viewBox="0 0 32 32" aria-hidden="true"><path d="M24.8 20.3A11.2 11.2 0 0 1 11.7 7.2a11.2 11.2 0 1 0 13.1 13.1Z" fill="#d7a052" stroke="#b57e37" stroke-width="1.4" stroke-linejoin="round"/><path d="M19.5 9.5c1.6 1.3 2.5 3.3 2.5 5.5 0 1.5-.4 2.9-1.2 4.1" fill="none" stroke="#f1cd8d" stroke-width="1.4" stroke-linecap="round" opacity=".8"/></svg>`,
    homeFill: s('<path d="M3.4 10.6 12 3.5l8.6 7.1V20h-5.3v-5.4H8.7V20H3.4v-9.4Z" fill="currentColor" stroke="none"/>'),
    bagFill: s('<path d="M5.4 8h13.2l1 12.3H4.4L5.4 8Z" fill="currentColor" stroke="none"/><path d="M9 9V7.1a3 3 0 0 1 6 0V9" stroke="currentColor" stroke-width="1.8"/>'),
    google: `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M21.6 12.23c0-.71-.06-1.4-.18-2.05H12v3.88h5.38a4.6 4.6 0 0 1-2 3.02v2.5h3.23c1.89-1.74 2.99-4.3 2.99-7.35Z"/><path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.61-2.42l-3.23-2.5c-.9.6-2.04.96-3.38.96-2.6 0-4.8-1.76-5.59-4.12H3.08v2.58A10 10 0 0 0 12 22Z"/><path fill="#FBBC05" d="M6.41 13.92A6 6 0 0 1 6.1 12c0-.67.11-1.32.31-1.92V7.5H3.08A10 10 0 0 0 2 12c0 1.61.39 3.14 1.08 4.5l3.33-2.58Z"/><path fill="#EA4335" d="M12 5.96c1.47 0 2.79.5 3.83 1.5l2.87-2.87C16.95 2.98 14.7 2 12 2a10 10 0 0 0-8.92 5.5l3.33 2.58C7.2 7.72 9.4 5.96 12 5.96Z"/></svg>`,
    apple: `<svg viewBox="0 0 24 24" aria-hidden="true" fill="#17130f"><path d="M16.36 12.78c.03 2.62 2.3 3.5 2.33 3.51-.02.06-.36 1.24-1.2 2.45-.72 1.05-1.47 2.1-2.66 2.12-1.16.02-1.54-.69-2.87-.69-1.33 0-1.75.67-2.85.71-1.14.04-2.01-1.13-2.74-2.18-1.5-2.16-2.64-6.1-1.1-8.77.76-1.32 2.12-2.16 3.6-2.18 1.12-.02 2.18.75 2.87.75.68 0 1.97-.93 3.32-.79.57.02 2.16.23 3.18 1.73-.08.05-1.9 1.11-1.88 3.34ZM14.2 5.46c.61-.74 1.02-1.76.91-2.78-.88.04-1.94.59-2.57 1.32-.57.65-1.06 1.7-.93 2.7.98.08 1.98-.5 2.59-1.24Z"/></svg>`,
    mail: s('<rect x="3" y="5.5" width="18" height="13" rx="2.8"/><path d="m4 7 8 6 8-6"/>'),
  };
  const ico = (name, cls = '') => `<span class="ico ${cls}" aria-hidden="true">${ICONS[name] || ''}</span>`;

  // ---------------------------------------------------------------------------
  // State
  // ---------------------------------------------------------------------------
  const state = {
    csrf: null,
    user: null,
    profile: null,
    products: [],
    latest_analysis: null,
    recommendations: [],
    routine: null,
    compatibility: null,
    ai: { enabled: false, engine: 'Local Vision AI v1' },
  };

  const ui = {
    authMode: 'login',
    notificationsRead: false,
    routineTab: 'morning',
    profileEditing: false,
    sheet: null,
    navTimer: null,
    camera: freshCamera(),
  };

  function freshCamera() {
    return {
      stream: null,
      captured: null,
      scanning: false,
      token: 0,
      reqId: 0,
      permission: 'idle',
      permissionTimer: null,
      timers: [],
    };
  }

  // ---------------------------------------------------------------------------
  // Utilities
  // ---------------------------------------------------------------------------
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const e = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
  const firstName = () => (state.user?.name || 'Beautiful').trim().split(/\s+/)[0];
  const byId = (id) => state.products.find((p) => Number(p.id) === Number(id));
  const recById = (id) => state.recommendations.find((p) => Number(p.id) === Number(id));

  function localeCode() { return (I18N.locales && I18N.locales[currentLang]) || 'en-US'; }
  function fmtDate(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleDateString(localeCode(), { month: 'short', day: 'numeric', year: 'numeric' });
  }
  function fmtDateTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleString(localeCode(), { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  }
  function titleCase(str) {
    return String(str || '').replace(/(^|\s)\S/g, (m) => m.toUpperCase());
  }

  function toast(message, kind = 'info') {
    if (!toastRoot) return;
    const shown = translatePhrase(message) ?? message;
    toastRoot.innerHTML = `<div class="toast toast--${kind}">${e(shown)}</div>`;
    const el = toastRoot.firstElementChild;
    requestAnimationFrame(() => el && el.classList.add('is-in'));
    clearTimeout(toast._t1);
    clearTimeout(toast._t2);
    toast._t1 = setTimeout(() => {
      if (!el) return;
      el.classList.remove('is-in');
      el.classList.add('is-out');
      toast._t2 = setTimeout(() => { if (toastRoot.firstElementChild === el) toastRoot.innerHTML = ''; }, 280);
    }, 3600);
  }

  async function api(action, data = null, method = 'GET', options = {}) {
    const opts = { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } };
    if (method !== 'GET') {
      opts.headers['Content-Type'] = 'application/json';
      if (state.csrf) opts.headers['X-CSRF-Token'] = state.csrf;
      opts.body = JSON.stringify(data || {});
    }
    let res;
    try {
      res = await fetch('api.php?action=' + encodeURIComponent(action), opts);
    } catch (networkError) {
      throw new Error('We could not reach the server. Check your connection and try again.');
    }
    let json = null;
    try { json = await res.json(); } catch (parseError) { json = null; }
    if (res.status === 419 && !options._csrfRetried) {
      // The session token can go stale after a logout or on a stateless host:
      // refresh it once and transparently repeat the request so login never dead-ends.
      try {
        const sres = await fetch('api.php?action=session', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
        const sjson = await sres.json();
        if (sjson && sjson.csrf) state.csrf = sjson.csrf;
      } catch (refreshError) { /* retry below with existing token */ }
      return api(action, data, method, { ...options, _csrfRetried: true });
    }
    if (!res.ok || !json || json.ok === false) {
      const err = new Error((json && json.error) || 'Something went wrong. Please try again.');
      err.status = res.status;
      if (res.status === 401 && !options.allow401 && state.user) {
        state.user = null;
        closeSheet(true);
        go('auth', { replace: true });
      }
      throw err;
    }
    return json;
  }

  // ---------------------------------------------------------------------------
  // Status bar / navigation fragments
  // ---------------------------------------------------------------------------
  const statusIcons = `<span class="status-icons" aria-hidden="true">
    <svg viewBox="0 0 20 14" class="si si-signal"><rect x="0" y="9" width="3" height="5" rx="1" fill="currentColor"/><rect x="4.7" y="6.4" width="3" height="7.6" rx="1" fill="currentColor"/><rect x="9.4" y="3.4" width="3" height="10.6" rx="1" fill="currentColor"/><rect x="14.1" y="0.4" width="3" height="13.6" rx="1" fill="currentColor"/></svg>
    <svg viewBox="0 0 20 15" class="si si-wifi"><path d="M1.2 5.2a13 13 0 0 1 17.6 0M4.2 8.4a8.6 8.6 0 0 1 11.6 0M7.2 11.5a4.3 4.3 0 0 1 5.6 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="10" cy="13.7" r="1.35" fill="currentColor"/></svg>
    <svg viewBox="0 0 27 14" class="si si-battery"><rect x="1" y="1.5" width="22" height="11" rx="3.2" fill="none" stroke="currentColor" stroke-width="1.4" opacity=".6"/><rect x="3" y="3.5" width="16.5" height="7" rx="1.7" fill="currentColor"/><path d="M24.8 5.2c1 .4 1.5 1.1 1.5 1.8s-.5 1.4-1.5 1.8V5.2Z" fill="currentColor" opacity=".55"/></svg>
  </span>`;

  function statusBar(theme = 'dark', island = false) {
    // The reference design uses a clean modern status bar (9:41 + signal/wifi/battery) on every screen.
    return `<div class="statusbar statusbar--${theme}" aria-hidden="true">
      <span class="status-time">9:41</span>
      ${statusIcons}
    </div>`;
  }
  const homeIndicator = (theme = 'dark') => `<div class="home-indicator home-indicator--${theme}" aria-hidden="true"></div>`;

  function bottomNav(active = 'home') {
    const items = [
      { key: 'home', label: 'Home', icon: active === 'home' ? 'homeFill' : 'home', route: 'home' },
      { key: 'profile', label: 'Profile', icon: 'user', route: '__profile' },
    ];
    return `<nav class="bottom-nav" aria-label="Primary">
      ${items.map((it) => `<button class="nav-item ${active === it.key ? 'is-active' : ''}" data-action="${it.route === '__profile' ? 'open-profile' : 'nav'}" data-route="${it.route}" aria-label="${it.label}" ${active === it.key ? 'aria-current="page"' : ''}>
        ${ico(it.icon)}<span>${it.label}</span>
      </button>`).join('')}
    </nav>`;
  }

  // ---------------------------------------------------------------------------
  // Session + routing
  // ---------------------------------------------------------------------------
  function applySession(data) {
    if (data.csrf) state.csrf = data.csrf;
    state.user = data.user || null;
    state.profile = data.profile || null;
    if (Array.isArray(data.products)) state.products = data.products;
    state.latest_analysis = data.latest_analysis || null;
    state.recommendations = Array.isArray(data.recommendations) ? data.recommendations : [];
    state.routine = data.routine || null;
    state.compatibility = data.compatibility || null;
    if (data.ai) state.ai = data.ai;
    if (!state.user) {
      state.latest_analysis = null;
      state.recommendations = [];
      state.routine = null;
      state.compatibility = null;
    }
    setLanguage(state.user ? (state.profile?.language || 'en') : 'en');
  }

  async function refreshSession() {
    const data = await api('session', null, 'GET', { allow401: true });
    applySession(data);
  }

  function parseRoute() {
    let raw = (location.hash || '').replace(/^#\/?/, '');
    const qIndex = raw.indexOf('?');
    let name = qIndex >= 0 ? raw.slice(0, qIndex) : raw;
    const query = qIndex >= 0 ? raw.slice(qIndex + 1) : '';
    if (!name) name = state.user ? 'home' : 'auth';
    return { name, params: new URLSearchParams(query) };
  }

  function go(route, options = {}) {
    const hash = '#/' + String(route).replace(/^#\/?/, '');
    if (location.hash === hash) {
      handleRoute();
      return;
    }
    if (options.replace) {
      history.replaceState(null, '', hash);
      handleRoute();
    } else {
      location.hash = hash;
    }
  }

  async function handleRoute() {
    clearTimeout(ui.navTimer);
    stopCamera();
    closeSheet(true);
    const { name, params } = parseRoute();

    if (!state.user) {
      if (name !== 'auth') history.replaceState(null, '', '#/auth');
      renderAuth();
      return;
    }
    if (name === 'auth' || !['home', 'analysis', 'result', 'recommendations', 'routine', 'compatibility', 'closing'].includes(name)) {
      history.replaceState(null, '', '#/home');
      renderDashboard();
      return;
    }
    if (name === 'home') { renderDashboard(); return; }
    if (name === 'analysis') { renderAnalysis(); startCamera(); return; }
    if (name === 'result') {
      if (!state.latest_analysis) { toast('Complete a skin analysis first to see your result.'); go('home', { replace: true }); return; }
      renderResult();
      return;
    }
    if (name === 'recommendations') {
      await renderRecommendations(params.get('catalog') === '1');
      return;
    }
    if (name === 'routine') {
      if (!state.latest_analysis) {
        toast('Start with a quick skin analysis to build your daily routine.');
        go('analysis', { replace: true });
        return;
      }
      if (!state.routine || Number(state.routine.analysis_id) !== Number(state.latest_analysis.id)) {
        await loadRoutine();
      }
      renderRoutine();
      return;
    }
    if (name === 'compatibility') {
      if (!state.compatibility) {
        renderLoadingScreen('compatibility');
        try {
          await checkCompatibility([3, 15], true);
        } catch (err) {
          state.compatibility = null;
        }
      }
      renderCompatibility();
      return;
    }
    if (name === 'closing') { renderClosing(); }
  }

  function setScreen(html) {
    app.innerHTML = html + '<div id="sheet-root"></div>';
    app.classList.remove('has-sheet');
    applyDomI18n(app);
  }

  function scrollScreenTop() {
    const scroller = $('.screen-scroll');
    if (scroller) scroller.scrollTop = 0;
  }

  // ---------------------------------------------------------------------------
  // Screen 1 — Splash / Login / Register
  // ---------------------------------------------------------------------------
  function renderAuth() {
    setScreen(`
      <section class="screen screen-auth">
        <div class="screen-bg bg-auth" aria-hidden="true"></div>
        ${statusBar('dark', true)}
        <div class="auth-content">
          <div class="auth-brand">
            <h1 class="brand-logo">Aveeno<sup>®</sup></h1>
            <p class="auth-tagline">${tHtml('authTagline')}</p>
            <p class="auth-sub">${tHtml('authSub')}</p>
          </div>
          <div class="auth-actions">
            <button class="btn btn-outline auth-btn" data-action="open-auth" data-mode="login">Log In</button>
            <button class="btn btn-outline auth-btn" data-action="open-auth" data-mode="register">Create Account</button>
            <div class="auth-divider"><span>or continue with</span></div>
            <div class="auth-socials">
              <button class="social-btn" data-action="open-auth" data-mode="google" aria-label="Continue with Google">${ICONS.google}</button>
              <button class="social-btn" data-action="open-auth" data-mode="apple" aria-label="Continue with Apple">${ICONS.apple}</button>
              <button class="social-btn" data-action="open-auth" data-mode="email" aria-label="Continue with email">${ico('mail')}</button>
            </div>
          </div>
          <p class="auth-footer">Healthy Skin, Happier You.</p>
        </div>
        ${homeIndicator('dark')}
      </section>
    `);
  }

  function openAuthSheet(mode = 'login') {
    const isRegister = mode === 'register';
    const isOAuth = mode === 'google' || mode === 'apple';
    const provider = mode === 'google' ? 'Google' : 'Apple';
    ui.authMode = isRegister ? 'register' : 'login';
    const oauthNotice = isOAuth
      ? `<div class="notice notice--soft">${ico('info')}<p>${e(tf('socialNotice', { provider }))}</p></div>`
      : '';
    const emailHint = 'Enter your own email and a password (at least 4 characters). New here? Your account is created automatically.';
    const title = isRegister ? 'Create your account' : (mode === 'email' || isOAuth ? 'Continue with email' : 'Welcome back');
    const sub = isRegister
      ? 'Save your skin profile, analysis results and routines in one private place.'
      : 'Log in to pick up your skin journey where you left it.';
    let rememberedEmail = '';
    try { rememberedEmail = localStorage.getItem('aveeno_last_email') || ''; } catch (err) { rememberedEmail = ''; }
    openSheet(`
      <div class="sheet auth-sheet" role="dialog" aria-modal="true" aria-label="${e(title)}">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">${isRegister ? 'JOIN AVEENO SKINCARE AI' : 'AVEENO SKINCARE AI'}</p>
          <h2 class="sheet-title">${title}</h2>
          <p class="sheet-sub">${sub}</p>
          ${oauthNotice}
          ${isRegister ? `<div class="notice notice--soft">${ico('info')}<p>${emailHint}</p></div>` : ''}
          <form data-form="auth" data-mode="${isRegister ? 'register' : 'login'}" autocomplete="on" novalidate>
            <div class="field"><label for="auth-email">Email address</label><input class="input" id="auth-email" name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" inputmode="email" placeholder="you@example.com" maxlength="190" value="${e(rememberedEmail)}"></div>
            <div class="field password-field">
              <label for="auth-password">Password</label>
              <div class="password-control">
                <input class="input" id="auth-password" name="password" type="password" autocomplete="${isRegister ? 'new-password' : 'current-password'}" placeholder="${isRegister ? 'At least 4 characters' : 'Your password'}" maxlength="72">
                <button type="button" class="password-toggle" data-action="toggle-password" aria-label="Show password" aria-pressed="false">${ico('eye')}</button>
              </div>
            </div>
            <div class="form-error" data-form-error role="alert"></div>
            <button class="btn btn-olive btn-block" type="submit"><span class="btn-label">${isRegister ? 'Create Account' : 'Log In'}</span>${ico('arrowRight')}</button>
          </form>
          <p class="sheet-switch">${isRegister ? 'Already have an account?' : 'New to Aveeno Skincare AI?'} <button type="button" class="link-btn" data-action="switch-auth" data-mode="${isRegister ? 'login' : 'register'}">${isRegister ? 'Log in' : 'Create an account'}</button></p>
          ${isRegister ? `<p class="fine-print">${ico('lock')} Your photo and skin profile are stored privately and can be deleted any time from Profile.</p>` : ''}
        </div>
      </div>
    `, { focus: '#auth-email', name: 'auth' });
  }

  async function submitAuth(form) {
    const mode = form.dataset.mode;
    const errorBox = $('[data-form-error]', form);
    const btn = $('button[type="submit"]', form);
    errorBox.textContent = '';
    const fd = new FormData(form);
    const payload = {
      email: String(fd.get('email') || '').trim(),
      password: String(fd.get('password') || ''),
    };
    const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email);
    if (mode === 'register') {
      if (!payload.email) return showFormError(errorBox, 'Please enter your email address.');
      if (!emailOk) return showFormError(errorBox, 'Please enter a valid email address.');
      if (payload.password.length < 4) return showFormError(errorBox, 'Password must be at least 4 characters.');
    } else {
      if (!payload.email || !payload.password) return showFormError(errorBox, 'Please enter your email and password.');
      if (!emailOk) return showFormError(errorBox, 'Please enter a valid email address.');
      if (payload.password.length < 4) return showFormError(errorBox, 'Password must be at least 4 characters.');
    }
    setBtnBusy(btn, true, mode === 'register' ? 'Creating account…' : 'Logging in…');
    try {
      const res = await api(mode === 'register' ? 'register' : 'login', payload, 'POST', { allow401: true });
      const isNewUser = !!(res.profile && res.profile.is_new);
      try { localStorage.setItem('aveeno_last_email', payload.email); } catch (saveErr) { /* storage unavailable */ }
      offerPasswordSave(payload.email, payload.password, res.user && res.user.name);
      applySession(res);
      closeSheet(true);
      ui.notificationsRead = false;
      toast(tf(isNewUser ? 'welcomeNew' : 'welcomeBack', { name: firstName() }), 'success');
      go('home');
    } catch (err) {
      showFormError(errorBox, err.message);
      setBtnBusy(btn, false);
    }
  }

  // Ask the browser's native password manager (Chrome/Edge/Safari) whether it
  // wants to save or update the password after a successful login/sign-up.
  function offerPasswordSave(email, password, displayName) {
    try {
      if (typeof window.PasswordCredential !== 'function' || !navigator.credentials || typeof navigator.credentials.store !== 'function') return;
      const cred = new window.PasswordCredential({ id: email, name: displayName || email, password });
      const pending = navigator.credentials.store(cred);
      if (pending && typeof pending.catch === 'function') pending.catch(() => {});
    } catch (err) { /* password manager not available in this browser */ }
  }

  function showFormError(box, message) {
    if (box) {
      box.textContent = translatePhrase(message) ?? message;
      box.classList.add('is-visible');
    }
  }
  function setBtnBusy(btn, busy, busyLabel) {
    if (!btn) return;
    btn.disabled = !!busy;
    btn.classList.toggle('is-busy', !!busy);
    const label = $('.btn-label', btn);
    if (label) {
      if (busy) { btn.dataset.label = label.textContent; label.textContent = translatePhrase(busyLabel) ?? busyLabel ?? 'Please wait…'; }
      else if (btn.dataset.label) { label.textContent = btn.dataset.label; }
    }
  }

  async function logout() {
    try {
      const res = await api('logout', {}, 'POST');
      if (res.csrf) state.csrf = res.csrf;
    } catch (err) { /* local logout still proceeds */ }
    closeSheet(true);
    stopCamera();
    state.user = null; state.profile = null; state.latest_analysis = null; state.recommendations = []; state.routine = null; state.compatibility = null;
    ui.notificationsRead = false;
    setLanguage('en');
    go('auth', { replace: true });
    toast('You have been logged out.', 'success');
  }

  // ---------------------------------------------------------------------------
  // Screen 2 — Dashboard
  // ---------------------------------------------------------------------------
  const quickTools = [
    { key: 'products', label: 'Product Matcher', icon: 'tube', desc: 'See the Aveeno products matched to your skin profile and explore all 15 products.' },
    { key: 'compatibility', label: 'Ingredient Checker', icon: 'flask', desc: 'Check whether two Aveeno formulas work well together before layering them.' },
    { key: 'routine', label: 'Routine Builder', icon: 'calendar', desc: 'Follow your morning, midday and night routine built from your AI matches.' },
    { key: 'tips', label: 'Skin Tips', icon: 'bulb', desc: 'Simple, evidence-informed habits for calmer, healthier-looking skin.' },
  ];

  function renderDashboard() {
    setScreen(`
      <section class="screen screen-dash">
        <div class="screen-bg bg-dash" aria-hidden="true"></div>
        ${statusBar('split')}
        <div class="screen-scroll dash-scroll">
          <div class="dash-hero">
            <div class="dash-hero-shade" aria-hidden="true"></div>
            <img class="dash-model" src="assets/images/hero-model-clean.png" alt="Woman with radiant, healthy-looking skin resting her hand on her cheek" draggable="false">
            <div class="dash-hero-fade" aria-hidden="true"></div>
            <div class="dash-top">
              <div class="dash-logo">Aveeno<sup>®</sup></div>
              <button class="dash-bell" data-action="open-notifications" aria-label="Notifications">
                ${ico('bell')}${ui.notificationsRead ? '' : '<i class="bell-dot"></i>'}
              </button>
            </div>
            <div class="dash-greeting">
              <h1>${tHtml('greeting')}</h1>
              <p>${tHtml('dashSub')}</p>
            </div>
            <div class="dash-oat" aria-hidden="true">
              <svg viewBox="0 0 150 130"><defs><linearGradient id="dg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f7e3bb"/><stop offset=".55" stop-color="#d3a461"/><stop offset="1" stop-color="#9d6c37"/></linearGradient></defs><path d="M3 128 C 38 98 66 64 100 10" fill="none" stroke="#b68952" stroke-width="2"/><g fill="url(#dg)"><path d="M40 92 C 28 94 18 86 12 74 C 28 74 40 80 40 92Z"/><path d="M56 70 C 46 54 46 38 56 22 C 68 36 68 54 56 70Z"/><path d="M58 72 C 76 74 90 64 96 50 C 78 50 64 58 58 72Z"/><path d="M76 46 C 68 32 70 18 80 4 C 90 18 88 34 76 46Z"/><path d="M82 42 C 98 44 112 34 118 20 C 102 20 88 28 82 42Z"/><path d="M24 112 C 12 108 4 96 2 82 C 16 88 26 98 24 112Z"/></g><circle cx="122" cy="42" r="2" fill="#fff5e0" opacity=".8"/><circle cx="134" cy="62" r="1.3" fill="#fff5e0" opacity=".7"/></svg>
            </div>
          </div>

          <button class="analysis-card" data-action="start-analysis" aria-label="Start Your Skin Analysis">
            <span class="analysis-cam"><span class="analysis-cam-ring">${ico('camera')}</span></span>
            <span class="analysis-copy">
              <strong>${tHtml('startAnalysisTitle')}</strong>
              <small>${tHtml('startAnalysisSub')}</small>
            </span>
            <span class="analysis-arrow">${ico('arrowRight')}</span>
          </button>

          <div class="quick-head">
            <h2>Quick Access</h2>
            <button class="see-all" data-action="open-quick-access">See All ${ico('chevronRight')}</button>
          </div>
          <div class="quick-grid">
            ${quickTools.map((t) => `<button class="quick-tile" data-action="quick-tool" data-tool="${t.key}">
              <span class="quick-icon">${ico(t.icon)}</span>
              <span class="quick-label">${e(tExact(t.label))}</span>
            </button>`).join('')}
          </div>
          <div class="dash-spacer"></div>
        </div>
        ${bottomNav('home')}
        ${homeIndicator('dark')}
      </section>
    `);
  }

  function handleQuickTool(tool) {
    if (tool === 'products') {
      if (state.latest_analysis && state.recommendations.length) go('recommendations');
      else { toast('Complete a skin analysis for personalized matches. Showing all 15 products for now.'); go('recommendations?catalog=1'); }
    } else if (tool === 'compatibility') go('compatibility');
    else if (tool === 'routine') {
      if (state.latest_analysis) go('routine');
      else { toast('Take a quick skin analysis first and we will build your routine.'); go('analysis'); }
    } else if (tool === 'tips') openTipsSheet();
  }

  // ---------------------------------------------------------------------------
  // Sheets — tips, quick access, notifications, product details
  // ---------------------------------------------------------------------------
  function closeSheet(silent = false) {
    const root = $('#sheet-root');
    if (root) root.innerHTML = '';
    app.classList.remove('has-sheet');
    ui.sheet = null;
    if (!silent) { /* nothing else to clean */ }
  }

  function openSheet(html, options = {}) {
    const root = $('#sheet-root');
    if (!root) return;
    root.innerHTML = `<div class="sheet-backdrop" data-action="close-sheet"></div>${html}`;
    app.classList.add('has-sheet');
    applyDomI18n(root);
    ui.sheet = options.name || 'sheet';
    const body = $('.sheet-body', root);
    if (body) body.scrollTop = 0;
    if (options.focus) {
      setTimeout(() => {
        const el = $(options.focus, root);
        if (el) { try { el.focus({ preventScroll: true }); } catch (err) { el.focus(); } }
      }, 300);
    }
  }

  function openTipsSheet() {
    const tips = [
      { icon: 'sun', title: 'Reapply SPF every two hours outdoors', text: 'Sunscreen is the best anti-aging step you own. Reapply every two hours when outside, and after swimming, sweating or towel drying.' },
      { icon: 'flask', title: 'Introduce one active at a time', text: 'Patch test a new product on your inner forearm for 24–48 hours, then add it slowly. If your skin stings or flakes, step back to gentle cleansing, moisturising and SPF.' },
      { icon: 'leaf', title: 'Thin to thick, always', text: 'Cleanse → treat with serum → eye gel if needed → moisturise → sunscreen in the morning. Give each layer a few seconds to settle.' },
      { icon: 'bulb', title: 'Damp skin drinks better', text: 'Apply serums and moisturiser to slightly damp skin to help seal in water and reduce tightness.' },
      { icon: 'shield', title: 'Consistency beats intensity', text: 'A simple routine you can keep usually does more for your skin than a crowded routine you abandon after a week.' },
      { icon: 'calendar', title: 'Exfoliate less than you think', text: 'A physical scrub is a once- or twice-a-week step at most, never on the same night as salicylic acid or while skin is irritated.' },
    ];
    openSheet(`
      <div class="sheet tips-sheet" role="dialog" aria-modal="true" aria-label="Skin Tips">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">QUICK ACCESS</p>
          <h2 class="sheet-title">Skin Tips</h2>
          <p class="sheet-sub">Small habits that help your skin feel calm, comfortable and cared for.</p>
          <div class="tips-list">
            ${tips.map((t) => `<article class="tip-card"><span class="tip-icon">${ico(t.icon)}</span><div><h3>${e(t.title)}</h3><p>${e(t.text)}</p></div></article>`).join('')}
          </div>
          <p class="fine-print">${ico('info')} General skincare education only — not a substitute for personalised medical advice.</p>
        </div>
      </div>
    `, { name: 'tips' });
  }

  function openQuickSheet() {
    openSheet(`
      <div class="sheet quick-sheet" role="dialog" aria-modal="true" aria-label="Quick Access">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">AVEENO SKINCARE AI</p>
          <h2 class="sheet-title">Quick Access</h2>
          <p class="sheet-sub">Everything you need for your skin journey, in one place.</p>
          <div class="tool-list">
            ${quickTools.map((t) => `<button class="tool-row" data-action="quick-tool" data-tool="${t.key}"><span class="quick-icon">${ico(t.icon)}</span><span><strong>${e(t.label)}</strong><small>${e(t.desc)}</small></span>${ico('chevronRight')}</button>`).join('')}
          </div>
        </div>
      </div>
    `, { name: 'quick' });
  }

  function openNotificationsSheet() {
    ui.notificationsRead = true;
    const latest = state.latest_analysis;
    const routine = state.routine;
    const items = [];
    if (latest) {
      const r = latest.result;
      items.push(`<article class="notif-card"><span class="notif-icon">${ico('sparkles')}</span><div><small>SKIN ANALYSIS READY</small><h3>${e(tf('notifScore', { score: r.skin_health_score, label: r.score_label }))}</h3><p>See your key concerns and what we found in your photo.</p><button class="link-btn" data-action="sheet-go" data-route="result">View my result ${ico('arrowRight')}</button></div></article>`);
    } else {
      items.push(`<article class="notif-card"><span class="notif-icon">${ico('camera')}</span><div><small>START HERE</small><h3>Your skin analysis is waiting</h3><p>Take one clear photo and answer a few quick questions to unlock personalised matches.</p><button class="link-btn" data-action="sheet-go" data-route="analysis">Start Skin Analysis ${ico('arrowRight')}</button></div></article>`);
    }
    if (routine && routine.midday) {
      items.push(`<article class="notif-card"><span class="notif-icon">${ico('sun')}</span><div><small>MIDDAY REMINDER</small><h3>Time to reapply your sunscreen</h3><p>${e(routine.midday.note || 'Reapply your SPF every two hours outdoors.')}</p><button class="link-btn" data-action="sheet-go" data-route="routine">Open my routine ${ico('arrowRight')}</button></div></article>`);
    }
    if (state.recommendations.length) {
      items.push(`<article class="notif-card"><span class="notif-icon">${ico('sparkles')}</span><div><small>PERSONALISED FOR YOU</small><h3>${e(tf('notifMatches', { n: state.recommendations.length }))}</h3><p>Every match includes the reason it was chosen and how to use it.</p><button class="link-btn" data-action="sheet-go" data-route="recommendations">See my recommendations ${ico('arrowRight')}</button></div></article>`);
    }
    openSheet(`
      <div class="sheet notif-sheet" role="dialog" aria-modal="true" aria-label="Notifications">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">YOUR SKIN JOURNEY</p>
          <h2 class="sheet-title">Notifications</h2>
          <p class="sheet-sub">Helpful nudges based on your latest analysis and routine.</p>
          <div class="notif-list">${items.join('')}</div>
        </div>
      </div>
    `, { name: 'notifications' });
  }

  function productImage(p, cls = '') {
    if (!p || !p.image) return '';
    const blend = p.image_style === 'multiply' ? ' product-img--multiply' : '';
    return `<img class="product-img ${cls}${blend}" src="${e(p.image)}" alt="${e(p.name)}" loading="lazy" draggable="false">`;
  }

  function orderText(p) {
    const g = p.filter_group;
    if (g === 'cleanser') return 'Step 1 — first cleanse of your routine.';
    if (g === 'serum') return 'After cleansing, before eye care and moisturiser.';
    if (g === 'eye') return 'After serum, before moisturiser — around the orbital bone only.';
    if (g === 'scrub') return 'After cleansing, before night moisturiser (1–2 nights a week at most).';
    if (p.active_tags.includes('uv_filters')) return 'Last step of your morning routine, before sun exposure.';
    if (p.role_tags.includes('night_cream')) return 'Final step of your evening routine.';
    return 'After serum; before sunscreen in the morning.';
  }

  function scheduleText(p) {
    return p.schedule.map((s) => (s === 'morning' ? tExact('Morning') : s === 'midday' ? tExact('Midday reapply') : s === 'night' ? tExact('Night') : titleCase(s))).join(' · ');
  }

  function openProductSheet(id) {
    const p = byId(id);
    if (!p) return;
    const rec = recById(id);
    const bestBadge = rec && rec.is_best ? `<span class="best-badge best-badge--lg">${ico('star')} ${e(tExact('Best Match'))}${rec.match_score ? ` · ${rec.match_score}%` : ''}</span>` : '';
    openSheet(`
      <div class="sheet product-sheet" role="dialog" aria-modal="true" aria-label="${e(p.name)}">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <div class="detail-stage">${productImage(p)}${bestBadge}</div>
          <p class="eyebrow">${e(p.line)} · ${e(p.category)}</p>
          <h2 class="detail-title">${e(p.name)}</h2>
          <p class="detail-desc">${e(p.description)}</p>

          ${rec ? `<section class="detail-block detail-why">
            <h3>${ico('sparkles')} Why it was matched to you</h3>
            <ul class="tick-list">${rec.reasons.map((r) => `<li><span class="why-check">${ico('check')}</span><span>${e(r)}</span></li>`).join('')}</ul>
            ${rec.cautions.length ? `<div class="caution-box"><strong>${ico('alert')} Keep in mind</strong><ul>${rec.cautions.map((c) => `<li>${e(c)}</li>`).join('')}</ul></div>` : ''}
          </section>` : `<div class="notice notice--soft">${ico('info')}<p>Complete a skin analysis to see your personal match score and the reasons this product was chosen for you.</p></div>`}

          <section class="detail-block">
            <h3>Key ingredients &amp; what they do</h3>
            <div class="ingredient-list">
              ${p.ingredients.map((ing) => `<div class="ingredient-row"><span class="ing-dot"></span><div><strong>${e(ing.name)}${ing.active ? ' <em>active</em>' : ''}</strong><small>${e(ing.function)}</small></div></div>`).join('')}
            </div>
          </section>

          <section class="detail-block">
            <h3>Best suited to</h3>
            <div class="tag-row">${p.suitable_labels.map((l) => `<span class="tag">${e(l)}</span>`).join('')}</div>
            <h3 class="mt-14">Helps with</h3>
            <div class="tag-row">${p.help_labels.map((l) => `<span class="tag tag--green">${e(l)}</span>`).join('')}</div>
          </section>

          <section class="detail-block">
            <h3>How to use it</h3>
            <dl class="use-grid">
              <div><dt>Schedule</dt><dd>${e(scheduleText(p))}</dd></div>
              <div><dt>Frequency</dt><dd>${e(p.frequency)}</dd></div>
              <div><dt>Order</dt><dd>${e(orderText(p))}</dd></div>
            </dl>
            <div class="caution-box caution-box--neutral"><strong>${ico('alert')} Notes &amp; cautions</strong><ul>${p.cautions.map((c) => `<li>${e(c)}</li>`).join('')}</ul></div>
          </section>

          <p class="data-note">${ico('info')} Formula data follows the supplied reference composition and may differ by country or pack version. Always check the ingredient list on the product you buy. Product photo: <a href="${e(p.image_source_url)}" target="_blank" rel="noopener noreferrer">official Aveeno US product page ↗</a></p>
          <div class="sheet-actions">
            <button class="btn btn-olive btn-block" data-action="close-sheet">Close</button>
          </div>
        </div>
      </div>
    `, { name: 'product' });
  }

  // ---------------------------------------------------------------------------
  // Screen 3 — Skin Analysis (camera + confirmation + AI analysis)
  // ---------------------------------------------------------------------------
  function renderAnalysis() {
    setScreen(`
      <section class="screen screen-analysis">
        <div class="screen-bg bg-analysis" aria-hidden="true"></div>
        ${statusBar('light', true)}
        <div class="analysis-head">
          <button class="ghost-back ghost-back--light" data-action="leave-analysis" aria-label="Back to home">${ico('arrowLeft')}</button>
          <h1>Skin Analysis</h1>
        </div>
        <p class="analysis-instruction">${tHtml('analysisInstruction')}</p>

        <div class="scan-frame" id="scan-frame">
          <img class="scan-placeholder" src="assets/images/scan-face.jpg" alt="Face alignment preview" draggable="false">
          <video id="scan-video" class="scan-video" autoplay playsinline muted></video>
          <img id="scan-captured" class="scan-captured" alt="Your captured photo">
          <div class="scan-grid" aria-hidden="true">
            <span class="scan-corner scan-corner--tl"></span>
            <span class="scan-corner scan-corner--tr"></span>
            <span class="scan-corner scan-corner--bl"></span>
            <span class="scan-corner scan-corner--br"></span>
            <span class="scan-axis scan-axis--v"></span>
            <span class="scan-axis scan-axis--h"></span>
            <span class="scan-dots"></span>
            <span class="scan-line"></span>
          </div>
          <div class="scan-fallback" id="scan-fallback" hidden></div>
        </div>

        <ul class="scan-checks" id="scan-checks" aria-live="polite">
          <li data-check="0"><span class="scan-check-dot">${ico('check')}</span><span>Analyzing skin condition...</span></li>
          <li data-check="1"><span class="scan-check-dot">${ico('check')}</span><span>Detecting skin concerns...</span></li>
          <li data-check="2"><span class="scan-check-dot">${ico('check')}</span><span>Finding the best match...</span></li>
        </ul>

        <div class="capture-wrap">
          <button class="capture-btn" id="capture-btn" data-action="capture-photo" aria-label="Take photo" disabled><span></span></button>
        </div>
        <input type="file" id="photo-input" accept="image/jpeg,image/png,image/webp" hidden>
        ${homeIndicator('light')}
      </section>
    `);
    const fileInput = $('#photo-input');
    if (fileInput) fileInput.addEventListener('change', onPhotoFileChosen);
  }

  function setScanMessage(html) {
    const fb = $('#scan-fallback');
    if (!fb) return;
    if (!html) { fb.hidden = true; fb.innerHTML = ''; return; }
    fb.hidden = false;
    fb.innerHTML = html;
    applyDomI18n(fb);
  }

  function showCameraFallback(reason) {
    const frame = $('#scan-frame');
    const capture = $('#capture-btn');
    if (frame) frame.classList.add('is-fallback');
    if (capture) capture.disabled = true;
    let msg = 'Camera is unavailable right now. Upload a clear, well-lit photo instead.';
    if (reason === 'denied') msg = 'Camera access is blocked. Allow camera permission in your browser, or upload a photo instead.';
    else if (reason === 'missing') msg = 'No camera was found on this device. Upload a clear, well-lit photo instead.';
    else if (reason === 'unsupported') msg = 'This browser cannot use the camera here. Upload a clear, well-lit photo instead.';
    else if (reason === 'timeout') msg = "Camera access didn't respond. Allow camera permission if prompted, then try again — or upload a photo instead.";
    setScanMessage(`<div class="scan-fallback-card">${ico('camera')}<p>${e(msg)}</p><div class="scan-fallback-actions"><button class="btn btn-cream btn-sm" data-action="enable-camera">${ico('refresh')} Try Camera Again</button><button class="btn btn-cream btn-sm" data-action="upload-photo">${ico('upload')} Upload a photo</button></div></div>`);
  }

  async function startCamera() {
    const video = $('#scan-video');
    const frame = $('#scan-frame');
    const capture = $('#capture-btn');
    if (!video || !frame) return;
    if (ui.camera.stream) {
      ui.camera.stream.getTracks().forEach((track) => { try { track.stop(); } catch (err) { /* ignore */ } });
      ui.camera.stream = null;
    }
    clearTimeout(ui.camera.permissionTimer);
    const reqId = ++ui.camera.reqId;
    setScanMessage('');
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      ui.camera.permission = 'unsupported';
      showCameraFallback('unsupported');
      return;
    }
    ui.camera.permission = 'requesting';
    frame.classList.remove('is-fallback', 'is-live', 'is-captured');
    if (capture) capture.disabled = true;
    setScanMessage(`<div class="scan-fallback-card scan-fallback-card--waiting"><span class="scan-wait-line">${ico('camera')} Requesting camera access…</span><p>Allow camera permission in your browser, or upload a clear, well-lit photo instead.</p><button class="btn btn-cream btn-sm" data-action="upload-photo">${ico('upload')} Upload a photo</button></div>`);
    // Some embedded webviews never resolve the permission prompt; surface a retry instead of hanging forever.
    ui.camera.permissionTimer = setTimeout(() => {
      if (reqId !== ui.camera.reqId || ui.camera.permission !== 'requesting') return;
      ui.camera.reqId++;
      ui.camera.permission = 'timeout';
      showCameraFallback('timeout');
    }, 9000);
    try {
      const stream = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: 'user', width: { ideal: 1080 }, height: { ideal: 1350 } },
      });
      clearTimeout(ui.camera.permissionTimer);
      if (reqId !== ui.camera.reqId || !$('#scan-video')) {
        stream.getTracks().forEach((t) => t.stop());
        return;
      }
      ui.camera.stream = stream;
      ui.camera.permission = 'granted';
      video.srcObject = stream;
      try { await video.play(); } catch (playErr) { /* autoplay muted should work */ }
      frame.classList.add('is-live');
      frame.classList.remove('is-fallback', 'is-captured');
      setScanMessage('');
      if (capture) capture.disabled = false;
    } catch (err) {
      clearTimeout(ui.camera.permissionTimer);
      if (reqId !== ui.camera.reqId) return;
      ui.camera.permission = 'denied';
      const name = err && err.name ? err.name : '';
      if (name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError') showCameraFallback('denied');
      else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') showCameraFallback('missing');
      else showCameraFallback('error');
    }
  }

  function stopCamera() {
    const cam = ui.camera;
    cam.token++;
    cam.reqId++;
    clearTimeout(cam.permissionTimer);
    cam.timers.forEach((t) => clearTimeout(t));
    cam.timers = [];
    if (cam.stream) {
      cam.stream.getTracks().forEach((track) => { try { track.stop(); } catch (err) { /* ignore */ } });
    }
    const video = $('#scan-video');
    if (video) { try { video.pause(); } catch (err) { /* ignore */ } video.srcObject = null; }
    ui.camera = freshCamera();
  }

  function openPhotoFilePicker() {
    const input = $('#photo-input');
    if (input) { input.value = ''; input.click(); }
  }

  function cropToAnalysisCanvas(img, mirror = false) {
    const ratio = 6 / 7;
    const iw = img.videoWidth || img.naturalWidth || img.width;
    const ih = img.videoHeight || img.naturalHeight || img.height;
    if (!iw || !ih) throw new Error('The photo could not be read.');
    let sw = iw, sh = iw / ratio;
    if (sh > ih) { sh = ih; sw = ih * ratio; }
    const sx = (iw - sw) / 2, sy = (ih - sh) / 2;
    const canvas = document.createElement('canvas');
    canvas.width = 900; canvas.height = 1050;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#f4ebe0'; ctx.fillRect(0, 0, 900, 1050);
    if (mirror) { ctx.translate(900, 0); ctx.scale(-1, 1); }
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, 900, 1050);
    return canvas.toDataURL('image/jpeg', 0.88);
  }

  function captureFromVideo() {
    const video = $('#scan-video');
    if (!ui.camera.stream || !video || !video.videoWidth) {
      if (!ui.camera.stream) showCameraFallback(ui.camera.permission === 'requesting' ? 'error' : (ui.camera.permission === 'idle' ? 'error' : ui.camera.permission));
      return;
    }
    let dataUrl;
    try { dataUrl = cropToAnalysisCanvas(video, true); } catch (err) { toast(err.message || 'We could not capture that photo. Try again.', 'error'); return; }
    setCapturedPhoto(dataUrl);
  }

  function setCapturedPhoto(dataUrl) {
    ui.camera.captured = dataUrl;
    const frame = $('#scan-frame');
    const img = $('#scan-captured');
    const video = $('#scan-video');
    if (img) { img.src = dataUrl; img.classList.add('is-visible'); }
    if (frame) { frame.classList.add('is-captured'); frame.classList.remove('is-live', 'is-fallback'); }
    if (video) { try { video.pause(); } catch (err) { /* ignore */ } }
    setScanMessage('');
    openConfirmSheet();
  }

  function retakePhoto() {
    closeSheet(true);
    ui.camera.captured = null;
    const frame = $('#scan-frame');
    const img = $('#scan-captured');
    const video = $('#scan-video');
    if (img) { img.classList.remove('is-visible'); img.removeAttribute('src'); }
    if (frame) frame.classList.remove('is-captured', 'scanning');
    setChecks([false, false, false]);
    const capture = $('#capture-btn');
    if (ui.camera.stream && video) {
      if (frame) frame.classList.add('is-live');
      video.play().catch(() => {});
      if (capture) capture.disabled = false;
    } else {
      if (capture) capture.disabled = true;
      startCamera();
    }
  }

  function onPhotoFileChosen(ev) {
    const file = ev.target.files && ev.target.files[0];
    if (!file) return;
    if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) { toast('Please choose a JPG, PNG or WEBP photo.', 'error'); return; }
    if (file.size > 15 * 1024 * 1024) { toast('That photo is too large. Please choose one under 15 MB.', 'error'); return; }
    const reader = new FileReader();
    reader.onload = () => {
      const img = new Image();
      img.onload = () => {
        try {
          const dataUrl = cropToAnalysisCanvas(img, false);
          setCapturedPhoto(dataUrl);
        } catch (err) { toast('We could not read that photo. Please try another one.', 'error'); }
      };
      img.onerror = () => toast('We could not read that photo. Please try another one.', 'error');
      img.src = reader.result;
    };
    reader.onerror = () => toast('We could not read that file. Please try again.', 'error');
    reader.readAsDataURL(file);
  }

  function openConfirmSheet() {
    if (!ui.camera.captured) return;
    const profile = state.profile || {};
    const skin = profile.skin_type || 'combination';
    const sens = profile.sensitivity || 'moderate';
    const concerns = Array.isArray(profile.concerns) ? profile.concerns : [];
    const concernChoices = [
      ['dryness', 'Dryness'], ['oiliness', 'Oiliness'], ['acne', 'Blemishes'], ['redness', 'Redness'],
      ['uneven_tone', 'Uneven tone'], ['dullness', 'Dullness'], ['texture', 'Texture'], ['fine_lines', 'Fine lines'], ['eye_area', 'Eye area'],
    ];
    openSheet(`
      <div class="sheet confirm-sheet" role="dialog" aria-modal="true" aria-label="Quick skin check-in">
        <div class="sheet-handle"></div>
        <div class="sheet-body">
          <p class="eyebrow">ONE QUICK CHECK-IN</p>
          <h2 class="sheet-title">Tell us about your skin</h2>
          <form data-form="analysis-confirm" novalidate>
            <div class="field">
              <label>Your skin type</label>
              <div class="choice-row choice-row--4">
                ${[['normal', 'Normal'], ['dry', 'Dry'], ['oily', 'Oily'], ['combination', 'Combination']].map(([v, l]) => `<label class="choice-chip"><input type="radio" name="skin_type" value="${v}" ${skin === v ? 'checked' : ''}><span>${l}</span></label>`).join('')}
              </div>
            </div>
            <div class="field">
              <label>How sensitive is your skin?</label>
              <div class="choice-row choice-row--3">
                ${[['low', 'Low'], ['moderate', 'Moderate'], ['high', 'High']].map(([v, l]) => `<label class="choice-chip"><input type="radio" name="sensitivity" value="${v}" ${sens === v ? 'checked' : ''}><span>${l}</span></label>`).join('')}
              </div>
            </div>
            <div class="field">
              <label>Main skin concerns <small>(choose all that apply)</small></label>
              <div class="choice-row choice-row--wrap">
                ${concernChoices.map(([v, l]) => `<label class="choice-chip choice-chip--sm"><input type="checkbox" name="concerns" value="${v}" ${concerns.includes(v) ? 'checked' : ''}><span>${l}</span></label>`).join('')}
              </div>
            </div>
            <div class="field">
              <label for="an-allergies">Known allergies or ingredients to avoid <small>(optional)</small></label>
              <input class="input" id="an-allergies" name="allergies" type="text" maxlength="500" placeholder="e.g. salicylic acid, soy, fragrance" value="${e(profile.allergies || '')}">
            </div>
            <div class="field">
              <label for="an-irritation">Previous irritation from skincare <small>(optional)</small></label>
              <input class="input" id="an-irritation" name="irritation_history" type="text" maxlength="500" placeholder="e.g. vitamin C serums sting my skin" value="${e(profile.irritation_history || '')}">
            </div>
            <div class="form-error" data-form-error role="alert"></div>
            <div class="confirm-actions">
              <button class="btn btn-outline" type="button" data-action="retake-photo">Retake</button>
              <button class="btn btn-olive" type="submit"><span class="btn-label">Scan My Skin</span>${ico('sparkles')}</button>
            </div>
            <p class="fine-print fine-print--center">${ico('lock')} Your photo is analysed for cosmetic cues only and kept private. Not a medical diagnosis.</p>
          </form>
        </div>
      </div>
    `, { name: 'confirm' });
  }

  function setChecks(states) {
    $$('#scan-checks li').forEach((li, i) => li.classList.toggle('is-done', !!states[i]));
  }

  function setScanningUi(scanning) {
    const frame = $('#scan-frame');
    const capture = $('#capture-btn');
    if (frame) frame.classList.toggle('scanning', scanning);
    if (capture) capture.disabled = scanning;
    $$('#scan-checks li').forEach((li) => li.classList.toggle('is-active', scanning));
  }

  async function runAnalysis(profile) {
    if (!ui.camera.captured) return;
    const token = ++ui.camera.token;
    ui.camera.scanning = true;
    closeSheet(true);
    setScanningUi(true);
    setChecks([true, false, false]);
    const img = $('#scan-captured');
    if (img) img.classList.add('is-scanning');
    ui.camera.timers.forEach((t) => clearTimeout(t));
    ui.camera.timers = [];
    ui.camera.timers.push(setTimeout(() => { if (token === ui.camera.token) setChecks([true, true, false]); }, 1000));
    ui.camera.timers.push(setTimeout(() => { if (token === ui.camera.token) setChecks([true, true, true]); }, 1950));

    try {
      const request = api('analyze', { image: ui.camera.captured, profile }, 'POST');
      const [res] = await Promise.all([request, wait(3100)]);
      if (token !== ui.camera.token) return;
      state.latest_analysis = res.analysis;
      state.recommendations = Array.isArray(res.recommendations) ? res.recommendations : [];
      state.routine = res.routine || null;
      state.profile = res.profile || state.profile;
      state.compatibility = null;
      ui.notificationsRead = false;
      ui.camera.scanning = false;
      stopCamera();
      if (res.ai_error) toast('The external model was unavailable, so your analysis used our on-device measurements.', 'info');
      else toast('Your skin analysis is ready.', 'success');
      go('result');
    } catch (err) {
      if (token !== ui.camera.token) return;
      ui.camera.scanning = false;
      ui.camera.timers.forEach((t) => clearTimeout(t));
      ui.camera.timers = [];
      setScanningUi(false);
      setChecks([false, false, false]);
      if (img) img.classList.remove('is-scanning');
      toast(err.message || 'We could not analyse that photo. Please try again.', 'error');
      if (ui.camera.captured) openConfirmSheet();
    }
  }

  // ---------------------------------------------------------------------------
  // Screen 4 — Skin Analysis Result
  // ---------------------------------------------------------------------------
  function scoreColor(code) {
    if (code === 'excellent') return '#6b8a4c';
    if (code === 'good') return '#7e8f5c';
    if (code === 'fair') return '#b1844f';
    if (code === 'needs_care') return '#a85c3d';
    return scoreColorFromLabel(code);
  }
  function scoreColorFromLabel(label) {
    if (label === 'Excellent') return '#6b8a4c';
    if (label === 'Good') return '#7e8f5c';
    if (label === 'Fair') return '#b1844f';
    return '#a85c3d';
  }

  function renderResult() {
    const a = state.latest_analysis;
    if (!a) { go('home', { replace: true }); return; }
    const r = a.result;
    const score = Math.max(0, Math.min(100, Number(r.skin_health_score) || 0));
    const radius = 53;
    const circ = 2 * Math.PI * radius;
    const dash = circ * (score / 100);
    const ringColor = scoreColor(r.score_code || r.score_label);
    const engineLabel = state.ai?.enabled ? state.ai.engine : 'Local Vision AI v1';
    const qualityNote = r.photo_quality_note ? `<div class="quality-note">${ico('alert')}<span>${e(r.photo_quality_note)}</span></div>` : '';
    const metaBits = [tf('metaSensitivity', { v: r.sensitivity_label }), tf('metaHydration', { v: r.hydration?.label || '' })];
    if (r.uneven_tone_indicated) metaBits.push(tf('metaUneven'));
    setScreen(`
      <section class="screen screen-result">
        <div class="screen-bg bg-result" aria-hidden="true"></div>
        ${statusBar('dark', true)}
        <div class="screen-scroll result-scroll">
          <div class="result-inner">
            <div class="result-top">
              <button class="ghost-back" data-action="go" data-route="home" aria-label="Back to home">${ico('arrowLeft')}</button>
            </div>
            <h1 class="result-title">Your Skin Analysis Result</h1>
            <p class="result-sub">Here's what we found about your skin</p>

            <div class="result-grid">
              <div class="score-card glass-card">
                <div class="score-ring">
                  <svg viewBox="0 0 128 128" aria-hidden="true">
                    <defs>
                      <linearGradient id="scoreGrad" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="${ringColor}"/>
                        <stop offset="1" stop-color="#c9a267"/>
                      </linearGradient>
                    </defs>
                    <circle cx="64" cy="64" r="${radius}" fill="none" stroke="rgba(72,81,54,.12)" stroke-width="10"/>
                    <circle cx="64" cy="64" r="${radius}" fill="none" stroke="url(#scoreGrad)" stroke-width="10" stroke-linecap="round" stroke-dasharray="${dash.toFixed(1)} ${(circ - dash).toFixed(1)}" transform="rotate(-90 64 64)"/>
                    <circle cx="64" cy="64" r="${radius}" fill="none" stroke="rgba(255,248,235,.55)" stroke-width="2" stroke-dasharray="2 7" transform="rotate(-90 64 64)"/>
                  </svg>
                  <div class="score-center"><strong>${score}<small>%</small></strong></div>
                </div>
                <p class="score-label">Skin Health Score</p>
                <p class="score-grade" style="color:${ringColor}">${e(r.score_label)}</p>
              </div>

              <div class="result-facts">
                <div class="fact-group">
                  <h2>Your Skin Type</h2>
                  <div class="fact-row"><span class="fact-check">${ico('check')}</span><span>${e(r.skin_type_label)}</span></div>
                </div>
                <div class="fact-group">
                  <h2>Key Concerns</h2>
                  ${(r.concerns || []).map((c) => `<div class="fact-row"><span class="fact-check">${ico('check')}</span><span>${e(c.label)}</span></div>`).join('')}
                </div>
              </div>
            </div>

            <div class="insights-card glass-card">
              <div class="insights-head"><span class="insights-leaf">${ico('leaf')}</span><h2>Skin Insights</h2></div>
              <p class="insights-text">${e(r.insights)}</p>
              ${(r.observations && r.observations.length) ? `<ul class="obs-list">${r.observations.map((o) => `<li>${e(o)}</li>`).join('')}</ul>` : ''}
              ${qualityNote}
              <div class="insight-meta">${metaBits.map((m) => `<span>${e(m)}</span>`).join('')}</div>
              <p class="engine-note">${ico('sparkles')} ${e(tf('engineNote', { engine: engineLabel, confidence: r.confidence }))}</p>
            </div>

            <button class="btn btn-olive btn-block result-cta" data-action="view-recommendations">
              <span>${tHtml('resultCta')}</span>${ico('arrowRight')}
            </button>
            <p class="fine-print fine-print--center result-fine">${ico('shield')} Patch test new products. See a dermatologist for persistent or severe skin concerns.</p>
          </div>
        </div>
        ${homeIndicator('dark')}
      </section>
    `);
    scrollScreenTop();
  }

  // ---------------------------------------------------------------------------
  // Screen 5 — Personalized Recommendations + full catalogue
  // ---------------------------------------------------------------------------
  async function renderRecommendations(catalogMode) {
    if (catalogMode && !state.products.length) {
      try { await refreshSession(); } catch (err) { /* catalogue loaded with session */ }
    }
    ui.catalogMode = !!catalogMode;
    ui.filter = ui.filter || 'all';
    drawRecommendations();
  }

  function recProductsForView() {
    const filter = ui.filter || 'all';
    const matchFilter = (p) => filter === 'all' || p.filter_group === filter;
    if (ui.catalogMode) {
      const recsMap = new Map(state.recommendations.map((r) => [Number(r.id), r]));
      return state.products.map((p) => {
        const rec = recsMap.get(Number(p.id));
        return { ...p, is_best: rec ? rec.is_best : false, match_score: rec ? rec.match_score : null, _rec: rec || null };
      }).filter(matchFilter);
    }
    // Personalized matches that fit the selected filter chip (eye/scrub live under All).
    return state.recommendations.filter(matchFilter);
  }

  function drawRecommendations() {
    const filter = ui.filter || 'all';
    const catalog = !!ui.catalogMode;
    const items = recProductsForView();
    const filters = [['all', 'All'], ['cleanser', 'Cleanser'], ['moisturizer', 'Moisturizer'], ['serum', 'Serum']];
    const hasRecs = state.recommendations.length > 0 && !!state.latest_analysis;
    const titleSub = catalog ? 'Explore the complete Aveeno collection' : 'Perfectly matched for your skin needs';
    const cardHtml = items.map((p) => {
      const best = p.is_best ? `<span class="best-badge">${ico('star')} ${e(tExact('Best Match'))}</span>` : '';
      return `<article class="product-card glass-card" data-product-id="${p.id}">
        <div class="product-stage">${productImage(p)}</div>
        <div class="product-info">
          <div class="product-badge-row">${best}</div>
          <h3 class="product-name">${e(p.name)}</h3>
          <p class="product-desc">${e(p.card_desc)}</p>
          <button class="btn btn-olive btn-details" data-action="view-product" data-id="${p.id}"><span>View Details</span>${ico('arrowRight')}</button>
        </div>
      </article>`;
    }).join('');
    const empty = `<div class="empty-card glass-card">
      <span class="empty-icon">${ico('leaf')}</span>
      <h3>${e(filter === 'all' ? tExact('No matching products in this view') : tf('noFilterProducts', { filter: tExact(filter === 'cleanser' ? 'Cleanser' : filter === 'moisturizer' ? 'Moisturizer' : 'Serum') }))}</h3>
      <p>${catalog ? 'Try another category filter to explore the collection.' : 'Your current matches do not include this category. Switch to All or explore the full collection.'}</p>
      ${catalog ? `<button class="btn btn-olive btn-sm" data-action="set-filter" data-filter="all">Show all products</button>` : `<button class="btn btn-olive btn-sm" data-action="toggle-catalog">Explore all 15 products</button>`}
    </div>`;
    const footer = catalog
      ? (hasRecs
        ? `<button class="text-link" data-action="back-to-picks">${ico('arrowLeft')} Back to my personalized picks</button>`
        : `<div class="catalog-note glass-card"><span class="quick-icon">${ico('sparkles')}</span><div><strong>Want your own matches?</strong><p>Complete a quick skin analysis and we will shortlist only the Aveeno products that fit your skin.</p><button class="link-btn" data-action="start-analysis">Start Skin Analysis ${ico('arrowRight')}</button></div></div>`)
      : `<button class="text-link" data-action="toggle-catalog">See all 15 Aveeno products ${ico('arrowRight')}</button>`;
    const routineCta = hasRecs
      ? `<button class="btn btn-olive routine-cta" data-action="view-routine"><span>View Morning &amp; Night Routine</span>${ico('arrowRight')}</button>`
      : '';

    setScreen(`
      <section class="screen screen-recs">
        <div class="screen-bg bg-cream" aria-hidden="true"></div>
        ${statusBar('dark')}
        <div class="screen-scroll recs-scroll">
          <div class="recs-inner">
            <div class="recs-top">
              <button class="ghost-back" data-action="go" data-route="home" aria-label="Back to home">${ico('arrowLeft')}</button>
            </div>
            <h1 class="recs-title">${tHtml('recsTitle')}</h1>
            <p class="recs-sub">${titleSub}</p>
            <div class="filter-row" role="tablist" aria-label="Filter products">
              ${filters.map(([key, label]) => `<button class="filter-chip ${filter === key ? 'is-active' : ''}" role="tab" aria-selected="${filter === key}" data-action="set-filter" data-filter="${key}">${label}</button>`).join('')}
            </div>
            ${!catalog && hasRecs ? `<p class="match-count" hidden>${e(tf('matchCount', { n: state.recommendations.length }))}<button class="link-inline" data-action="toggle-catalog">browse all</button></p>` : ''}
            <div class="product-list">${items.length ? cardHtml : empty}</div>
            <div class="recs-footer">${footer}${routineCta}</div>
            <div class="recs-bottom-space"></div>
          </div>
        </div>
        ${bottomNav('products')}
        ${homeIndicator('dark')}
      </section>
    `);
    scrollScreenTop();
  }

  // ---------------------------------------------------------------------------
  // Screen 6 — Daily Routine
  // ---------------------------------------------------------------------------
  async function loadRoutine() {
    try {
      const res = await api('routine_get');
      state.routine = res.routine;
    } catch (err) {
      toast(err.message || 'We could not load your routine.', 'error');
    }
  }

  function routineStepHtml(step, tab) {
    const hasProduct = step.product_id && step.image;
    const isProtectStep = ['Protect', 'Lindungi', 'Proteger', 'Protéger'].includes(step.title);
    const isCleanseStep = ['Cleanse', 'Bersihkan', 'Limpieza', 'Nettoyer'].includes(step.title);
    const imageHtml = hasProduct
      ? productImage(step, 'routine-img')
      : `<span class="routine-placeholder">${ico(isProtectStep ? 'sun' : isCleanseStep ? 'tube' : 'leaf')}</span>`;
    const key = (step.key_ingredients || []).slice(0, 3).join(' · ');
    const why = step.reason || step.note || '';
    return `<li class="routine-step">
      <span class="routine-num">${step.step}</span>
      <div class="routine-tile">${imageHtml}</div>
      <div class="routine-copy">
        <h3>${e(step.title)}</h3>
        <p class="routine-product">${e(step.name)}</p>
        <p class="routine-detail">${key ? `<strong>${e(key)}</strong> · ` : ''}${e(why)}</p>
      </div>
    </li>`;
  }

  function renderRoutine() {
    const routine = state.routine;
    if (!routine) { go('home', { replace: true }); return; }
    const tab = ui.routineTab === 'night' ? 'night' : 'morning';
    const steps = routine[tab] || [];
    const tip = (routine.pro_tips && routine.pro_tips[tab]) || 'Apply products on slightly damp skin for better absorption.';
    const midday = routine.midday || null;
    const midCard = (tab === 'morning' && midday) ? `<div class="sun-reminder glass-card">
        <span class="sun-reminder-icon">${ico('sun')}</span>
        <div><strong>${e(midday.title)} <em>${e(midday.window || 'Midday')}</em></strong><p>${e(midday.note)}</p></div>
      </div>` : '';
    const saved = !!routine.is_saved;
    setScreen(`
      <section class="screen screen-routine">
        <div class="screen-bg bg-cream" aria-hidden="true"></div>
        ${statusBar('dark', true)}
        <div class="screen-scroll routine-scroll">
          <div class="routine-inner">
            <div class="routine-head">
              <button class="ghost-back" data-action="go" data-route="home" aria-label="Back to home">${ico('arrowLeft')}</button>
              <h1>Your Daily Routine</h1>
              <span class="routine-head-spacer"></span>
            </div>
            <div class="routine-tabs" role="tablist" aria-label="Routine time of day">
              <button class="routine-tab ${tab === 'morning' ? 'is-active' : ''}" role="tab" aria-selected="${tab === 'morning'}" data-action="routine-tab" data-tab="morning"><span>Morning</span><i class="tab-emoji tab-emoji--sun">${ICONS.sun}</i></button>
              <button class="routine-tab ${tab === 'night' ? 'is-active' : ''}" role="tab" aria-selected="${tab === 'night'}" data-action="routine-tab" data-tab="night"><span>Night</span><i class="tab-emoji tab-emoji--moon">${ICONS.moon}</i></button>
              <span class="routine-tab-underline ${tab === 'night' ? 'is-night' : ''}"></span>
            </div>
            <ol class="timeline" aria-label="${tab} skincare steps">
              <span class="timeline-line" aria-hidden="true"></span>
              ${steps.map((st) => routineStepHtml(st, tab)).join('')}
            </ol>
            ${midCard}
            <div class="pro-tip glass-card">
              <span class="pro-tip-bulb" aria-hidden="true"><svg viewBox="0 0 64 64"><defs><radialGradient id="bulbG" cx="38%" cy="30%" r="75%"><stop offset="0" stop-color="#fff0b8"/><stop offset=".55" stop-color="#e9b14d"/><stop offset="1" stop-color="#c98c31"/></radialGradient></defs><g stroke="#a66f2a" stroke-width="1.5" stroke-linecap="round"><path d="M32 5v6M13 13l4 4M51 13l-4 4M7 30h6M51 30h6" fill="none"/></g><path d="M22 37c-4-3-6-7-6-12a16 16 0 1 1 32 0c0 5-2 9-6 12-2 2-3 4-3 6H25c0-2-1-4-3-6Z" fill="url(#bulbG)" stroke="#a66f2a" stroke-width="1.8"/><path d="M25 49h14M27 54h10" stroke="#7c6c5a" stroke-width="4" stroke-linecap="round"/><path d="M24 28c1-6 5-10 11-11" fill="none" stroke="#fff8dd" stroke-width="3" stroke-linecap="round" opacity=".8"/></svg></span>
              <div><h3>Pro Tip</h3><p>${e(tip)}</p></div>
            </div>
            <button class="btn btn-olive btn-block save-routine" data-action="save-routine">${saved ? 'Routine Saved' : 'Save My Routine'}${saved ? ico('check') : ''}</button>
            <p class="fine-print fine-print--center">${ico('sun')} Sunscreen reminder: reapply every 2 hours outdoors and after swimming or sweating.</p>
            <div class="routine-bottom-space"></div>
          </div>
        </div>
        ${homeIndicator('dark')}
      </section>
    `);
    scrollScreenTop();
  }

  async function saveRoutine(btn) {
    if (!state.latest_analysis) { toast('Complete a skin analysis before saving a routine.', 'error'); return; }
    if (btn && btn.disabled) return;
    setBtnBusy(btn, true, 'Saving routine…');
    try {
      const res = await api('routine_save', {}, 'POST');
      state.routine = res.routine;
      toast('Your routine is saved. Your skin journey starts here.', 'success');
      clearTimeout(ui.navTimer);
      ui.navTimer = setTimeout(() => { if (parseRoute().name === 'routine') go('closing'); }, 750);
    } catch (err) {
      toast(err.message || 'We could not save your routine. Please try again.', 'error');
      setBtnBusy(btn, false);
    }
  }

  // ---------------------------------------------------------------------------
  // Screen 7 — Ingredient Compatibility
  // ---------------------------------------------------------------------------
  async function checkCompatibility(ids, silent = false) {
    if (!silent) renderLoadingLess();
    const res = await api('compatibility_check', { product_ids: ids }, 'POST');
    state.compatibility = res.compatibility;
    return res.compatibility;
  }

  function renderLoadingLess() { /* the sheet button handles its own busy state */ }

  async function openCompatSheet() {
    const current = state.compatibility;
    const defaultA = current?.products?.[0]?.id || 3;
    const defaultB = current?.products?.[1]?.id || 15;
    const options = (selected) => state.products.map((p) => `<option value="${p.id}" ${Number(p.id) === Number(selected) ? 'selected' : ''}>${e(p.name.replace('Aveeno ', ''))}</option>`).join('');
    openSheet(`
      <div class="sheet compat-sheet" role="dialog" aria-modal="true" aria-label="Try another combination">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">INGREDIENT CHECKER</p>
          <h2 class="sheet-title">Try Another Combination</h2>
          <p class="sheet-sub">Choose two different Aveeno products. We compare their active and supporting ingredients against your profile.</p>
          <form data-form="compat" novalidate>
            <div class="compat-picker">
              <div class="compat-pick">
                <label for="compat-a">Product A</label>
                <div class="compat-pick-preview"><span id="compat-preview-a">${productImage(byId(defaultA), 'compat-pick-img')}</span></div>
                <select class="input select-input" id="compat-a" name="product_a">${options(defaultA)}</select>
              </div>
              <span class="compat-pick-plus">+</span>
              <div class="compat-pick">
                <label for="compat-b">Product B</label>
                <div class="compat-pick-preview"><span id="compat-preview-b">${productImage(byId(defaultB), 'compat-pick-img')}</span></div>
                <select class="input select-input" id="compat-b" name="product_b">${options(defaultB)}</select>
              </div>
            </div>
            <details class="compat-third" ${current?.products?.[2] ? 'open' : ''}>
              <summary>${ico('flask')} Add a third product <small>optional</small></summary>
              <select class="input select-input" id="compat-c" name="product_c" aria-label="Optional third product">
                <option value="">No third product — compare two</option>
                ${options(current?.products?.[2]?.id || '')}
              </select>
            </details>
            <div class="form-error" data-form-error role="alert"></div>
            <button class="btn btn-olive btn-block" type="submit"><span class="btn-label">Check Compatibility</span>${ico('flask')}</button>
          </form>
          <p class="fine-print">${ico('info')} Results are based on the reference formulas, active ingredients and your saved skin profile. They are guidance, not a guarantee of tolerance.</p>
        </div>
      </div>
    `, { name: 'compat' });
  }

  function bindCompatSelects() {
    const a = $('#compat-a');
    const b = $('#compat-b');
    if (!a || !b) return;
    const update = (select, target) => {
      const p = byId(select.value);
      const holder = $(target);
      if (holder && p) holder.innerHTML = productImage(p, 'compat-pick-img');
    };
    a.addEventListener('change', () => update(a, '#compat-preview-a'));
    b.addEventListener('change', () => update(b, '#compat-preview-b'));
  }

  async function submitCompat(form) {
    const a = Number(form.product_a.value);
    const b = Number(form.product_b.value);
    const c = form.product_c ? Number(form.product_c.value) : 0;
    const errBox = $('[data-form-error]', form);
    errBox.textContent = '';
    if (!a || !b || a === b) { showFormError(errBox, 'Please choose two different products.'); return; }
    if (c && (c === a || c === b)) { showFormError(errBox, 'Choose a third product that is different from A and B.'); return; }
    const ids = c ? [a, b, c] : [a, b];
    const btn = $('button[type="submit"]', form);
    setBtnBusy(btn, true, 'Checking…');
    try {
      await checkCompatibility(ids);
      closeSheet(true);
      renderCompatibility();
      scrollScreenTop();
    } catch (err) {
      showFormError(errBox, err.message || 'We could not check that combination. Please try again.');
      setBtnBusy(btn, false);
    }
  }

  function renderCompatibility() {
    const comp = state.compatibility;
    if (!comp || !comp.products || comp.products.length < 2) {
      // Fallback: fetch default synchronously through the route; render a harmless loading state if somehow absent.
      setScreen(`<section class="screen screen-compat"><div class="screen-bg bg-cream"></div>${statusBar('dark')}<div class="center-load"><div class="boot-dots"><i></i><i></i><i></i></div><p>Checking ingredient compatibility…</p></div></section>`);
      checkCompatibility([3, 15], true).then(() => { if (parseRoute().name === 'compatibility') renderCompatibility(); }).catch(() => {});
      return;
    }
    const pairItems = comp.products.map((p, i) => `${i > 0 ? '<span class="pair-plus" aria-hidden="true">+</span>' : ''}<div class="pair-item">
        <div class="pair-tile">${productImage(p)}</div>
        <p class="pair-name"><span>Aveeno</span>${e(p.short_name)}</p>
      </div>`).join('');
    const status = comp.status || 'compatible';
    const iconName = status === 'compatible' ? 'check' : status === 'caution' ? 'alert' : 'x';
    const cautionSet = new Set(comp.cautions || []);
    const whyRows = (comp.reasons || []).map((reason) => {
      const isCaution = cautionSet.has(reason);
      return `<li class="${isCaution ? 'why-item why-item--caution' : 'why-item'}"><span class="why-check ${isCaution ? 'why-check--caution' : ''}">${ico(isCaution ? 'alert' : 'check')}</span><span>${e(reason)}</span></li>`;
    }).join('');
    setScreen(`
      <section class="screen screen-compat">
        <div class="screen-bg bg-cream" aria-hidden="true"></div>
        ${statusBar('dark')}
        <div class="screen-scroll compat-scroll">
          <div class="compat-inner">
            <div class="compat-head">
              <button class="ghost-back" data-action="go" data-route="home" aria-label="Back to home">${ico('arrowLeft')}</button>
              <h1>Ingredient Compatibility</h1>
            </div>
            <p class="compat-sub">${tHtml('compatSub')}</p>
            <div class="compat-pair ${comp.products.length > 2 ? 'compat-pair--three' : ''}">
              ${pairItems}
            </div>
            <div class="compat-status compat-status--${status} glass-card" role="status">
              <div class="compat-status-head">
                <div class="compat-badge-icon">${ico(iconName)}</div>
                <h2>${e(comp.title || (status === 'compatible' ? 'Compatible!' : status === 'caution' ? 'Use With Caution' : 'Not Recommended'))}</h2>
              </div>
              <p>${e(comp.message)}</p>
            </div>
            <h3 class="why-title">Why?</h3>
            <ul class="why-list glass-card">${whyRows}</ul>
            <button class="btn btn-olive btn-block compat-cta" data-action="try-another">Try Another Combination</button>
            <p class="fine-print fine-print--center">${ico('shield')} Patch test first. Stop using any product that stings, burns or causes a rash.</p>
          </div>
        </div>
        ${homeIndicator('dark')}
      </section>
    `);
  }

  // ---------------------------------------------------------------------------
  // Screen 8 — Closing / Explore Products
  // ---------------------------------------------------------------------------
  function renderClosing() {
    setScreen(`
      <section class="screen screen-closing">
        <div class="screen-bg bg-closing" aria-hidden="true"></div>
        ${statusBar('dark')}
        <div class="closing-content">
          <h1 class="closing-logo">Aveeno<sup>®</sup></h1>
          <div class="closing-heart">${ico('heart')}</div>
          <h2 class="closing-title">${tHtml('closingTitle')}</h2>
          <p class="closing-text">${tHtml('closingText')}</p>
          <button class="btn btn-olive closing-btn" data-action="explore-more"><span>Explore More Products</span>${ico('arrowRight')}</button>
        </div>
        ${homeIndicator('dark')}
      </section>
    `);
  }

  // ---------------------------------------------------------------------------
  // Profile sheet (account, skin profile edit, history, privacy)
  // ---------------------------------------------------------------------------
  async function openProfileSheet() {
    ui.profileEditing = false;
    openSheet(`
      <div class="sheet profile-sheet" role="dialog" aria-modal="true" aria-label="Your skin profile">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body"><div class="sheet-loading"><div class="boot-dots"><i></i><i></i><i></i></div><p>Loading your profile…</p></div></div>
      </div>
    `, { name: 'profile' });
    try {
      const [overview] = await Promise.all([api('account_overview'), refreshSession().catch(() => null)]);
      if (ui.sheet !== 'profile') return;
      drawProfileSheet(overview);
    } catch (err) {
      closeSheet(true);
      toast(err.message || 'We could not load your profile.', 'error');
    }
  }

  function drawProfileSheet(overview) {
    const profile = state.profile || {};
    const concerns = Array.isArray(profile.concerns) ? profile.concerns : [];
    const concernChoices = [
      ['dryness', 'Dryness'], ['oiliness', 'Oiliness'], ['acne', 'Blemishes'], ['redness', 'Redness'],
      ['uneven_tone', 'Uneven tone'], ['dullness', 'Dullness'], ['texture', 'Texture'], ['fine_lines', 'Fine lines'], ['eye_area', 'Eye area'],
    ];
    const analyses = overview.analyses || [];
    const routines = overview.routines || [];
    const analysisRows = analyses.length
      ? analyses.map((a) => `<div class="history-row">
          <span class="history-score" style="border-color:${scoreColor(a.score_code || a.score_label)}">${e(a.score)}<small>%</small></span>
          <div class="history-copy"><strong>${e(tf('profileHistorySkin', { skin: a.skin_type, label: a.score_label }))}</strong><small>${e(tf('profileHistoryDate', { date: fmtDateTime(a.created_at), engine: a.engine === 'local-vision-v1' ? tf('engineLocal') : tf('engineAI') }))}</small></div>
          <button class="mini-icon-btn" data-action="view-photo" data-id="${a.id}" aria-label="View analysis photo">${ico('camera')}</button>
          <button class="mini-icon-btn mini-icon-btn--danger" data-action="delete-analysis" data-id="${a.id}" aria-label="Delete analysis">${ico('trash')}</button>
        </div>`).join('')
      : `<p class="history-empty">No skin analyses yet. Your results will appear here.</p>`;
    const routineRows = routines.length
      ? routines.map((r) => `<div class="history-row">
          <span class="history-score history-score--routine">${ico('calendar')}</span>
          <div class="history-copy"><strong>${e(tf('profileRoutineSummary', { m: r.morning_steps, n: r.night_steps }))}</strong><small>${r.midday ? e(tf('profileRoutineSaved', { date: fmtDateTime(r.updated_at), midday: r.midday })) : e(tf('profileRoutineSaved', { date: fmtDateTime(r.updated_at), midday: '—' }))}</small></div>
          <button class="mini-icon-btn mini-icon-btn--danger" data-action="delete-routine" data-id="${r.id}" aria-label="Delete saved routine">${ico('trash')}</button>
        </div>`).join('')
      : `<p class="history-empty">No saved routines yet. Build your routine after a skin analysis and tap “Save My Routine”.</p>`;

    const skinLabel = ({ normal: 'Normal', dry: 'Dry', oily: 'Oily', combination: 'Combination' })[profile.skin_type] || '—';
    const sensLabel = ({ low: 'Low', moderate: 'Moderate', high: 'High' })[profile.sensitivity] || '—';
    const summaryHtml = `
          <section class="profile-summary" data-profile-summary ${ui.profileEditing ? 'hidden' : ''}>
            <div class="profile-summary-head">
              <h3 class="section-mini-title">${ico('leaf')} Skin Profile</h3>
              <button class="btn btn-outline btn-sm profile-edit-btn" type="button" data-action="edit-profile">${ico('edit')} Edit Skin Profile</button>
            </div>
            <div class="profile-summary-grid">
              <div class="profile-summary-item"><span>Skin type</span><strong>${e(skinLabel)}</strong></div>
              <div class="profile-summary-item"><span>Sensitivity</span><strong>${e(sensLabel)}</strong></div>
            </div>
          </section>`;

    const html = `
      <div class="sheet profile-sheet" role="dialog" aria-modal="true" aria-label="Your skin profile">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <div class="profile-head">
            <div class="profile-avatar">${e((state.user?.name || 'A').trim().charAt(0).toUpperCase())}</div>
            <div><p class="eyebrow">YOUR ACCOUNT</p><h2 class="sheet-title sheet-title--sm">${e(state.user?.name || '')}</h2><p class="profile-email">${e(state.user?.email || '')}</p></div>
          </div>

          ${summaryHtml}

          <form data-form="profile" class="profile-form" novalidate ${ui.profileEditing ? '' : 'hidden'}>
            <h3 class="section-mini-title">${ico('leaf')} Skin Profile</h3>
            <div class="field-row">
              <div class="field"><label for="pf-skin">Skin type</label><select class="input select-input" id="pf-skin" name="skin_type">${[['normal', 'Normal'], ['dry', 'Dry'], ['oily', 'Oily'], ['combination', 'Combination']].map(([v, l]) => `<option value="${v}" ${profile.skin_type === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
              <div class="field"><label for="pf-sens">Sensitivity</label><select class="input select-input" id="pf-sens" name="sensitivity">${[['low', 'Low'], ['moderate', 'Moderate'], ['high', 'High']].map(([v, l]) => `<option value="${v}" ${profile.sensitivity === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
            </div>
            <div class="field">
              <label>Concerns</label>
              <div class="choice-row choice-row--wrap">
                ${concernChoices.map(([v, l]) => `<label class="choice-chip choice-chip--sm"><input type="checkbox" name="concerns" value="${v}" ${concerns.includes(v) ? 'checked' : ''}><span>${l}</span></label>`).join('')}
              </div>
            </div>
            <div class="field"><label for="pf-allergies">Allergies / ingredients to avoid</label><input class="input" id="pf-allergies" name="allergies" type="text" maxlength="500" value="${e(profile.allergies || '')}" placeholder="e.g. salicylic acid, soy, fragrance"></div>
            <div class="field"><label for="pf-irritation">Previous irritation from skincare</label><input class="input" id="pf-irritation" name="irritation_history" type="text" maxlength="500" value="${e(profile.irritation_history || '')}" placeholder="Optional"></div>
            <p class="fine-print">${ico('info')} Saving your profile refreshes your latest analysis insights, matches and routine using the same photo measurements. No new photo is taken.</p>
            <div class="form-error" data-form-error role="alert"></div>
            <button class="btn btn-olive btn-block" type="submit"><span class="btn-label">Save Profile</span>${ico('check')}</button>
          </form>

          <section class="profile-section">
            <h3 class="section-mini-title">${ico('sparkles')} Analysis History</h3>
            <div class="history-list">${analysisRows}</div>
          </section>

          <section class="profile-section">
            <h3 class="section-mini-title">${ico('calendar')} Saved Routines</h3>
            <div class="history-list">${routineRows}</div>
          </section>

          <section class="profile-section profile-privacy">
            <h3 class="section-mini-title">${ico('shield')} Privacy &amp; Data</h3>
            <p class="privacy-note">Your face photos are stored privately outside the public web folder and are only visible to your logged-in account. You can delete individual analyses and photos, saved routines, or your entire account below.</p>
          </section>

          <section class="profile-section profile-language">
            <h3 class="section-mini-title">${ico('globe')} Language</h3>
            <form data-form="language" class="language-form" novalidate>
              <div class="language-row">
                <select class="input select-input" id="pf-language" name="language" aria-label="Language">
                  ${(I18N.languages || []).map((l) => `<option value="${e(l.code)}" ${(profile.language || 'en') === l.code ? 'selected' : ''}>${e(l.native || l.label)}</option>`).join('')}
                </select>
                <button class="btn btn-olive btn-sm language-save" type="submit"><span class="btn-label">Save</span>${ico('check')}</button>
              </div>
              <div class="form-error" data-form-error role="alert"></div>
              <p class="fine-print">${ico('globe')} Choose the language used across the app. This setting is saved separately from your skin profile.</p>
            </form>
          </section>

          <div class="profile-actions">
            <button class="btn btn-outline btn-sm" data-action="logout">${ico('logout')} Log Out</button>
            <button class="btn btn-danger-soft btn-sm" data-action="open-delete-account">${ico('trash')} Delete Account &amp; Data</button>
          </div>
        </div>
      </div>`;
    openSheet(html, { name: 'profile' });
  }

  async function submitProfile(form) {
    const errBox = $('[data-form-error]', form);
    errBox.textContent = '';
    const concerns = $$('input[name="concerns"]:checked', form).map((i) => i.value);
    const payload = {
      skin_type: form.skin_type.value,
      sensitivity: form.sensitivity.value,
      concerns,
      allergies: form.allergies.value.trim(),
      irritation_history: form.irritation_history.value.trim(),
    };
    const btn = $('button[type="submit"]', form);
    setBtnBusy(btn, true, 'Saving profile…');
    try {
      const res = await api('profile_save', payload, 'POST');
      state.profile = res.profile;
      if (res.latest_analysis) state.latest_analysis = res.latest_analysis;
      if (Array.isArray(res.recommendations)) state.recommendations = res.recommendations;
      if ('routine' in res) state.routine = res.routine;
      state.compatibility = null;
      toast(res.recomputed ? 'Profile saved. Your insights, matches and routine have been refreshed.' : 'Skin profile saved.', 'success');
      // Close and re-render the current view so updated insights, matches and routine are shown.
      ui.profileEditing = false;
      closeSheet(true);
      if (['result', 'recommendations', 'routine', 'home', 'compatibility'].includes(parseRoute().name)) handleRoute();
    } catch (err) {
      showFormError(errBox, err.message || 'We could not save your profile.');
      setBtnBusy(btn, false);
    }
  }

  async function submitLanguageForm(form) {
    const errBox = $('[data-form-error]', form);
    errBox.textContent = '';
    const btn = $('button[type="submit"]', form);
    const previous = state.profile || {};
    const newLang = normalizeLang(form.language.value);
    if (newLang === normalizeLang(previous.language || 'en')) {
      closeSheet(true);
      return;
    }
    setBtnBusy(btn, true, 'Saving…');
    try {
      const res = await api('profile_save', {
        skin_type: previous.skin_type,
        sensitivity: previous.sensitivity,
        concerns: previous.concerns || [],
        allergies: previous.allergies || '',
        irritation_history: previous.irritation_history || '',
        language: newLang,
      }, 'POST');
      state.profile = res.profile;
      setLanguage(res.profile?.language || newLang);
      if (res.latest_analysis) state.latest_analysis = res.latest_analysis;
      if (Array.isArray(res.recommendations)) state.recommendations = res.recommendations;
      if ('routine' in res) state.routine = res.routine;
      state.compatibility = null;
      closeSheet(true);
      toast('Language saved.', 'success');
      if (['home', 'result', 'recommendations', 'routine', 'compatibility'].includes(parseRoute().name)) handleRoute();
    } catch (err) {
      showFormError(errBox, err.message || 'We could not save your profile.');
      setBtnBusy(btn, false);
    }
  }

  function openDeleteAccountSheet() {
    openSheet(`
      <div class="sheet confirm-sheet" role="dialog" aria-modal="true" aria-label="Delete account">
        <div class="sheet-handle"></div>
        <button class="sheet-close" data-action="close-sheet" aria-label="Close">${ico('x')}</button>
        <div class="sheet-body">
          <p class="eyebrow">PRIVACY &amp; DATA</p>
          <h2 class="sheet-title">Delete your account?</h2>
          <p class="sheet-sub">This permanently removes your account, skin profile, analysis photos, results, saved routines and compatibility history. This cannot be undone.</p>
          <form data-form="delete-account" novalidate>
            <div class="field"><label for="del-password">Confirm with your password</label><input class="input" id="del-password" name="password" type="password" autocomplete="current-password" placeholder="Your password"></div>
            <div class="form-error" data-form-error role="alert"></div>
            <div class="confirm-actions">
              <button class="btn btn-outline" type="button" data-action="open-profile">Keep my account</button>
              <button class="btn btn-danger" type="submit"><span class="btn-label">Delete Everything</span>${ico('trash')}</button>
            </div>
          </form>
        </div>
      </div>
    `, { name: 'delete-account', focus: '#del-password' });
  }

  async function submitDeleteAccount(form) {
    const errBox = $('[data-form-error]', form);
    errBox.textContent = '';
    const password = form.password.value;
    if (!password) { showFormError(errBox, 'Enter your password to confirm.'); return; }
    const btn = $('button[type="submit"]', form);
    setBtnBusy(btn, true, 'Deleting…');
    try {
      const res = await api('account_delete', { password }, 'POST', { allow401: true });
      state.csrf = res.csrf || state.csrf;
      closeSheet(true);
      state.user = null; state.profile = null; state.latest_analysis = null; state.recommendations = []; state.routine = null; state.compatibility = null;
      setLanguage('en');
      go('auth', { replace: true });
      toast('Your account and all stored data have been deleted.', 'success');
    } catch (err) {
      showFormError(errBox, err.message || 'We could not delete your account.');
      setBtnBusy(btn, false);
    }
  }

  async function deleteAnalysis(id) {
    const ask = 'Delete this skin analysis, its result, its photo and the routine built from it?';
    if (!window.confirm(translatePhrase(ask) ?? ask)) return;
    try {
      const res = await api('analysis_delete', { id }, 'POST');
      await refreshSession().catch(() => null);
      closeSheet(true);
      toast('Analysis, photo and linked routine deleted.', 'success');
      handleRoute();
      return res;
    } catch (err) { toast(err.message || 'We could not delete that analysis.', 'error'); }
  }

  async function deleteRoutine(id) {
    const ask = 'Delete this saved routine from your history?';
    if (!window.confirm(translatePhrase(ask) ?? ask)) return;
    try {
      await api('routine_delete', { id }, 'POST');
      await refreshSession().catch(() => null);
      const overview = await api('account_overview');
      if (ui.sheet === 'profile') drawProfileSheet(overview);
      toast('Saved routine deleted.', 'success');
      if (parseRoute().name === 'routine') { if (state.latest_analysis) { await loadRoutine(); renderRoutine(); } else handleRoute(); }
    } catch (err) { toast(err.message || 'We could not delete that routine.', 'error'); }
  }

  // ---------------------------------------------------------------------------
  // Misc render helpers
  // ---------------------------------------------------------------------------
  function renderLoadingScreen(kind) {
    setScreen(`
      <section class="screen screen-compat">
        <div class="screen-bg bg-cream" aria-hidden="true"></div>
        ${statusBar('dark')}
        <div class="center-load"><div class="boot-dots"><i></i><i></i><i></i></div><p>Checking ingredient compatibility…</p></div>
      </section>
    `);
  }

  // ---------------------------------------------------------------------------
  // Event delegation
  // ---------------------------------------------------------------------------
  app.addEventListener('click', async (ev) => {
    const target = ev.target.closest('[data-action]');
    if (!target) return;
    const action = target.dataset.action;
    // Let enabled links / form submits behave naturally.
    if (target.tagName === 'A') return;

    switch (action) {
      case 'close-sheet': closeSheet(); break;
      case 'toggle-password': {
        const control = target.closest('.password-control');
        const input = control && control.querySelector('input');
        if (!input) break;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        target.setAttribute('aria-pressed', show ? 'true' : 'false');
        const label = show ? 'Hide password' : 'Show password';
        target.setAttribute('aria-label', translatePhrase(label) ?? label);
        target.innerHTML = ico(show ? 'eyeOff' : 'eye');
        try { input.focus({ preventScroll: true }); input.setSelectionRange(input.value.length, input.value.length); } catch (err) { input.focus(); }
        break;
      }
      case 'open-auth': {
        const mode = target.dataset.mode || 'login';
        if (target.classList.contains('auth-btn') && !target.dataset.animating) {
          // Play the green ink ripple on the Log In / Create Account button before the sheet slides up.
          target.dataset.animating = '1';
          target.classList.remove('is-pressed');
          void target.offsetWidth;
          target.classList.add('is-pressed');
          setTimeout(() => {
            target.classList.remove('is-pressed');
            delete target.dataset.animating;
          }, 800);
          // Let the green ink wave fill the button first, then slide the sheet up.
          setTimeout(() => openAuthSheet(mode), 430);
        } else if (!target.classList.contains('auth-btn')) {
          openAuthSheet(mode);
        }
        break;
      }
      case 'switch-auth': openAuthSheet(target.dataset.mode || 'login'); break;
      case 'go':
      case 'nav': {
        const route = target.dataset.route || 'home';
        if (route === 'routine' && !state.latest_analysis) { toast('Start with a quick skin analysis to build your daily routine.'); go('analysis'); break; }
        go(route);
        break;
      }
      case 'sheet-go': {
        const route = target.dataset.route || 'home';
        closeSheet(true);
        go(route);
        break;
      }
      case 'start-analysis': closeSheet(true); go('analysis'); break;
      case 'leave-analysis':
        if (ui.camera.scanning) { toast('Hold on — your analysis is still running.', 'info'); break; }
        go('home');
        break;
      case 'open-profile': openProfileSheet(); break;
      case 'edit-profile': {
        ui.profileEditing = true;
        const sheet = target.closest('.sheet') || app;
        const summary = $('[data-profile-summary]', sheet);
        const form = $('[data-form="profile"]', sheet);
        if (summary) summary.hidden = true;
        if (form) {
          form.hidden = false;
          const first = $('#pf-skin', form);
          if (first) { try { first.focus({ preventScroll: true }); } catch (err) { first.focus(); } }
        }
        break;
      }
      case 'open-tips': openTipsSheet(); break;
      case 'open-quick-access': openQuickSheet(); break;
      case 'open-notifications': openNotificationsSheet(); break;
      case 'quick-tool': {
        const tool = target.dataset.tool;
        closeSheet(true);
        handleQuickTool(tool);
        break;
      }
      case 'set-filter': {
        ui.filter = target.dataset.filter || 'all';
        drawRecommendations();
        break;
      }
      case 'toggle-catalog':
        ui.filter = 'all';
        go('recommendations?catalog=1');
        break;
      case 'back-to-picks':
        ui.filter = 'all';
        go('recommendations');
        break;
      case 'view-routine':
        go('routine');
        break;
      case 'view-product': openProductSheet(Number(target.dataset.id)); break;
      case 'view-recommendations':
        ui.filter = 'all';
        ui.catalogMode = false;
        go('recommendations');
        break;
      case 'explore-more':
        ui.filter = 'all';
        go('recommendations?catalog=1');
        break;
      case 'routine-tab':
        ui.routineTab = target.dataset.tab === 'night' ? 'night' : 'morning';
        renderRoutine();
        break;
      case 'save-routine': saveRoutine(target); break;
      case 'try-another': openCompatSheet(); setTimeout(bindCompatSelects, 60); break;
      case 'enable-camera': startCamera(); break;
      case 'capture-photo': captureFromVideo(); break;
      case 'retake-photo': retakePhoto(); break;
      case 'upload-photo': openPhotoFilePicker(); break;
      case 'view-photo': {
        const id = target.dataset.id;
        if (id) window.open('api.php?action=analysis_photo&id=' + encodeURIComponent(id), '_blank', 'noopener');
        break;
      }
      case 'delete-analysis': deleteAnalysis(Number(target.dataset.id)); break;
      case 'delete-routine': deleteRoutine(Number(target.dataset.id)); break;
      case 'open-delete-account': openDeleteAccountSheet(); break;
      case 'logout': logout(); break;
      default: break;
    }
  });

  app.addEventListener('submit', async (ev) => {
    const form = ev.target.closest('form[data-form]');
    if (!form) return;
    ev.preventDefault();
    const kind = form.dataset.form;
    if (kind === 'auth') return submitAuth(form);
    if (kind === 'analysis-confirm') {
      const concerns = $$('input[name="concerns"]:checked', form).map((i) => i.value);
      const skinEl = $('input[name="skin_type"]:checked', form);
      const sensEl = $('input[name="sensitivity"]:checked', form);
      const errBox = $('[data-form-error]', form);
      if (!skinEl || !sensEl) { showFormError(errBox, 'Please choose your skin type and sensitivity.'); return; }
      const profile = {
        skin_type: skinEl.value,
        sensitivity: sensEl.value,
        concerns,
        allergies: String(form.allergies.value || '').trim(),
        irritation_history: String(form.irritation_history.value || '').trim(),
      };
      const btn = $('button[type="submit"]', form);
      setBtnBusy(btn, true, 'Starting analysis…');
      runAnalysis(profile);
      return;
    }
    if (kind === 'profile') return submitProfile(form);
    if (kind === 'language') return submitLanguageForm(form);
    if (kind === 'compat') return submitCompat(form);
    if (kind === 'delete-account') return submitDeleteAccount(form);
  });

  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') {
      const root = $('#sheet-root');
      if (root && root.firstElementChild) closeSheet();
    }
  });

  // ---------------------------------------------------------------------------
  // Boot
  // ---------------------------------------------------------------------------
  async function boot() {
    window.addEventListener('hashchange', handleRoute);
    try {
      const data = await api('session', null, 'GET', { allow401: true });
      applySession(data);
    } catch (err) {
      app.innerHTML = `<div class="boot boot--error"><div class="boot-logo">Aveeno<span>®</span></div><p>${e(err.message || 'We could not start the app.')}</p><button class="btn btn-espresso" onclick="location.reload()">Try Again</button></div>`;
      return;
    }
    if (!location.hash || location.hash === '#/' || location.hash === '#') {
      history.replaceState(null, '', state.user ? '#/home' : '#/auth');
    }
    handleRoute();
  }

  boot();
})();
