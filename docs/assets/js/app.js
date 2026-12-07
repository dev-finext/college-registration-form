(() => {
  'use strict';

  const CFG = window.APP_CONFIG;
  const STORAGE_KEY = 'cfm-registration-v1';
  const TTL_MS = CFG.storageTtlDays * 24 * 60 * 60 * 1000;

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

  const form = $('#regForm');
  const steps = $$('.step', form);
  const state = { step: 0, maxStep: 0, data: {}, signature: null };

  // לינק ייעודי לשלוחה (/jerusalem בשרת, ?branch=jerusalem בדמו) נועל את השלוחה
  const urlBranch = CFG.lockedBranch || new URLSearchParams(location.search).get('branch');
  const lockedBranch = CFG.branches.find(b => b.id === urlBranch) || null;

  /* ---------- עזרי תאריך ---------- */
  const pad = n => String(n).padStart(2, '0');
  const isoToday = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
  const heDate = iso => { if (!iso) return '—'; const [y, m, d] = iso.split('-'); return `${d}/${m}/${y}`; };
  const parseDate = iso => iso ? new Date(iso + 'T00:00:00') : null;
  const yearsBetween = (a, b) => (b - a) / (365.25 * 24 * 3600 * 1000);

  /* ---------- שדות תאריך בפורמט dd/mm/yyyy קבוע ----------
     הדפדפן מציג <input type="date"> לפי אזור הדפדפן (mm/dd/yyyy אצל חלק
     מהמשתמשים), בלי אפשרות לקבוע את הסדר מהעמוד. השדה עצמו הוא טקסט חופשי
     עם מסכה שמזינה רק dd/mm/yyyy; הערך הפנימי (ISO) נשמר ב-dataset.iso
     ומשם קוראים אותו readForm/writeForm, כך שכל שאר הקוד (בדיקות עקביות,
     סיכום, שליחה לשרת) ממשיך לעבוד על ISO בדיוק כמו קודם. */
  function isValidCalendarDate(dd, mm, yyyy) {
    const d = new Date(yyyy, mm - 1, dd);
    return d.getFullYear() === yyyy && d.getMonth() === mm - 1 && d.getDate() === dd && yyyy >= 1900 && yyyy <= 2100;
  }

  function formatDateInput(el) {
    const digits = el.value.replace(/\D/g, '').slice(0, 8);
    el.value = digits.length <= 2 ? digits
      : digits.length <= 4 ? `${digits.slice(0, 2)}/${digits.slice(2)}`
      : `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
    if (digits.length === 8) {
      const dd = +digits.slice(0, 2), mm = +digits.slice(2, 4), yyyy = +digits.slice(4, 8);
      el.dataset.iso = isValidCalendarDate(dd, mm, yyyy) ? `${digits.slice(4, 8)}-${digits.slice(2, 4)}-${digits.slice(0, 2)}` : '';
    } else {
      el.dataset.iso = '';
    }
  }

  /* ---------- בדיקות תקינות ---------- */
  function isValidIsraeliId(raw) {
    const id = String(raw || '').trim();
    if (!/^\d{5,9}$/.test(id)) return false;
    const padded = id.padStart(9, '0');
    let sum = 0;
    for (let i = 0; i < 9; i++) {
      let n = Number(padded[i]) * ((i % 2) + 1);
      if (n > 9) n -= 9;
      sum += n;
    }
    return sum % 10 === 0;
  }
  const digits = v => String(v || '').replace(/[\s\-()]/g, '');

  const RULES = {
    id: v => isValidIsraeliId(v) || 'מספר תעודת הזהות אינו תקין (ספרת ביקורת שגויה)',
    he: v => /^[֐-׿\s'"\-׳״]+$/.test(v) || 'יש להזין אותיות בעברית בלבד',
    en: v => /^[A-Za-z\s'\-]+$/.test(v) || 'Please use English letters only',
    mobile: v => /^05\d{8}$/.test(digits(v)) || 'מספר נייד לא תקין (לדוגמה 050-1234567)',
    phone: v => /^0\d{8,9}$/.test(digits(v)) || 'מספר טלפון לא תקין',
    email: v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) || 'כתובת דוא"ל לא תקינה',
    zip: v => /^\d{7}$/.test(v) || 'מיקוד צריך להכיל 7 ספרות',
    address: v => /^[֐-׿0-9\s'".\/-]+$/.test(v) || 'יש להזין אותיות בעברית בלבד'
  };

  // בדיקות עקביות בין שדות, לפי שלב
  const CROSS_CHECKS = {
    1: d => {
      const errs = [];
      const birth = parseDate(d.birthDate), now = new Date();
      if (birth) {
        const age = yearsBetween(birth, now);
        if (age < 18) errs.push(['birthDate', 'יש להיות בן/בת 18 ומעלה כדי להירשם']);
        else if (age > 90) errs.push(['birthDate', 'יש לבדוק את תאריך הלידה']);
      }
      const aliyah = parseDate(d.aliyahDate);
      if (birth && aliyah && isVisible('aliyahDate') && aliyah < birth) errs.push(['aliyahDate', 'תאריך העלייה מוקדם מתאריך הלידה']);
      return errs;
    },
    2: d => {
      const errs = [];
      if (!isVisible('enlistDate')) return errs;
      const birth = parseDate(d.birthDate), enlist = parseDate(d.enlistDate), release = parseDate(d.releaseDate);
      if (birth && enlist && yearsBetween(birth, enlist) < 16) errs.push(['enlistDate', 'תאריך הגיוס לא מתאים לתאריך הלידה']);
      if (enlist && release && release <= enlist) errs.push(['releaseDate', 'תאריך השחרור חייב להיות אחרי תאריך הגיוס']);
      return errs;
    }
  };

  /* ---------- איסוף ושחזור נתונים ---------- */
  function readForm() {
    const data = {};
    for (const el of form.elements) {
      // Files never go through the JSON autosave payload or the plain-field
      // part of the submit body - they're read straight off the inputs and
      // appended to the FormData separately (see buildFormData).
      if (!el.name || el.name === 'website' || el.type === 'file') continue;
      if (el.type === 'checkbox') data[el.name] = el.checked;
      else if (el.type === 'radio') { if (el.checked) data[el.name] = el.value; else if (!(el.name in data)) data[el.name] = ''; }
      else if ('date' in el.dataset) data[el.name] = el.dataset.iso || '';
      else data[el.name] = el.value.trim();
    }
    if (lockedBranch) data.branch = lockedBranch.id;
    return data;
  }

  function writeForm(data) {
    for (const el of form.elements) {
      if (!el.name || !(el.name in data) || el.type === 'file') continue;
      if (el.name === 'branch' && lockedBranch) continue; // קישור שלוחה גובר על שלוחה שנשמרה קודם
      if (el.type === 'checkbox') el.checked = !!data[el.name];
      else if (el.type === 'radio') el.checked = data[el.name] === el.value;
      else if ('date' in el.dataset) { el.dataset.iso = data[el.name] || ''; el.value = data[el.name] ? heDate(data[el.name]) : ''; }
      else el.value = data[el.name];
    }
  }

  /* ---------- שמירה בדפדפן (onboarding) ---------- */
  function save() {
    state.data = readForm();
    const payload = { v: 1, savedAt: Date.now(), expiresAt: Date.now() + TTL_MS, step: state.step, maxStep: state.maxStep, data: state.data, signature: state.signature };
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
    } catch (e) {
      setSaveStatus('לא ניתן לשמור במכשיר זה');
    }
  }

  function load() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return null;
      const p = JSON.parse(raw);
      if (!p || p.v !== 1 || Date.now() > p.expiresAt) { localStorage.removeItem(STORAGE_KEY); return null; }
      return p;
    } catch (e) { return null; }
  }

  function clearStorage() { try { localStorage.removeItem(STORAGE_KEY); } catch (e) { /* ignore */ } }

  let saveTimer, statusTimer;
  const scheduleSave = () => { clearTimeout(saveTimer); saveTimer = setTimeout(save, 400); };
  function setSaveStatus(text) {
    const el = $('#saveStatus');
    el.textContent = text;
    clearTimeout(statusTimer);
    statusTimer = setTimeout(() => { el.textContent = ''; }, 2500);
  }

  /* ---------- רשימות בחירה ---------- */
  function fillSelect(select, values) {
    for (const v of values) select.add(new Option(v, v));
  }

  function populateBranches() {
    const sel = $('#branch');
    for (const b of CFG.branches) sel.add(new Option(b.name, b.id));
    if (lockedBranch) { sel.value = lockedBranch.id; sel.disabled = true; }
  }

  function populateStatic() {
    populateBranches();
  }

  /* ---------- שדות מותנים ומילוי אוטומטי ---------- */
  function applyConditions() {
    const d = readForm();
    $$('[data-show-if]').forEach(el => {
      const cond = el.dataset.showIf;
      const neg = cond.includes('!=');
      const [name, value] = cond.split(neg ? '!=' : '=');
      const current = String(d[name] ?? '');
      el.hidden = neg ? (current === '' || current === value) : current !== value;
    });
  }

  function isVisible(name) {
    const el = form.elements[name];
    const node = el && (el.length && !el.tagName ? el[0] : el);
    return !!node && !node.closest('[hidden]');
  }

  function applyFills() {
    const d = readForm();
    const values = {
      ...d,
      fullNameHe: [d.firstNameHe, d.lastNameHe].filter(Boolean).join(' '),
      today: heDate(isoToday())
    };
    $$('[data-fill]').forEach(el => { el.textContent = values[el.dataset.fill] || '—'; });
  }

  /* ---------- הצגת שגיאות ---------- */
  function fieldWrap(el) { return el.closest('.field') || el.parentElement; }

  function setError(el, msg) {
    const wrap = fieldWrap(el);
    wrap.classList.add('has-error');
    let err = wrap.querySelector(':scope > .field-error');
    if (!err) { err = document.createElement('div'); err.className = 'field-error'; wrap.appendChild(err); }
    err.textContent = msg;
  }

  function clearError(el) {
    const wrap = fieldWrap(el);
    wrap.classList.remove('has-error');
    wrap.querySelector(':scope > .field-error')?.remove();
  }

  function validateField(el) {
    if (el.disabled && !(lockedBranch && el.name === 'branch')) return true;
    if (el.closest('[hidden]')) { clearError(el); return true; }
    let msg = null;
    if (el.type === 'radio') {
      const group = $$(`input[name="${el.name}"]`, form);
      if (group.some(r => r.required) && !group.some(r => r.checked)) msg = 'יש לבחור אחת מהאפשרויות';
    } else if (el.type === 'checkbox') {
      if (el.required && !el.checked) msg = 'יש לאשר כדי להמשיך';
    } else if ('date' in el.dataset) {
      const v = el.value.trim();
      if (!v) { if (el.required) msg = 'שדה חובה'; }
      else if (!el.dataset.iso) msg = 'תאריך לא תקין';
      else if (el.dataset.max === 'today' && el.dataset.iso > isoToday()) msg = 'התאריך לא יכול להיות עתידי';
    } else {
      const v = el.value.trim();
      if (!v && el.required) msg = el.tagName === 'SELECT' ? 'יש לבחור מהרשימה' : 'שדה חובה';
      else if (v && el.dataset.rule && RULES[el.dataset.rule]) {
        const r = RULES[el.dataset.rule](v);
        if (r !== true) msg = r;
      }
    }
    if (msg) { setError(el, msg); return false; }
    clearError(el);
    return true;
  }

  // בדיקת גודל/כמות מיידית בצד הלקוח; הבדיקה הקובעת היא בשרת (RegistrationRequest).
  function validateFileInput(el) {
    const maxBytes = CFG.maxFileMb * 1024 * 1024;
    const files = [...el.files];
    const tooBig = files.find(f => f.size > maxBytes);
    if (tooBig) {
      toast(`הקובץ "${tooBig.name}" גדול מדי (מקסימום ${CFG.maxFileMb}MB לקובץ)`);
      el.value = '';
    } else if (el.multiple && files.length > CFG.maxCertificates) {
      toast(`ניתן לצרף עד ${CFG.maxCertificates} קבצים`);
      el.value = '';
    }
  }

  function validateStep(i) {
    const section = steps[i];
    let firstBad = null;
    const seenRadio = new Set();
    for (const el of $$('input, select', section)) {
      if (!el.name || el.name === 'website') continue;
      if (el.type === 'radio') { if (seenRadio.has(el.name)) continue; seenRadio.add(el.name); }
      if (!validateField(el) && !firstBad) firstBad = el;
    }
    const cross = CROSS_CHECKS[i] ? CROSS_CHECKS[i](readForm()) : [];
    for (const [name, msg] of cross) {
      const el = form.elements[name];
      setError(el, msg);
      if (!firstBad) firstBad = el;
    }
    if (i === steps.length - 1 && !state.signature) {
      $('#sigField').classList.add('has-error');
      setError($('#sigCanvas'), 'נדרשת חתימה');
      if (!firstBad) firstBad = $('#sigCanvas');
    }
    if (firstBad) {
      fieldWrap(firstBad).scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (firstBad.focus && firstBad.type !== 'radio') setTimeout(() => firstBad.focus({ preventScroll: true }), 300);
      toast('יש לתקן את השדות המסומנים');
      return false;
    }
    return true;
  }

  /* ---------- ניווט בין שלבים ---------- */
  function renderStepper() {
    const list = $('#stepperList');
    list.innerHTML = steps.map((s, i) => {
      const cls = i === state.step ? 'is-current' : (i <= state.maxStep ? 'is-done' : '');
      return `<li class="${cls}"><button type="button" data-goto="${i}" ${i <= state.maxStep && i !== state.step ? '' : 'tabindex="-1"'}>
        <span class="dot">${i < state.maxStep || (i <= state.maxStep && i !== state.step) ? '✓' : i + 1}</span><span>${s.dataset.title}</span></button></li>`;
    }).join('');
    $('#stepperMobileLabel').textContent = `שלב ${state.step + 1} מתוך ${steps.length} · ${steps[state.step].dataset.title}`;
    $('#progressBar').style.width = `${((state.step + 1) / steps.length) * 100}%`;
  }

  function showStep(i, { scroll = true } = {}) {
    state.step = Math.max(0, Math.min(i, steps.length - 1));
    state.maxStep = Math.max(state.maxStep, state.step);
    steps.forEach((s, idx) => { s.hidden = idx !== state.step; });
    const last = state.step === steps.length - 1;
    $('#prevBtn').style.visibility = state.step === 0 ? 'hidden' : 'visible';
    $('#nextBtn').hidden = last;
    $('#submitBtn').hidden = !last;
    if (last) { renderSummary(); sig.resize(); }
    applyConditions();
    applyFills();
    renderStepper();
    if (scroll) window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  /* ---------- סיכום ---------- */
  function summaryData(d) {
    const branch = CFG.branches.find(b => b.id === d.branch);
    const yes = v => v ? 'כן' : 'לא';
    return [
      { step: 0, title: 'פרטי הסטודנט/ית', rows: [
        ['שם', `${d.firstNameHe} ${d.lastNameHe}`], ['Name', `${d.firstNameEn} ${d.lastNameEn}`],
        ['ת"ז', d.idNumber], ['שלוחה', branch?.name], ['מגמה', d.major],
        ['מועד פתיחה', d.startTerm], ['מסלול', d.studyTrack]] },
      { step: 1, title: 'פרטים אישיים', rows: [
        ['תאריך הרשמה', heDate(isoToday())], ['סוג תעודה', d.certificateType],
        ...(d.certificateType === 'בגרות חלקית' ? [['פירוט', d.certificateDetails]] : []),
        ['תאריך לידה', heDate(d.birthDate)], ['ארץ לידה', d.birthCountry],
        ...(d.birthCountry && d.birthCountry !== 'ישראל' ? [['תאריך עלייה', heDate(d.aliyahDate)]] : []),
        ['מגדר', d.gender], ['כתובת', [d.street, d.houseNumber, d.city].filter(Boolean).join(' ')], ['מיקוד', d.zip],
        ['תעודות מצורפות', form.elements.certificates?.files.length ? `${form.elements.certificates.files.length} קבצים` : null]] },
      { step: 2, title: 'קשר ושירות', rows: [
        ['נייד', d.mobile], ['טלפון נוסף', d.phone2], ['דוא"ל', d.email], ['שירות', d.serviceType],
        ...(d.serviceType && d.serviceType !== 'לא' ? [['גיוס', heDate(d.enlistDate)], ['שחרור', heDate(d.releaseDate)]] : []),
        ...(d.serviceType === 'צה"ל' ? [['תעודת שחרור מצורפת', yes(!!form.elements.dischargeCertificate?.files.length)]] : []),
        ['מקור מידע', d.infoSource]] },
      { step: 3, title: 'כתב התחייבות', rows: [['אישור תנאים', yes(d.commitmentAccepted)], ['מדיניות פרטיות', yes(d.privacyPolicyAccepted)]] },
      { step: 4, title: 'רשות וסודיות', rows: [
        ['העברה לחברות השמה', yes(d.consentPlacement)], ['קבלת הודעות', yes(d.consentMessages)],
        ['ויתור סודיות', yes(d.waiverAccepted)],
        ['מקצועות', [d.waiverMath && 'מתמטיקה', d.waiverEnglish && 'אנגלית', d.waiverHebrew && 'עברית'].filter(Boolean).join(', ')]] }
    ];
  }

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function renderSummary() {
    const d = readForm();
    $('#summary').innerHTML = summaryData(d).map(b => `
      <div class="summary-block">
        <div class="summary-head"><h4>${b.title}</h4><button type="button" class="link-btn" data-goto="${b.step}">עריכה</button></div>
        <dl>${b.rows.map(([k, v]) => `<div><dt>${k}:</dt><dd>${esc(v || '—')}</dd></div>`).join('')}</dl>
      </div>`).join('');
  }

  /* ---------- חתימה דיגיטלית ---------- */
  const sig = (() => {
    const canvas = $('#sigCanvas');
    const ctx = canvas.getContext('2d');
    let drawing = false, last = null, dirty = false;

    function resize() {
      const rect = canvas.getBoundingClientRect();
      if (!rect.width) return;
      const ratio = window.devicePixelRatio || 1;
      canvas.width = rect.width * ratio;
      canvas.height = rect.height * ratio;
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#14284b';
      if (state.signature) {
        const img = new Image();
        img.onload = () => ctx.drawImage(img, 0, 0, rect.width, rect.height);
        img.src = state.signature;
      }
      $('#sigPlaceholder').hidden = !!state.signature;
    }

    // PNG על רקע לבן (שקיפות לא מוצגת נכון בחלק מקוראי ה-PDF), בגודל CSS ולא ברזולוציית המסך
    function exportPng() {
      const rect = canvas.getBoundingClientRect();
      const out = document.createElement('canvas');
      out.width = Math.round(rect.width); out.height = Math.round(rect.height);
      const o = out.getContext('2d');
      o.fillStyle = '#fff'; o.fillRect(0, 0, out.width, out.height);
      o.drawImage(canvas, 0, 0, out.width, out.height);
      return out.toDataURL('image/png');
    }

    const pos = e => { const r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };

    canvas.addEventListener('pointerdown', e => {
      drawing = true; last = pos(e); canvas.setPointerCapture(e.pointerId);
      $('#sigPlaceholder').hidden = true;
      ctx.beginPath(); ctx.arc(last.x, last.y, 1, 0, Math.PI * 2); ctx.fillStyle = '#14284b'; ctx.fill();
    });
    canvas.addEventListener('pointermove', e => {
      if (!drawing) return;
      const p = pos(e);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      last = p; dirty = true;
    });
    const end = () => {
      if (!drawing) return;
      drawing = false;
      state.signature = exportPng();
      $('#sigField').classList.remove('has-error');
      clearError(canvas);
      if (dirty) scheduleSave();
    };
    canvas.addEventListener('pointerup', end);
    canvas.addEventListener('pointercancel', end);

    function clear(silent = false) {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      state.signature = null; dirty = false;
      $('#sigPlaceholder').hidden = false;
      if (!silent) scheduleSave();
    }
    $('#sigClear').addEventListener('click', () => clear());
    window.addEventListener('resize', () => { if (!steps[steps.length - 1].hidden) resize(); });
    return { resize, clear };
  })();

  /* ---------- שליחה ---------- */
  function stepOf(name) {
    const el = form.elements[name];
    const node = el && (el.length && !el.tagName ? el[0] : el);
    return node ? steps.findIndex(s => s.contains(node)) : -1;
  }

  // שגיאות ולידציה מהשרת: מסמנים את השדות וקופצים לשלב של השגיאה הראשונה
  function showServerErrors(errors) {
    // שגיאות על קובץ בודד בתוך מערך (certificates.0) חוזרות עם אינדקס;
    // מציגים אותן על שדה הקבצים עצמו.
    const baseName = name => name.replace(/\.\d+$/, '');
    let firstStep = steps.length;
    for (const name of Object.keys(errors)) {
      const idx = name === 'signature' ? steps.length - 1 : stepOf(baseName(name));
      if (idx < 0) continue;
      firstStep = Math.min(firstStep, idx);
    }
    if (firstStep < steps.length) showStep(firstStep);
    for (const [name, msgs] of Object.entries(errors)) {
      if (name === 'signature') { $('#sigField').classList.add('has-error'); setError($('#sigCanvas'), msgs[0]); continue; }
      const el = form.elements[baseName(name)];
      if (!el) continue;
      setError(el.length && !el.tagName ? el[0] : el, msgs[0]);
    }
  }

  function buildFormData(d) {
    const fd = new FormData();
    for (const [key, value] of Object.entries(d)) fd.append(key, value === null || value === undefined ? '' : value);
    const discharge = form.elements.dischargeCertificate;
    if (discharge && discharge.files[0]) fd.append('dischargeCertificate', discharge.files[0]);
    const certs = form.elements.certificates;
    if (certs) for (const f of certs.files) fd.append('certificates[]', f);
    return fd;
  }

  async function post(formData, retry = true) {
    const headers = { 'Accept': 'application/json' };
    if (CFG.csrfToken) headers['X-CSRF-TOKEN'] = CFG.csrfToken;
    // ה-Content-Type (multipart + boundary) נקבע אוטומטית על ידי הדפדפן כש-body הוא FormData.
    const res = await fetch(CFG.submitUrl, { method: 'POST', headers, body: formData });
    // דף שנשאר פתוח יותר מזמן הסשן: מביאים טוקן חדש ומנסים פעם נוספת
    if (res.status === 419 && retry && CFG.tokenUrl) {
      const t = await fetch(CFG.tokenUrl, { headers: { 'Accept': 'application/json' } }).then(r => r.json());
      CFG.csrfToken = t.token;
      return post(formData, false);
    }
    if (res.status === 413) {
      return { status: 413, body: { message: 'הקבצים שצורפו גדולים מדי עבור השרת. נא לצמצם את גודל הקבצים ולנסות שוב.' } };
    }
    const body = await res.json().catch(() => ({}));
    return { status: res.status, body };
  }

  function downloadBase64Pdf(base64, filename) {
    const bytes = atob(base64);
    const arr = new Uint8Array(bytes.length);
    for (let i = 0; i < bytes.length; i++) arr[i] = bytes.charCodeAt(i);
    const url = URL.createObjectURL(new Blob([arr], { type: 'application/pdf' }));
    const a = document.createElement('a');
    a.href = url; a.download = filename || 'registration.pdf';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  function showDone(d, branchName, pdf) {
    $('#doneName').textContent = d.firstNameHe;
    $('#doneBranch').textContent = branchName || '';
    const dlBtn = $('#downloadPdfBtn');
    if (CFG.demoMode && CFG.samplePdfUrl) {
      dlBtn.hidden = false;
      dlBtn.onclick = () => window.open(CFG.samplePdfUrl, '_blank');
    } else if (pdf && pdf.base64) {
      dlBtn.hidden = false;
      dlBtn.onclick = () => downloadBase64Pdf(pdf.base64, pdf.filename);
    } else {
      dlBtn.hidden = true;
      dlBtn.onclick = null;
    }
    clearTimeout(saveTimer);
    clearStorage();
    $('#wizard').hidden = true;
    $('#doneScreen').hidden = false;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  let submitting = false;
  async function submit(e) {
    e.preventDefault();
    if (submitting) return; // הגנה מפני לחיצה כפולה
    for (let i = 0; i < steps.length; i++) {
      if (i !== state.step) { showStep(i, { scroll: false }); }
      if (!validateStep(i)) return;
    }
    const d = readForm();
    if (form.elements.website.value) return; // honeypot
    submitting = true;
    const btn = $('#submitBtn');
    btn.disabled = true; btn.textContent = 'שולח…';

    try {
      if (CFG.demoMode) {
        await new Promise(r => setTimeout(r, 1200));
        showDone(d, CFG.branches.find(b => b.id === d.branch)?.name);
        return;
      }
      const fd = buildFormData({ ...d, website: form.elements.website.value, signature: state.signature });
      const { status, body } = await post(fd);
      if (status === 200 && body.ok) { showDone(d, body.branch, body.pdf ? { base64: body.pdf, filename: body.pdfFilename } : null); return; }
      if (status === 422 && body.errors) { showServerErrors(body.errors); toast('יש לתקן את השדות המסומנים'); return; }
      toast(body.message || 'אירעה תקלה בשליחה. הפרטים שמורים, אפשר לנסות שוב.');
    } catch (err) {
      toast('אין חיבור לשרת. הפרטים שמורים במכשיר, אפשר לנסות שוב.');
    } finally {
      submitting = false;
      btn.disabled = false; btn.textContent = 'שליחת טופס הרישום';
    }
  }

  /* ---------- הודעות ---------- */
  let toastTimer;
  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.hidden = true; }, 2800);
  }

  /* ---------- התחלה ---------- */
  function startWizard(step = 0) {
    $('#introScreen').hidden = true;
    $('#doneScreen').hidden = true;
    $('#wizard').hidden = false;
    showStep(step);
  }

  function resetAll() {
    clearTimeout(saveTimer);
    form.reset();
    $$('[data-date]', form).forEach(el => { el.dataset.iso = ''; }); // form.reset() לא מנקה dataset
    if (lockedBranch) $('#branch').value = lockedBranch.id;
    state.step = 0; state.maxStep = 0; state.signature = null; state.data = {};
    sig.clear(true);
    clearStorage();
    $$('.has-error', form).forEach(el => el.classList.remove('has-error'));
    $$('.field-error', form).forEach(el => el.remove());
  }

  function init() {
    populateStatic();

    const saved = load();
    if (saved) {
      writeForm(saved.data);
      state.signature = saved.signature || null;
      state.maxStep = saved.maxStep || 0;
      state.step = saved.step || 0;
      const when = new Date(saved.savedAt).toLocaleDateString('he-IL');
      const name = saved.data.firstNameHe ? `${saved.data.firstNameHe}, ` : '';
      $('#resumeMeta').textContent = `${name}נשמר לאחרונה ב-${when} · שלב ${state.step + 1} מתוך ${steps.length}`;
      $('#resumeBox').hidden = false;
      $('#startActions').hidden = true;
    }
    if (lockedBranch) {
      $('.intro h2').textContent = `ברוכים הבאים לרישום ללימודי הנדסאים · שלוחת ${lockedBranch.name}`;
    }

    $('#startBtn').addEventListener('click', () => startWizard(0));
    $('#resumeBtn').addEventListener('click', () => startWizard(state.step));
    $('#restartBtn').addEventListener('click', () => { resetAll(); startWizard(0); });

    $('#nextBtn').addEventListener('click', () => {
      if (!validateStep(state.step)) return;
      showStep(state.step + 1);
      save();
    });
    $('#prevBtn').addEventListener('click', () => { showStep(state.step - 1); save(); });

    document.addEventListener('click', e => {
      const btn = e.target.closest('[data-goto]');
      if (!btn) return;
      const target = Number(btn.dataset.goto);
      if (target <= state.maxStep && target !== state.step) { showStep(target); save(); }
    });

    form.addEventListener('input', e => {
      if ('date' in e.target.dataset) formatDateInput(e.target);
      if (e.target.name === 'idNumber') e.target.value = e.target.value.replace(/\D/g, '');
      if (fieldWrap(e.target).classList.contains('has-error') && e.target.type !== 'radio') validateField(e.target);
      applyConditions(); applyFills(); scheduleSave();
    });
    form.addEventListener('change', e => {
      if (e.target.type === 'radio' || e.target.type === 'checkbox' || e.target.tagName === 'SELECT') validateField(e.target);
      if (e.target.type === 'file') validateFileInput(e.target);
      applyConditions(); applyFills(); scheduleSave();
    });
    form.addEventListener('focusout', e => {
      const el = e.target;
      if (el.matches('input:not([type=radio]):not([type=checkbox]), select') && el.value) validateField(el);
    });
    form.addEventListener('submit', submit);
    form.addEventListener('keydown', e => {
      if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); $('#nextBtn').hidden || $('#nextBtn').click(); }
    });

    applyConditions();
    applyFills();
  }

  init();
})();
