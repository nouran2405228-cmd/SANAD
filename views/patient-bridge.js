/*
 * Fills the existing patient dashboard from MySQL, THEN loads controllers/patient-dashboard.js.
 * Same approach as doctor-bridge.js: the page looks and behaves as before, but
 *   - the sidebar menu comes from the `dashboard_menus` table (role PATIENT),
 *   - prescriptions, past appointments and results come from the database,
 *   - bookings and reviews are saved to the database before the original
 *     confirmation / "Review submitted" feedback is shown.
 * The doctor and service lists are still supplied by controllers/site_data.php.
 */
(async () => {
  'use strict';
  const API = '../controllers/patient_dashboard_api.php';
  const $ = id => document.getElementById(id);
  const ar = () => document.documentElement.lang === 'ar';
  const el = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
  };
  async function call(url, options) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    const data = await response.json();
    if (!data.success) throw Object.assign(new Error(data.message), { status: response.status });
    return data;
  }
  const get = action => call(`${API}?action=${action}`);
  let token = '';
  const post = fields => call(API, { method: 'POST', body: new URLSearchParams({ ...fields, csrf_token: token }) });
  const localized = message => (ar() && window.sanadTranslate ? window.sanadTranslate(message, 'ar') : message);

  const loadDashboard = () => new Promise(resolve => {
    document.body.append(el('script', { src: '../controllers/patient-dashboard.js', onload: resolve }));
  });
  $('retryDashboardButton').addEventListener('click', () => location.reload());

  let data;
  try {
    data = await Promise.all(['csrf', 'menu', 'profile', 'prescriptions', 'history'].map(get));
  } catch (error) {
    if (error.status === 401 || error.status === 403) {
      sessionStorage.removeItem('isLoggedIn');
      loadDashboard(); // patient-dashboard.js sends the visitor to the login page
    } else {
      document.body.classList.add('patient-body', 'authorized');
      $('dashboardLoadErrorMessage').textContent = error.status
        ? localized(error.message)
        : 'Could not reach the dashboard service. Check the server connection and try again.';
      $('dashboardLoadError').hidden = false;
    }
    return;
  }
  const [{ csrf_token }, { menu }, { profile }, { prescriptions }, { history }] = data;
  token = csrf_token;
  localStorage.setItem('sanad_session_name', profile.full_name);
  $('patientGreeting').textContent = profile.full_name;

  // Text that exists in both languages is re-written when the language changes.
  const translated = [];
  const label = (node, pair) => { translated.push([node, pair]); node.textContent = pair[ar() ? 1 : 0]; return node; };
  new MutationObserver(() => translated.forEach(([node, pair]) => { node.textContent = pair[ar() ? 1 : 0]; }))
    .observe(document.documentElement, { attributeFilter: ['lang'] });

  const MONTHS = {
    en: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    ar: ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
  };
  const dateLabel = value => {                      // "2026-10-18 ..." -> "18 Oct 2026" / "18 أكتوبر 2026"
    const [year, month, day] = String(value).slice(0, 10).split('-');
    return ['en', 'ar'].map(lang => `${day} ${MONTHS[lang][Number(month) - 1]} ${year}`);
  };

  // ---- dynamic menu: only sections listed (and active) in dashboard_menus are shown, in that order ----
  const main = document.querySelector('.patient-main');
  const panels = new Map([...document.querySelectorAll('[data-panel]')].map(panel => [panel.dataset.panel, panel]));
  document.body.append($('reviewFeedbackTemplate'));  // keep the template even if the history section is hidden
  const visible = menu.filter(item => panels.has(item.section_key));
  panels.forEach((panel, key) => { if (!visible.some(item => item.section_key === key)) panel.remove(); });
  visible.forEach(item => main.append(panels.get(item.section_key)));
  $('patientNav').replaceChildren(...visible.map((item, index) => {
    const link = el('a', { href: `#${item.section_key}`, className: index ? '' : 'active' }, label(el('span'), [item.label_en, item.label_ar]));
    link.dataset.section = item.section_key;
    return link;
  }));

  // Shown instead of an empty table (English / Arabic, follows the language toggle).
  const emptyRow = pair => el('tr', { className: 'patient-empty-row' },
    Object.assign(label(el('td'), pair), { colSpan: 5 }));

  // ---- prescriptions ----
  $('prescriptionRows')?.replaceChildren(...(prescriptions.length ? prescriptions : [null]).map(row => !row ? emptyRow(['No prescriptions yet.', 'لا توجد وصفات طبية بعد.']) : el('tr', {},
    el('td', { textContent: row.doctor }),
    el('td', {}, label(el('span'), dateLabel(row.created_at))),
    el('td', { textContent: row.diagnosis || '—' }),
    el('td', { textContent: row.medication }),
    el('td', { textContent: [row.dosage, row.frequency].filter(Boolean).join(' ') }))));

  // ---- past appointments & results (with the star-rating widget markup the page already uses) ----
  const ratingWidget = (title, kind) => {
    const widget = el('div', { className: 'rating-widget' });
    widget.setAttribute('data-rating-widget', '');
    widget.setAttribute('aria-label', kind === 'appointment' ? `Rate appointment with ${title}` : `Rate ${title}`);
    for (let star = 1; star <= 5; star++) {
      const node = el('span', { className: 'rating-star', textContent: '★', tabIndex: 0 });
      node.setAttribute('role', 'button');
      node.dataset.star = String(star);
      node.setAttribute('aria-label', `${star} star${star > 1 ? 's' : ''}`);
      widget.append(node);
    }
    const status = el('small', { className: 'rating-value', textContent: 'Not rated' });
    status.setAttribute('aria-live', 'polite');
    widget.append(status);
    return widget;
  };
  $('historyRows')?.replaceChildren(...(history.length ? history : [null]).map(item => {
    if (!item) return emptyRow(['No completed appointments or results yet.', 'لا توجد مواعيد أو نتائج مكتملة بعد.']);
    const row = el('tr', {},
      el('td', { textContent: item.kind === 'appointment' ? 'Appointment' : 'Service result' }),
      el('td', {}, label(el('span'), dateLabel(item.event_date))),
      el('td', { textContent: item.title }),
      el('td', { textContent: item.result || '—' }),
      el('td', {}, ratingWidget(item.title, item.kind)));
    Object.assign(row.dataset, { reviewKind: item.kind, reviewRef: item.ref_id });
    if (item.rating) Object.assign(row.dataset, { savedRating: item.rating, savedFeedback: item.feedback || '' });
    return row;
  }));

  // ---- request status: pending / approved / rejected / rescheduled, refreshed every 30 seconds ----
  const STATUS = {
    PENDING: ['Pending nurse approval', 'بانتظار موافقة الممرضة', 'pending'],
    APPROVED: ['Approved', 'تمت الموافقة', 'completed'],
    REJECTED: ['Rejected', 'مرفوض', 'rejected'],
    RESCHEDULED: ['Rescheduled, awaiting confirmation', 'أعيدت جدولته، بانتظار التأكيد', 'rescheduled'],
    POSTPONED: ['Postponed', 'مؤجل', 'rescheduled'],
    CANCELLED: ['Cancelled', 'ملغي', 'rejected'],
    COMPLETED: ['Completed', 'مكتمل', 'completed']
  };
  const seenKey = `sanad_seen_requests_${profile.mrn}`;
  let requests = [];
  let news = [];   // changes since the patient last dismissed the notice
  const text = pair => pair[ar() ? 1 : 0];
  const title = item => (ar() && item.title_ar) || item.title;
  const stamp = item => `${item.status}|${item.date}|${item.time}`;
  const seen = () => { try { return JSON.parse(localStorage.getItem(seenKey)) || {}; } catch { return {}; } };
  const markSeen = () => {
    try { localStorage.setItem(seenKey, JSON.stringify(Object.fromEntries(requests.map(r => [r.kind + r.id, stamp(r)])))); } catch { /* storage blocked */ }
    news = [];
    renderRequests();
  };
  function renderRequests() {
    $('requestsTitle') && ($('requestsTitle').textContent = text(['My Requests', 'طلباتي']));
    $('requestsIntro') && ($('requestsIntro').textContent = text(['Follow your appointment, lab test and service requests.', 'تابع طلبات المواعيد والتحاليل والخدمات.']));
    $('requestsHead')?.replaceChildren(...[['Type', 'النوع'], ['Doctor / Service', 'الطبيب / الخدمة'], ['Date', 'التاريخ'], ['Time', 'الوقت'], ['Status', 'الحالة']]
      .map(pair => el('th', { textContent: text(pair) })));
    $('myRequestRows')?.replaceChildren(...(requests.length ? requests : [null]).map(item => {
      if (!item) return el('tr', {}, el('td', { colSpan: 5, textContent: text(['No requests yet.', 'لا توجد طلبات بعد.']) }));
      const [en, arabic, style] = STATUS[item.status] || [item.status, item.status, 'pending'];
      return el('tr', {},
        el('td', { textContent: text(item.kind === 'service' ? ['Service / test', 'خدمة / تحليل'] : ['Appointment', 'موعد']) }),
        el('td', { textContent: title(item), dir: 'auto' }),
        el('td', { textContent: text(dateLabel(item.date)) }),
        el('td', { textContent: item.time }),
        el('td', {}, el('span', { className: `status-pill request-${style}`, textContent: text([en, arabic]) })));
    }));
    const box = $('requestUpdates');
    box.hidden = !news.length;
    box.replaceChildren(...news.map(item => el('p', { dir: 'auto',
      textContent: `${title(item)} · ${text(dateLabel(item.date))} ${item.time}: ${text(STATUS[item.status] || [item.status, item.status])}` })),
      el('button', { type: 'button', className: 'text-button', textContent: text(['Got it', 'حسنًا']), onclick: markSeen }));
  }
  async function loadRequests() {
    try {
      ({ requests } = await get('requests'));
    } catch { return; }   // keep what is on screen; the next refresh tries again
    const known = seen();
    // A brand-new pending request is not news: the patient just made it.
    news = requests.filter(r => known[r.kind + r.id] !== stamp(r) && r.status !== 'PENDING' && r.status !== 'COMPLETED');
    renderRequests();
  }
  new MutationObserver(renderRequests).observe(document.documentElement, { attributeFilter: ['lang'] });
  await loadRequests();
  setInterval(() => { if (!document.hidden) loadRequests(); }, 30000);

  // ---- bookings: save first, then let patient-dashboard.js show its confirmation ----
  const bookingForms = {
    appointmentForm: { action: 'book_appointment', fields: f => ({ doctor_id: f.get('doctor'), month: f.get('month'), day: f.get('day'), time: f.get('time'), reason: f.get('reason') }) },
    serviceForm: { action: 'book_service', fields: f => ({ service_code: f.get('service'), month: f.get('month'), day: f.get('day'), time: f.get('time'), notes: f.get('notes') || '' }) }
  };
  const errorBox = form => form.querySelector('.patient-form-error')
    || form.appendChild(el('p', { className: 'patient-form-error', hidden: true }));
  errorBox(document.getElementById('appointmentForm')).setAttribute('role', 'alert');
  errorBox(document.getElementById('serviceForm')).setAttribute('role', 'alert');

  let passThrough = false;
  document.addEventListener('submit', async event => {
    const form = event.target;
    const spec = bookingForms[form.id];
    if (!spec || passThrough) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    errorBox(form).hidden = true;
    if (form.dataset.busy || !form.reportValidity()) return;
    form.dataset.busy = '1';
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      await post({ ...spec.fields(new FormData(form)), action: spec.action });
      passThrough = true;
      form.requestSubmit();
      loadRequests();
    } catch (error) {
      const box = errorBox(form);
      box.textContent = localized(error.message);
      box.hidden = false;
    } finally {
      passThrough = false;
      submit.disabled = false;
      delete form.dataset.busy;
    }
  }, true);

  // ---- reviews: save to MySQL first, then let the original handler show "Review submitted" ----
  document.addEventListener('click', async event => {
    const button = event.target.closest('.review-submit');
    if (!button || passThrough) return;
    const widget = button.closest('[data-rating-widget]');
    const row = widget.closest('tr');
    const field = widget.querySelector('.review-feedback-text');
    const rating = Number(widget.dataset.rating);
    if (!rating || !field.checkValidity()) return;   // original handler shows the validation message
    event.preventDefault();
    event.stopImmediatePropagation();
    if (button.disabled) return;
    button.disabled = true;
    try {
      await post({ action: 'submit_review', kind: row.dataset.reviewKind, ref_id: row.dataset.reviewRef, rating, feedback: field.value.trim() });
      passThrough = true;
      button.click();
    } catch (error) {
      widget.querySelector('.rating-value').textContent = localized(error.message);
    } finally {
      passThrough = false;
      button.disabled = false;
    }
  }, true);

  $('logoutButton').addEventListener('click', () => {
    fetch(API, { method: 'POST', keepalive: true, credentials: 'same-origin', body: new URLSearchParams({ action: 'logout', csrf_token: token }) });
  });

  await loadDashboard();

  // Show the reviews saved earlier (stars + text) using the page's own widgets.
  document.querySelectorAll('#historyRows tr[data-saved-rating]').forEach(row => {
    row.querySelector(`[data-star="${row.dataset.savedRating}"]`).click();
    row.querySelector('.review-feedback-text').value = row.dataset.savedFeedback;
  });
})();
