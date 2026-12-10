
(() => {
  const params = new URLSearchParams(location.search);
  let lang = document.documentElement.lang === 'ar' ? 'ar' : 'en';
  let theme = localStorage.getItem('sanad_theme') === 'dark' ? 'dark' : 'light';
  const isDoctor = sessionStorage.getItem('isLoggedIn') === 'true' &&
    sessionStorage.getItem('userRole') === 'doctor';
  const doctorName = localStorage.getItem('sanad_session_name') || 'Doctor';
  const layout = document.getElementById('doctorLayout');
  const app = document.getElementById('doctorApp');
  const denied = document.getElementById('accessDenied');
  let analyticsView;
  const copy = TRANSLATIONS.doctor;
  const sharedAppointmentsBody = document.getElementById('appointmentRows');
  const sidebarText = {
    en: {
      doctorWorkspace: 'DOCTOR WORKSPACE',
      navCategory: 'CLINICAL CARE',
      navAppointments: "Today's Appointments",
      navPatientRecords: 'Patient Records',
      navPrescription: 'Write Prescription'
    },
    ar: {
      doctorWorkspace: 'مساحة عمل الطبيب',
      navCategory: 'الرعاية الطبية',
      navAppointments: 'مواعيد اليوم',
      navPatientRecords: 'سجلات المرضى',
      navPrescription: 'كتابة وصفة طبية'
    }
  };
  const t = key => sidebarText[lang][key] || copy[lang][key] || copy.en[key] || key;
  const themeIcons = {
    light: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>',
    dark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.5 1.5m11.2 11.2 1.5 1.5M2 12h2m16 0h2M4.9 19.1l1.5-1.5m12.7-12.7 1.5-1.5"/></svg>'
  };
  const placeholders = TRANSLATIONS.doctor.placeholders;

  if (!isDoctor) {
    denied.hidden = false;
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.documentElement.setAttribute('data-theme', theme);
    document.body.classList.toggle('dark', theme === 'dark');
    document.querySelectorAll('[data-i18n]').forEach(element => { element.textContent = t(element.dataset.i18n); });
    document.title = `${t('unauthorizedTitle')} | Sanad Hospital`;
    return;
  }

  window.__SANAD_SESSION__ = { name: doctorName, role: 'doctor' };
  layout.hidden = false;
  app.hidden = false;
  analyticsView = window.SANAD_ANALYTICS.mount(document.querySelector('[data-analytics-root]'), {
    role: 'doctor',
    language: lang
  });
  const patientRecords = [...document.querySelectorAll('#patientRecords .patient-record')];
  const appointmentRows = [...document.querySelectorAll('#appointmentRows .appointment-row')];
  const doctorNavLinks = [...document.querySelectorAll('#doctorNav [data-section]')];
  const doctorSections = doctorNavLinks
    .map(link => document.getElementById(link.dataset.section))
    .filter(Boolean);
  let activeDoctorSection = '';
  function updateDoctorSection(sectionId, updateLocation = false) {
    doctorNavLinks.forEach(link => link.classList.toggle('active', link.dataset.section === sectionId));
    if (activeDoctorSection === sectionId) return;
    activeDoctorSection = sectionId;
    if (updateLocation) {
      const routeParams = new URLSearchParams(location.search);
      routeParams.set('lang', lang);
      routeParams.set('theme', theme);
      history.replaceState({ section: sectionId }, '', `${location.pathname}?${routeParams}#${sectionId}`);
    }
  }
  function syncDoctorSection() {
    if (!doctorSections.length) return;
    const activationPoint = window.innerHeight * 0.3;
    let currentSection = doctorSections[0];
    doctorSections.forEach(section => {
      if (section.getBoundingClientRect().top <= activationPoint) currentSection = section;
    });
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
      currentSection = doctorSections[doctorSections.length - 1];
    }
    updateDoctorSection(currentSection.id, true);
  }
  let doctorScrollSyncScheduled = false;
  function scheduleDoctorSectionSync() {
    if (doctorScrollSyncScheduled) return;
    doctorScrollSyncScheduled = true;
    window.requestAnimationFrame(() => {
      doctorScrollSyncScheduled = false;
      syncDoctorSection();
    });
  }
  doctorNavLinks.forEach(link => {
    link.addEventListener('click', event => {
      event.preventDefault();
      const sectionId = link.dataset.section;
      document.getElementById(sectionId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      updateDoctorSection(sectionId, true);
    });
  });
  window.addEventListener('scroll', scheduleDoctorSectionSync, { passive: true });
  window.addEventListener('resize', scheduleDoctorSectionSync);
  scheduleDoctorSectionSync();
  let selectedPatient = patientRecords[0];
  let toastTimer;

  document.documentElement.classList.toggle('dark', theme === 'dark');
  document.documentElement.setAttribute('data-theme', theme);
  document.body.classList.toggle('dark', theme === 'dark');
  document.getElementById('doctorGreeting').textContent = doctorName;
  document.getElementById('doctorGreeting').setAttribute('aria-label', doctorName);
  window.addEventListener('sanadlanguagechange', event => {
    event.preventDefault();
    lang = event.detail.language;
    updateLanguage();
    analyticsView.update({ language: lang });
  });
  document.getElementById('themeToggle').addEventListener('click', () => {
    theme = theme === 'dark' ? 'light' : 'dark';
    localStorage.setItem('sanad_theme', theme);
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.documentElement.setAttribute('data-theme', theme);
    document.body.classList.toggle('dark', theme === 'dark');
    document.getElementById('themeToggle').innerHTML = themeIcons[theme];
    updateNavigation();
    analyticsView.update({ theme });
  });
  document.getElementById('logoutButton').addEventListener('click', () => {
    window.__SANAD_SESSION__ = null;
    sessionStorage.removeItem('isLoggedIn');
    sessionStorage.removeItem('userRole');
    localStorage.removeItem('sanad_session_active');
    localStorage.removeItem('sanad_session_role');
    localStorage.removeItem('sanad_session_name');
    localStorage.removeItem('admin_role');
    location.href = `index.html?${new URLSearchParams({lang,theme})}`;
  });

  function showToast(message) {
    const toast = document.getElementById('doctorToast');
    toast.textContent = message;
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 3200);
  }

  function updateNavigation() {
    const routeParams = new URLSearchParams(location.search);
    routeParams.set('lang', lang);
    routeParams.set('theme', theme);
    const homeUrl = `index.html?${routeParams}`;
    document.getElementById('homeLink').href = homeUrl;
    document.getElementById('homeBrandLink').href = homeUrl;
    history.replaceState(null, '', `${location.pathname}?${routeParams}${location.hash}`);
  }

  function updateLanguage() {
    document.title = `${t('dashboardTitle')} | Sanad Hospital`;
    document.querySelectorAll('[data-i18n]').forEach(element => { element.textContent = t(element.dataset.i18n); });
    document.querySelectorAll('[data-i18n-aria-label]').forEach(element => { element.setAttribute('aria-label', t(element.dataset.i18nAriaLabel)); });
    document.querySelectorAll('[data-i18n-placeholder]').forEach(element => { element.placeholder = t(element.dataset.i18nPlaceholder); });
    Object.entries(placeholders[lang]).forEach(([name,value]) => { document.querySelector(`[name="${name}"]`).placeholder = value; });
    document.getElementById('patientSearch').placeholder = t('searchPlaceholder');
    document.getElementById('todayLabel').textContent = new Date().toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-EG', {weekday:'short',year:'numeric',month:'short',day:'numeric'});
    document.getElementById('languageToggle').textContent = lang === 'ar' ? 'EN' : 'العربية';
    document.getElementById('themeToggle').innerHTML = themeIcons[theme];
    document.getElementById('themeToggle').setAttribute('aria-label', t('theme'));
    document.getElementById('logoutButton').textContent = t('logout');
    updateNavigation();
    renderAppointments();
    renderPatientProfile();
    if (document.getElementById('patientSearch').value.trim()) searchPatients();
  }

  function renderPatientProfile() {
    const profile = document.getElementById('patientProfile');
    const patient = selectedPatient.dataset;
    document.getElementById('activePatientLabel').textContent = `${t('patientSelected')}: ${patient.id}`;
    const initials = patient.name.split(/\s+/).slice(0,2).map(part => part[0]).join('');
    profile.replaceChildren();
    const identity = document.createElement('div');
    identity.className = 'profile-identity';
    identity.innerHTML = `<span class="patient-avatar" aria-hidden="true"></span><div><h3></h3><p></p></div>`;
    identity.querySelector('.patient-avatar').textContent = initials;
    identity.querySelector('h3').textContent = patient.name;
    identity.querySelector('p').textContent = patient.id;
    profile.append(identity);
    const facts = document.createElement('div');
    facts.className = 'profile-facts';
    [[t('age'),`${patient.age} ${t('years')}`],[t('gender'),lang === 'ar' ? (patient.gender === 'Female' ? 'أنثى' : 'ذكر') : patient.gender],[t('bloodType'),patient.bloodType]].forEach(([label,value]) => {
      const fact = document.createElement('div'); fact.className = 'fact'; fact.innerHTML = '<small></small><strong></strong>'; fact.querySelector('small').textContent = label; fact.querySelector('strong').textContent = value; facts.append(fact);
    });
    profile.append(facts);
    [[t('diagnosis'),patient.diagnosis,''],[t('allergies'),patient.allergies,patient.allergies === 'None reported' ? '' : 'allergy-value'],[t('visitNotes'),patient.notes,'']].forEach(([label,value,className]) => {
      const block = document.createElement('div'); block.className = 'profile-block'; block.innerHTML = '<h3></h3><p></p>'; block.querySelector('h3').textContent = label; block.querySelector('p').textContent = value === 'None reported' ? t('noAllergies') : value; if (className) block.querySelector('p').className = className; profile.append(block);
    });
    renderPrescriptions();
    vitalsModule.setPatient({ id: patient.id, name: patient.name });
  }

  function renderAppointments() {
    appointmentRows.forEach(row => {
      const status = window.SANAD_APPOINTMENT_STATUS.get(row.dataset.patientId);
      const badge = row.querySelector('.appointment-status-badge');
      row.dataset.status = status;
      row.classList.toggle('selected', row.dataset.patientId === selectedPatient.dataset.id);
      row.classList.toggle('is-cancelled', status === 'cancelled');
      badge.textContent = t(status);
      badge.className = `appointment-status-badge status-${status}`;
    });
    renderSharedAppointments();
    document.getElementById('appointmentCount').textContent =
      appointmentRows.length + window.SANAD_SHARED_APPOINTMENTS.list().length;
  }

  function renderSharedAppointments() {
    sharedAppointmentsBody.querySelectorAll('.shared-appointment-row').forEach(row => row.remove());
    window.SANAD_SHARED_APPOINTMENTS.list().forEach(appointment => {
      const row = document.createElement('tr');
      row.className = 'appointment-row shared-appointment-row';
      row.dataset.patientId = appointment.patientId || appointment.id;
      row.dataset.time = appointment.time;
      row.dataset.type = 'consultation';
      row.dataset.status = appointment.status;
      const values = [appointment.time, appointment.patient, appointment.patientId || appointment.id];
      values.forEach((value, index) => {
        const cell = document.createElement('td');
        cell.textContent = value;
        if (index === 1) cell.dir = 'auto';
        row.appendChild(cell);
      });
      const typeCell = document.createElement('td');
      typeCell.textContent = t('consultation');
      row.appendChild(typeCell);
      const statusCell = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `appointment-status-badge status-${appointment.status}`;
      badge.textContent = t(appointment.status);
      statusCell.appendChild(badge);
      row.appendChild(statusCell);
      sharedAppointmentsBody.appendChild(row);
    });
  }

  function renderPrescriptions() {
    const list = document.getElementById('prescriptionList');
    list.replaceChildren();
    const prescriptions = selectedPatient.querySelector('.patient-prescriptions');
    if (!prescriptions.children.length) {
      const empty = document.createElement('div'); empty.className = 'empty-state'; empty.textContent = t('noPrescriptions'); list.append(empty); return;
    }
    [...prescriptions.children].reverse().forEach(entry => list.append(entry.cloneNode(true)));
  }

  const results = document.getElementById('patientSearchResults');
  function choosePatient(patient) {
    selectedPatient = patient;
    results.hidden = true;
    document.getElementById('patientSearch').value = '';
    renderAppointments();
    renderPatientProfile();
  }
  function searchPatients() {
    const query = document.getElementById('patientSearch').value.trim().toLowerCase();
    results.replaceChildren();
    if (!query) { results.hidden = true; return; }
    const matches = patientRecords.filter(patient => patient.dataset.id.toLowerCase().includes(query) || patient.dataset.name.toLowerCase().includes(query)).slice(0,6);
    if (!matches.length) {
      const empty = document.createElement('div'); empty.className = 'no-results'; empty.textContent = t('noMatches'); results.append(empty);
    } else {
      matches.forEach(patient => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'patient-result'; button.setAttribute('role','option');
        const name = document.createElement('span'); name.textContent = patient.dataset.name;
        const id = document.createElement('small'); id.textContent = patient.dataset.id;
        button.append(name,id); button.addEventListener('click', () => choosePatient(patient)); results.append(button);
      });
    }
    results.hidden = false;
  }
  document.getElementById('patientSearch').addEventListener('input', searchPatients);
  document.getElementById('patientSearch').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); searchPatients(); results.querySelector('.patient-result')?.click(); } });
  document.getElementById('searchPatientButton').addEventListener('click', searchPatients);
  document.addEventListener('click', event => { if (!event.target.closest('.patient-search-panel')) results.hidden = true; });
  document.getElementById('prescriptionForm').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!selectedPatient || !form.reportValidity()) { showToast(t('medicationRequired')); return; }
    const data = new FormData(form);
    const entry = document.createElement('article');
    entry.className = 'prescription-entry';
    const title = document.createElement('strong');
    title.textContent = `${String(data.get('medication')).trim()} · ${String(data.get('dosage')).trim()}`;
    const details = document.createElement('p');
    const instructions = String(data.get('instructions') || '').trim();
    details.textContent = `${String(data.get('frequency')).trim()} · ${String(data.get('duration')).trim()}${instructions ? ` · ${instructions}` : ''}`;
    entry.append(title,details);
    selectedPatient.querySelector('.patient-prescriptions').append(entry);
    form.reset();
    renderPrescriptions();
    showToast(`${t('prescriptionSaved')} ${selectedPatient.dataset.name}.`);
  });

  appointmentRows.forEach(row => {
    row.addEventListener('click', event => {
      selectedPatient = patientRecords.find(patient => patient.dataset.id === row.dataset.patientId);
      renderAppointments();
      renderPatientProfile();
    });
  });

  /* ===== Patient Vitals & Clinical Observations (frontend module) =====
     Records blood pressure, weight, heart rate and temperature only.
     Data lives in localStorage under `sanad_patient_vitals`, keyed by patient ID
     (or a normalised name when no ID is known), so the nurse workspace and the
     doctor's Patient Profile always show the same history. */
  const VITALS_STORAGE_KEY = 'sanad_patient_vitals';
  const VITALS_ROSTER = [
    ['P-10482', 'Mariam Hassan'],
    ['P-10483', 'Omar Nabil'],
    ['P-10484', 'Salma Mahmoud'],
    ['P-10485', 'Youssef Amin'],
    ['P-10486', 'Nour Adel']
  ];
  const VITAL_ORDER = ['bp', 'weight', 'hr', 'temp'];
  const VITAL_TYPES = {
    bp: {
      label: 'vitalBp', record: 'recordBp', unit: 'unitBp',
      fields: [
        { name: 'systolic', label: 'fieldSystolic', min: 50, max: 260, step: 1 },
        { name: 'diastolic', label: 'fieldDiastolic', min: 30, max: 160, step: 1 }
      ]
    },
    weight: {
      label: 'vitalWeight', record: 'recordWeight', unit: 'unitWeight',
      fields: [{ name: 'weight', label: 'fieldWeight', min: 1, max: 400, step: 0.1 }]
    },
    hr: {
      label: 'vitalHr', record: 'recordHr', unit: 'unitHr',
      fields: [{ name: 'hr', label: 'fieldHr', min: 20, max: 300, step: 1 }]
    },
    temp: {
      label: 'vitalTemp', record: 'recordTemp', unit: 'unitTemp',
      fields: [{ name: 'temp', label: 'fieldTemp', min: 30, max: 45, step: 0.1 }]
    }
  };
  const VITAL_ICONS = {
    bp: '<path d="M4 16a8 8 0 1 1 16 0"/><path d="m12 16 4-5"/>',
    weight: '<path d="M6 8h12l2 12H4L6 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/>',
    hr: '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
    temp: '<path d="M14 14.8V5a2 2 0 1 0-4 0v9.8a4 4 0 1 0 4 0Z"/>'
  };

  function vitalsPatientKey(name, id) {
    if (id) return id;
    const cleanName = String(name || '').trim().replace(/\s+/g, ' ').toLowerCase();
    const known = VITALS_ROSTER.find(([, rosterName]) => rosterName.toLowerCase() === cleanName);
    return known ? known[0] : `name:${cleanName}`;
  }

  function createVitalsModule({ root, role, getLang, getUserName, getPatients, canRecord = true }) {
    const state = { patient: null, mode: 'view', draft: {}, filter: 'all', error: '', notice: '', pendingFocus: '' };
    const vt = key => {
      const dictionary = TRANSLATIONS.vitals;
      return (dictionary[getLang()] && dictionary[getLang()][key]) || dictionary.en[key] || key;
    };
    const numberFormatter = () => new Intl.NumberFormat(getLang() === 'ar' ? 'ar-EG' : 'en-US', { maximumFractionDigits: 1 });
    const formatNumber = value => numberFormatter().format(value);
    const el = (tag, className, text) => {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    };
    const makeIcon = type => {
      const wrap = el('span', 'vitals-icon');
      wrap.setAttribute('aria-hidden', 'true');
      wrap.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${VITAL_ICONS[type]}</svg>`;
      return wrap;
    };

    function readStore() {
      try {
        const parsed = JSON.parse(localStorage.getItem(VITALS_STORAGE_KEY) || '{}');
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
      } catch (error) {
        return {};
      }
    }
    function isValidEntry(entry) {
      return Boolean(entry && VITAL_TYPES[entry.type] && entry.values &&
        typeof entry.recordedAt === 'string' && !Number.isNaN(Date.parse(entry.recordedAt)) &&
        VITAL_TYPES[entry.type].fields.every(field => Number.isFinite(entry.values[field.name])));
    }
    function entriesFor(key) {
      const record = readStore()[key];
      if (!record || !Array.isArray(record.entries)) return [];
      return record.entries.filter(isValidEntry).sort((a, b) => b.recordedAt.localeCompare(a.recordedAt));
    }
    function describe(type, values) {
      const first = VITAL_TYPES[type].fields[0].name;
      const number = type === 'bp' ? `${formatNumber(values.systolic)}/${formatNumber(values.diastolic)}` : formatNumber(values[first]);
      return { number, unit: vt(VITAL_TYPES[type].unit) };
    }
    function valueNode(type, values, className) {
      const parts = describe(type, values);
      const wrap = el('span', className);
      const number = el('bdi', 'vitals-number', parts.number);
      number.dir = 'ltr';
      wrap.append(number, document.createTextNode(' '), el('span', 'vitals-unit', parts.unit));
      return wrap;
    }
    function metaText(entry) {
      const when = new Date(entry.recordedAt).toLocaleString(getLang() === 'ar' ? 'ar-EG' : 'en-GB', {
        day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
      });
      const by = entry.recordedBy && entry.recordedBy.name
        ? ` · ${vt('recordedBy')} ${entry.recordedBy.name} (${vt(entry.recordedBy.role === 'doctor' ? 'roleDoctor' : 'roleNurse')})`
        : '';
      return `${when}${by}`;
    }

    function validate(type) {
      const values = {};
      for (const field of VITAL_TYPES[type].fields) {
        const raw = String(state.draft[field.name] ?? '').trim();
        if (!raw) return { error: vt('errRequired') };
        const number = Number(raw);
        if (!Number.isFinite(number) || number < field.min || number > field.max) {
          return { error: `${vt(field.label)}: ${vt('errRange')} ${formatNumber(field.min)}–${formatNumber(field.max)}.` };
        }
        if (field.step === 1 && !Number.isInteger(number)) return { error: `${vt(field.label)}: ${vt('errWhole')}` };
        values[field.name] = field.step === 1 ? number : Math.round(number * 10) / 10;
      }
      if (type === 'bp' && values.systolic <= values.diastolic) return { error: vt('errBpOrder') };
      return { values };
    }
    function saveReading(type) {
      if (!canRecord) return;
      const result = validate(type);
      if (result.error) {
        state.error = result.error;
        state.notice = '';
        state.pendingFocus = `field-${VITAL_TYPES[type].fields[0].name}`;
        render();
        return;
      }
      const patient = state.patient;
      const store = readStore();
      const record = store[patient.key] && Array.isArray(store[patient.key].entries)
        ? store[patient.key]
        : { entries: [] };
      record.name = patient.name;
      record.patientId = patient.id || '';
      record.entries.push({
        id: `vital-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        type,
        values: result.values,
        recordedAt: new Date().toISOString(),
        recordedBy: { name: getUserName(), role }
      });
      store[patient.key] = record;
      try {
        localStorage.setItem(VITALS_STORAGE_KEY, JSON.stringify(store));
      } catch (error) {
        state.error = vt('errStorage');
        render();
        return;
      }
      state.notice = `${vt('savedNotice')} ${patient.name}`;
      state.error = '';
      state.mode = 'view';
      state.draft = {};
      state.pendingFocus = `action-${type}`;
      render();
    }

    function currentPatients() {
      if (typeof getPatients === 'function') return getPatients();
      return state.patient ? [state.patient] : [];
    }
    function selectPatient(patient) {
      const changed = !state.patient || state.patient.key !== patient.key;
      state.patient = patient;
      if (changed) {
        state.mode = 'view';
        state.draft = {};
        state.error = '';
        state.notice = '';
      }
    }

    function buildActions() {
      const group = el('div', 'vitals-actions');
      group.setAttribute('role', 'group');
      group.setAttribute('aria-label', vt('quickActions'));
      VITAL_ORDER.forEach(type => {
        const button = el('button', 'vitals-action-button');
        button.type = 'button';
        button.dataset.focusKey = `action-${type}`;
        button.setAttribute('aria-pressed', String(state.mode === type));
        button.classList.toggle('is-active', state.mode === type);
        button.append(makeIcon(type), el('span', '', vt(VITAL_TYPES[type].record)));
        button.addEventListener('click', () => {
          if (state.mode !== type) { state.draft = {}; state.error = ''; }
          state.mode = type;
          state.notice = '';
          state.pendingFocus = `field-${VITAL_TYPES[type].fields[0].name}`;
          render();
        });
        group.append(button);
      });
      const view = el('button', 'vitals-action-button is-secondary');
      view.type = 'button';
      view.dataset.focusKey = 'action-view';
      view.append(el('span', '', vt('viewVitals')));
      view.addEventListener('click', () => {
        state.mode = 'view';
        state.error = '';
        state.pendingFocus = 'anchor';
        render();
      });
      group.append(view);
      return group;
    }

    function buildForm(type) {
      const spec = VITAL_TYPES[type];
      const form = el('form', 'vitals-form');
      form.noValidate = true;
      const legend = el('h4', 'vitals-form-title');
      legend.append(makeIcon(type), document.createTextNode(vt(spec.record)));
      form.append(legend);
      const fields = el('div', 'vitals-form-fields');
      spec.fields.forEach(field => {
        const wrap = el('label', 'vitals-field');
        wrap.append(el('span', '', vt(field.label)));
        const input = el('input');
        input.type = 'number';
        input.inputMode = field.step === 1 ? 'numeric' : 'decimal';
        input.name = field.name;
        input.min = String(field.min);
        input.max = String(field.max);
        input.step = String(field.step);
        input.required = true;
        input.value = state.draft[field.name] ?? '';
        input.dataset.focusKey = `field-${field.name}`;
        input.addEventListener('input', () => { state.draft[field.name] = input.value; });
        wrap.append(input);
        fields.append(wrap);
      });
      form.append(fields);
      if (state.error) {
        const error = el('p', 'vitals-message is-error', state.error);
        error.setAttribute('role', 'alert');
        form.append(error);
      }
      const actions = el('div', 'vitals-form-actions');
      const save = el('button', 'primary-button', vt('saveReading'));
      save.type = 'submit';
      const cancel = el('button', 'vitals-secondary-button', vt('cancel'));
      cancel.type = 'button';
      cancel.dataset.focusKey = 'cancel';
      cancel.addEventListener('click', () => {
        state.mode = 'view';
        state.draft = {};
        state.error = '';
        state.pendingFocus = `action-${type}`;
        render();
      });
      actions.append(save, cancel);
      form.append(actions);
      form.addEventListener('submit', event => {
        event.preventDefault();
        saveReading(type);
      });
      return form;
    }

    function buildCards(entries) {
      const cards = el('div', 'vitals-cards');
      VITAL_ORDER.forEach(type => {
        const latest = entries.find(entry => entry.type === type);
        const card = el('article', 'vitals-card');
        const head = el('div', 'vitals-card-head');
        head.append(makeIcon(type), el('span', 'vitals-card-label', vt(VITAL_TYPES[type].label)));
        card.append(head);
        if (latest) {
          card.append(valueNode(type, latest.values, 'vitals-card-value'), el('small', 'vitals-card-meta', metaText(latest)));
        } else {
          card.classList.add('is-empty');
          card.append(el('span', 'vitals-card-value is-empty', vt('notRecorded')));
        }
        cards.append(card);
      });
      return cards;
    }

    function buildFilter() {
      const filterWrap = el('label', 'vitals-filter');
      filterWrap.append(el('span', 'vitals-visually-hidden', vt('filterLabel')));
      const select = el('select');
      select.dataset.focusKey = 'filter';
      [['all', vt('filterAll')], ...VITAL_ORDER.map(type => [type, vt(VITAL_TYPES[type].label)])].forEach(([value, label]) => {
        const option = el('option', '', label);
        option.value = value;
        select.append(option);
      });
      select.value = state.filter;
      select.addEventListener('change', () => { state.filter = select.value; state.pendingFocus = 'filter'; render(); });
      filterWrap.append(select);
      return filterWrap;
    }

    function buildHistory(entries) {
      const section = el('div', 'vitals-history');
      if (canRecord) {
        const head = el('div', 'vitals-history-head');
        head.append(el('h4', 'vitals-subtitle', vt('vitalsHistory')), buildFilter());
        section.append(head);
      }
      const visible = entries.filter(entry => state.filter === 'all' || entry.type === state.filter);
      if (!visible.length) {
        section.append(el('p', 'vitals-empty', vt('historyEmpty')));
        return section;
      }
      const list = el('ul', 'vitals-history-list');
      visible.forEach(entry => {
        const item = el('li', 'vitals-history-item');
        const text = el('div', 'vitals-history-text');
        text.append(el('strong', '', vt(VITAL_TYPES[entry.type].label)), el('small', '', metaText(entry)));
        item.append(makeIcon(entry.type), text, valueNode(entry.type, entry.values, 'vitals-history-value'));
        list.append(item);
      });
      section.append(list);
      return section;
    }

    function render() {
      if (!root) return;
      const patients = currentPatients();
      if (typeof getPatients === 'function') {
        if (!state.patient || !patients.some(patient => patient.key === state.patient.key)) {
          if (patients.length) selectPatient(patients[0]);
        } else {
          state.patient = patients.find(patient => patient.key === state.patient.key);
        }
      }
      const active = document.activeElement;
      if (!state.pendingFocus && active && root.contains(active) && active.dataset.focusKey && active.dataset.focusKey !== 'anchor') state.pendingFocus = active.dataset.focusKey;

      const vitalsPanel = el('section', `vitals-module vitals-${role}`);
      vitalsPanel.setAttribute('aria-labelledby', 'vitalsModuleTitle');
      const header = el('div', 'vitals-header');
      const heading = el('div', 'vitals-heading');
      if (canRecord) heading.append(el('span', 'section-kicker', vt('vitalsKicker')));
      const title = el('h2', 'vitals-title', vt('vitalsTitle'));
      title.id = 'vitalsModuleTitle';
      heading.append(title);
      if (canRecord) heading.append(el('p', 'vitals-intro', vt('vitalsIntro')));
      const live = el('span', 'vitals-live');
      live.append(el('span', 'vitals-live-dot'), document.createTextNode(vt('vitalsLive')));
      header.append(heading, canRecord ? live : buildFilter());
      vitalsPanel.append(header);

      if (typeof getPatients === 'function') {
        const picker = el('label', 'vitals-field vitals-patient-picker');
        picker.append(el('span', '', vt('vitalsPatient')));
        const select = el('select');
        select.dataset.focusKey = 'patient';
        patients.forEach(patient => {
          const option = el('option', '', patient.id ? `${patient.name} · ${patient.id}` : patient.name);
          option.value = patient.key;
          select.append(option);
        });
        if (state.patient) select.value = state.patient.key;
        select.addEventListener('change', () => {
          const next = patients.find(patient => patient.key === select.value);
          if (next) { selectPatient(next); state.pendingFocus = 'patient'; render(); }
        });
        picker.append(select);
        vitalsPanel.append(picker);
      } else if (state.patient && canRecord) {
        const chip = el('p', 'vitals-patient-chip');
        chip.append(el('span', '', vt('vitalsPatient')), el('strong', '', state.patient.id ? `${state.patient.name} · ${state.patient.id}` : state.patient.name));
        vitalsPanel.append(chip);
      }

      if (!state.patient) {
        vitalsPanel.append(el('p', 'vitals-empty', vt('vitalsNoPatient')));
      } else {
        const entries = entriesFor(state.patient.key);
        if (canRecord) vitalsPanel.append(buildActions());
        if (state.notice) {
          const notice = el('p', 'vitals-message is-success', state.notice);
          notice.setAttribute('role', 'status');
          vitalsPanel.append(notice);
        }
        if (canRecord && VITAL_TYPES[state.mode]) vitalsPanel.append(buildForm(state.mode));
        if (canRecord) {
          const latestHeading = el('h4', 'vitals-subtitle', vt('latestReadings'));
          latestHeading.tabIndex = -1;
          latestHeading.dataset.focusKey = 'anchor';
          vitalsPanel.append(latestHeading, buildCards(entries));
        }
        vitalsPanel.append(buildHistory(entries));
      }
      root.replaceChildren(vitalsPanel);

      const focusKey = state.pendingFocus;
      state.pendingFocus = '';
      if (focusKey) {
        const target = root.querySelector(`[data-focus-key="${focusKey}"]`);
        if (target) {
          target.focus({ preventScroll: focusKey === 'anchor' });
          if (focusKey === 'anchor') {
            target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
          }
        }
      }
    }

    window.addEventListener('storage', event => {
      if (event.key === VITALS_STORAGE_KEY || event.key === null) render();
    });

    return {
      render,
      refresh: render,
      t: vt,
      setPatient(patient) {
        selectPatient({ key: vitalsPatientKey(patient.name, patient.id), id: patient.id || '', name: patient.name });
        render();
      }
    };
  }

  const vitalsModule = createVitalsModule({
    root: document.getElementById('patientVitalsRoot'),
    role: 'doctor',
    getLang: () => lang,
    getUserName: () => doctorName,
    canRecord: false
  });

  window.SANAD_APPOINTMENT_STATUS.subscribe(() => renderAppointments());
  window.SANAD_SHARED_APPOINTMENTS.subscribe(renderAppointments);
  updateLanguage();
})();
