/* Fills the existing doctor dashboard from MySQL, THEN loads controllers/doctor.js. */
(async () => {
  'use strict';
  const API = '../controllers/doctor_dashboard_api.php';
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
  const toast = message => {
    $('doctorToast').textContent = message;
    $('doctorToast').classList.add('show');
    setTimeout(() => $('doctorToast').classList.remove('show'), 3200);
  };
  $('retryDashboardButton').addEventListener('click', () => location.reload());
  const loadDashboard = () => document.body.append(el('script', { src: '../controllers/doctor.js' }));

  let data;
  try {
    data = await Promise.all(['csrf', 'menu', 'profile', 'appointments', 'records', 'stats', 'vitals'].map(get));
  } catch (error) {
    if (error.status === 401 || error.status === 403) {
      sessionStorage.removeItem('isLoggedIn');
      loadDashboard(); // shows the existing "access required" screen
    } else {
      $('dashboardLoadErrorMessage').textContent = error.status
        ? error.message
        : 'Could not reach the dashboard service. Check the server connection and try again.';
      $('dashboardLoadError').hidden = false;
    }
    return;
  }
  const [{ csrf_token }, { menu }, { profile }, { appointments }, { records }, { stats }, { vitals }] = data;
  window.SANAD_DOCTOR_STATS = stats; // statistics for the analytics section (calculated from the database)
  token = csrf_token;

  // Vitals the nurses saved in MySQL (`patient_vitals`), grouped by MRN. doctor.js reads them from here,
  // so they show on every device and are re-fetched while the dashboard is open.
  const vitalsStore = {
    byMrn: new Map(),
    listeners: new Set(),
    signature: '',
    set(rows) {
      const signature = rows.map(row => `${row.id}:${row.reading}`).join('|');
      if (signature === this.signature) return; // nothing new: do not redraw
      this.signature = signature;
      this.byMrn = new Map();
      rows.forEach(row => {
        let values;
        try { values = JSON.parse(row.reading); } catch (error) { return; }
        if (!this.byMrn.has(row.mrn)) this.byMrn.set(row.mrn, []);
        this.byMrn.get(row.mrn).push({
          id: `vital-${row.id}`, type: row.type, values, recordedAt: row.recordedAt,
          recordedBy: { name: row.recorder, role: 'nurse' }
        });
      });
      this.listeners.forEach(listener => listener());
    },
    entriesFor(mrn) { return this.byMrn.get(mrn) || []; },
    subscribe(listener) { this.listeners.add(listener); },
    async reload() {
      try { this.set((await get('vitals')).vitals); } catch (error) { /* keep what is shown; next poll retries */ }
    }
  };
  vitalsStore.set(vitals);
  window.SANAD_DOCTOR_VITALS = vitalsStore;
  setInterval(() => { if (!document.hidden) vitalsStore.reload(); }, 15000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) vitalsStore.reload(); });
  localStorage.setItem('sanad_session_name', profile.full_name);

  const translated = [];
  const label = (node, pair) => { translated.push([node, pair]); node.textContent = pair[ar() ? 1 : 0]; return node; };
  new MutationObserver(() => translated.forEach(([node, pair]) => { node.textContent = pair[ar() ? 1 : 0]; }))
    .observe(document.documentElement, { attributeFilter: ['lang'] });

  $('doctorNav').replaceChildren(...menu.map((item, index) => {
    const link = el('a', { href: `#${item.section_key}`, className: index ? '' : 'active' },
      label(el('span'), [item.label_en, item.label_ar]));
    link.dataset.section = item.section_key;
    return link;
  }));

  const byMrn = new Map(records.map(r => [r.mrn, r]));
  const none = { mrn: '—', full_name: '—', prescriptions: [] }; // doctor.js needs one record
  $('patientRecords').replaceChildren(...(records.length ? records : [none]).map(r => {
    const article = el('article', { className: 'patient-record' });
    const sex = String(r.sex || '').toUpperCase().startsWith('F') ? 'Female' : 'Male';
    Object.assign(article.dataset, {
      id: r.mrn, name: r.full_name, age: r.age ?? '—', gender: sex, bloodType: r.blood_type || '—',
      diagnosis: r.conditions_text || '—', allergies: r.allergies || '—',
      notes: [r.medications, r.last_visit].filter(Boolean).join(' · ') || '—'
    });
    article.append(el('div', { className: 'patient-prescriptions' }, ...r.prescriptions.map(p =>
      el('article', { className: 'prescription-entry' },
        el('strong', { textContent: `${p.medication} · ${p.dosage}` }),
        el('p', { textContent: [p.frequency, p.duration, p.instructions].filter(Boolean).join(' · ') })))));
    return article;
  }));

  // Today and upcoming appointments (booked by the patient or the nurse), one row per patient:
  // rows are sorted by date, so the first one kept is that patient's NEXT appointment.
  // Past visits are in the patient's chart, not in this list.
  const upcoming = appointments.filter(a => Number(a.is_upcoming));
  const seen = new Set();
  const list = (upcoming.length ? upcoming : appointments).filter(a => !seen.has(a.mrn) && seen.add(a.mrn));
  $('appointmentRows').replaceChildren(...list.map(a => {
    const badge = el('span', { className: 'appointment-status-badge' });
    const row = el('tr', { className: 'appointment-row' },
      ...[Number(a.is_today) ? a.time : `${a.appointment_date} ${a.time}`, a.full_name, a.mrn, a.reason || '—']
        .map(text => el('td', { textContent: text })),
      el('td', {}, badge));
    row.dataset.patientId = a.mrn;
    row.dataset.sourceStatus = String(a.status).toLowerCase();
    return row;
  }));

  // Replace the browser-only mock stores with inert ones.
  window.SANAD_APPOINTMENT_STATUS = { get: () => 'scheduled', subscribe() {} };
  window.SANAD_SHARED_APPOINTMENTS = { list: () => [], subscribe() {} };

  const selectedPatient = () => byMrn.get($('activePatientLabel').textContent.split(': ').pop());

  // ---- medical record form: filled when another patient is selected, so typing is never overwritten ----
  const recordForm = $('medicalRecordForm');
  [['recordAllergiesLabel', ['Allergies', 'الحساسية']], ['recordConditionsLabel', ['Conditions', 'الحالات المرضية']],
    ['recordMedicationsLabel', ['Current medications', 'الأدوية الحالية']], ['recordSave', ['Save medical record', 'حفظ السجل الطبي']]]
    .forEach(([id, pair]) => label($(id), pair));
  let recordMrn = '';
  const fillRecordForm = () => {
    const patient = selectedPatient();
    recordForm.hidden = !patient;
    if (!patient || patient.mrn === recordMrn) return;
    recordMrn = patient.mrn;
    recordForm.elements.allergies.value = patient.allergies || '';
    recordForm.elements.conditions.value = patient.conditions_text || '';
    recordForm.elements.medications.value = patient.medications || '';
  };
  new MutationObserver(fillRecordForm).observe($('activePatientLabel'), { childList: true });
  recordForm.addEventListener('submit', async event => {
    event.preventDefault();
    const patient = selectedPatient();
    if (!patient) return;
    const fields = Object.fromEntries([...new FormData(recordForm)].map(([key, value]) => [key, value.trim()]));
    $('recordSave').disabled = true;
    try {
      await post({ ...fields, action: 'save_record', patient_id: patient.patient_id });
      Object.assign(patient, { allergies: fields.allergies, conditions_text: fields.conditions, medications: fields.medications });
      const article = [...document.querySelectorAll('.patient-record')].find(node => node.dataset.id === patient.mrn);
      Object.assign(article.dataset, {
        allergies: fields.allergies || '—', diagnosis: fields.conditions || '—',
        notes: [fields.medications, patient.last_visit].filter(Boolean).join(' · ') || '—'
      });
      window.dispatchEvent(new Event('sanadrecordsaved'));
      toast(ar() ? 'تم حفظ السجل الطبي' : 'Medical record saved');
    } catch (error) {
      toast(error.message);
    } finally {
      $('recordSave').disabled = false;
    }
  });

  // Save to MySQL first, then let doctor.js's own handler draw the entry.
  let passThrough = false;
  document.addEventListener('submit', async event => {
    const form = event.target;
    if (form.id !== 'prescriptionForm' || passThrough) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const patient = selectedPatient();
    if (!patient || form.dataset.busy || !form.reportValidity()) return;
    form.dataset.busy = '1';
    const fields = Object.fromEntries(new FormData(form));
    form.inert = true; // no edits or patient switch mid-save
    $('doctorLayout').inert = true;
    try {
      await post({ ...fields, action: 'prescribe', patient_id: patient.patient_id });
      passThrough = true;
      form.requestSubmit();
    } catch (error) {
      toast(error.message);
    } finally {
      passThrough = false;
      form.inert = $('doctorLayout').inert = false;
      delete form.dataset.busy;
    }
  }, true);

  $('logoutButton').addEventListener('click', () => {
    fetch(API, { method: 'POST', keepalive: true, credentials: 'same-origin', body: new URLSearchParams({ action: 'logout', csrf_token: token }) });
  });
  loadDashboard();
})();
