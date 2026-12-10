(() => {
  let lang = document.documentElement.lang === 'ar' ? 'ar' : 'en';
  let theme = localStorage.getItem('sanad_theme') === 'dark' ? 'dark' : 'light';
  if (sessionStorage.getItem('isLoggedIn') !== 'true' || sessionStorage.getItem('userRole') !== 'nurse') {
    location.replace(`login.html?${new URLSearchParams({lang,theme})}`);
    return;
  }

  document.body.classList.add('authorized');
  document.documentElement.classList.toggle('dark', theme === 'dark');
  document.documentElement.setAttribute('data-theme', theme);
  document.body.classList.toggle('dark', theme === 'dark');
  document.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"], input[type="search"], table td, .patient-name').forEach(element => element.setAttribute('dir', 'auto'));
  document.getElementById('todayLabel').textContent = new Date().toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-EG', {weekday:'short',year:'numeric',month:'short',day:'numeric'});

  const panels = Array.from(document.querySelectorAll('[data-panel]'));
  const navLinks = Array.from(document.querySelectorAll('#nurseNav [data-section]'));
  let activeSection = '';
  function updateActiveNav(sectionId, updateLocation = false) {
    navLinks.forEach(link => link.classList.toggle('active', link.dataset.section === sectionId));
    panels.forEach(panel => panel.classList.toggle('active-section', panel.dataset.panel === sectionId));
    if (activeSection === sectionId) return;
    activeSection = sectionId;
    if (updateLocation) {
      const routeParams = new URLSearchParams(location.search);
      routeParams.set('lang', lang);
      routeParams.set('theme', theme);
      history.replaceState({ section: sectionId }, '', `${location.pathname}?${routeParams}#${sectionId}`);
    }
  }
  function syncActiveSection() {
    if (!panels.length) return;
    const activationPoint = window.innerHeight * 0.3;
    let currentPanel = panels[0];
    panels.forEach(panel => {
      if (panel.getBoundingClientRect().top <= activationPoint) currentPanel = panel;
    });
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
      currentPanel = panels[panels.length - 1];
    }
    updateActiveNav(currentPanel.dataset.panel, true);
  }
  let scrollSyncScheduled = false;
  function scheduleSectionSync() {
    if (scrollSyncScheduled) return;
    scrollSyncScheduled = true;
    window.requestAnimationFrame(() => {
      scrollSyncScheduled = false;
      syncActiveSection();
    });
  }
  navLinks.forEach(link => {
    link.addEventListener('click', event => {
      event.preventDefault();
      const section = link.dataset.section;
      const target = document.getElementById(section);
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      updateActiveNav(section, true);
    });
  });
  window.addEventListener('scroll', scheduleSectionSync, { passive: true });
  window.addEventListener('resize', scheduleSectionSync);
  scheduleSectionSync();

  const themeIcons = {
    light: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>',
    dark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.5 1.5m11.2 11.2 1.5 1.5M2 12h2m16 0h2M4.9 19.1l1.5-1.5m12.7-12.7 1.5-1.5"/></svg>'
  };
  const themeToggle = document.getElementById('themeToggle');
  themeToggle.innerHTML = themeIcons[theme];
  themeToggle.addEventListener('click', () => {
    theme = theme === 'dark' ? 'light' : 'dark';
    localStorage.setItem('sanad_theme', theme);
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.documentElement.setAttribute('data-theme', theme);
    document.body.classList.toggle('dark', theme === 'dark');
    themeToggle.innerHTML = themeIcons[theme];
    if (analyticsView) analyticsView.update({ theme });
    const current = new URLSearchParams(location.search);
    current.set('theme', theme);
    history.replaceState(null, '', `${location.pathname}?${current}${location.hash}`);
  });
  document.getElementById('logoutButton').addEventListener('click', () => {
    sessionStorage.removeItem('isLoggedIn');
    sessionStorage.removeItem('userRole');
    localStorage.removeItem('sanad_session_active');
    localStorage.removeItem('sanad_session_role');
    localStorage.removeItem('sanad_session_name');
    localStorage.removeItem('admin_role');
    location.href = `index.html?${new URLSearchParams({lang,theme})}`;
  });

  const defaultAssignedDoctors = ['Dr. Anya Sharma', 'Dr. Omar Farouk', 'Dr. Layla Hassan'];
  window.__SANAD_NURSE_SESSION__ = window.__SANAD_NURSE_SESSION__ || {
    name: localStorage.getItem('sanad_session_name') || 'Nurse Nadia',
    assignedDoctors: defaultAssignedDoctors
  };
  const nurseSession = window.__SANAD_NURSE_SESSION__;
  const assignedDoctors = nurseSession.assignedDoctors;
  if (!Array.isArray(assignedDoctors) || assignedDoctors.length < 1 || assignedDoctors.length > 3 ||
      assignedDoctors.some(doctor => typeof doctor !== 'string' || !doctor.trim())) {
    throw new Error('The nurse session must include one to three assigned doctors.');
  }
  const scheduleRows = document.getElementById('scheduleRows');
  const requestRows = document.getElementById('requestRows');
  const selectedDate = document.getElementById('selectedDate');
  const scheduleView = document.getElementById('scheduleView');
  const doctorFilter = document.getElementById('doctorFilter');
  const scheduleForm = document.getElementById('scheduleForm');
  const nurseToday = new Date();
  nurseToday.setHours(0, 0, 0, 0);
  const todayValue = localDateValue(nurseToday);
  const translate = text => window.sanadTranslate(text, lang);
  const scheduleStatuses = ['scheduled', 'completed', 'postponed', 'cancelled'];
  const requestStorageKey = 'sanad_appointment_requests';
  let requests;
  let analyticsView;

  function localDateValue(date) {
    const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return localDate.toISOString().slice(0, 10);
  }
  function addDays(dateValue, days) {
    const date = new Date(`${dateValue}T00:00:00`);
    date.setDate(date.getDate() + days);
    return localDateValue(date);
  }
  function emptyRow(container, message, columnCount) {
    const row = document.createElement('tr');
    const cell = document.createElement('td');
    cell.colSpan = columnCount;
    cell.textContent = translate(message);
    row.appendChild(cell);
    container.appendChild(row);
  }
  function actionButton(label, action, className = 'row-action') {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.dataset.action = action;
    button.textContent = translate(label);
    return button;
  }
  function tableCell(text, className = '') {
    const cell = document.createElement('td');
    if (className) cell.className = className;
    cell.textContent = text;
    cell.dir = 'auto';
    return cell;
  }
  function formatDate(dateValue) {
    return new Date(`${dateValue}T00:00:00`).toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-GB', {
      day: '2-digit', month: 'short', year: 'numeric'
    });
  }
  function renderAssignedDoctors() {
    const badgeContainer = document.getElementById('assignedDoctorBadges');
    badgeContainer.replaceChildren();
    assignedDoctors.forEach(doctor => {
      const badge = document.createElement('span');
      badge.className = 'status-pill nurse-doctor-badge';
      badge.textContent = translate(doctor);
      badgeContainer.appendChild(badge);
    });
    document.getElementById('nurseGreeting').textContent = nurseSession.name;
    document.getElementById('nurseGreeting').setAttribute('aria-label', nurseSession.name);
  }
  function populateDoctorOptions() {
    const options = [
      [doctorFilter, true],
      [scheduleForm.elements.doctor, false]
    ];
    options.forEach(([select, includeAll]) => {
      const selectedValue = select.value;
      select.replaceChildren();
      if (includeAll) {
        const allOption = document.createElement('option');
        allOption.value = 'all';
        allOption.textContent = translate('All doctors');
        select.appendChild(allOption);
      } else {
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = translate('Select a doctor');
        select.appendChild(placeholder);
      }
      assignedDoctors.forEach(doctor => {
        const option = document.createElement('option');
        option.value = doctor;
        option.textContent = translate(doctor);
        select.appendChild(option);
      });
      if ([...select.options].some(option => option.value === selectedValue)) select.value = selectedValue;
    });
  }
  function readRequests() {
    const stored = localStorage.getItem(requestStorageKey);
    if (stored === null) {
      const seededRequests = [
        { id: 'request-mariam', patient: 'Mariam Hassan', doctor: assignedDoctors[0], date: addDays(todayValue, 1), time: '09:00', status: 'pending' },
        { id: 'request-omar', patient: 'Omar Nabil', doctor: assignedDoctors[Math.min(1, assignedDoctors.length - 1)], date: addDays(todayValue, 2), time: '10:30', status: 'pending' },
        { id: 'request-salma', patient: 'Salma Mahmoud', doctor: assignedDoctors[Math.min(2, assignedDoctors.length - 1)], date: addDays(todayValue, 3), time: '12:00', status: 'pending' }
      ];
      localStorage.setItem(requestStorageKey, JSON.stringify(seededRequests));
      return seededRequests;
    }
    const parsed = JSON.parse(stored);
    if (!Array.isArray(parsed) || parsed.some(request =>
      !request || typeof request.id !== 'string' || typeof request.patient !== 'string' ||
      typeof request.doctor !== 'string' || typeof request.date !== 'string' ||
      typeof request.time !== 'string' || typeof request.status !== 'string'
    )) {
      throw new Error('Invalid appointment request data.');
    }
    return parsed;
  }
  function saveRequests() {
    localStorage.setItem(requestStorageKey, JSON.stringify(requests));
    renderRequests();
    updateAnalytics();
    vitalsModule.refresh();
  }
  function saveAppointment(appointment) {
    if (!assignedDoctors.includes(appointment.doctor)) {
      throw new Error(translate('The selected doctor is not assigned to this nurse.'));
    }
    window.SANAD_SHARED_APPOINTMENTS.save(appointment);
  }
  function createSeedAppointments() {
    if (window.SANAD_SHARED_APPOINTMENTS.list().length) return;
    const examples = [
      ['P-10482', 'Mariam Hassan', 0, '08:30'],
      ['P-10483', 'Omar Nabil', 1, '09:15'],
      ['P-10484', 'Salma Mahmoud', 2, '10:00']
    ];
    examples.forEach(([patientId, patient, doctorIndex, time]) => {
      saveAppointment({
        id: `nurse-demo-${patientId}`,
        patient,
        patientId,
        doctor: assignedDoctors[Math.min(doctorIndex, assignedDoctors.length - 1)],
        date: todayValue,
        time,
        status: 'scheduled'
      });
    });
  }
  function renderSchedule() {
    scheduleRows.replaceChildren();
    const startDate = selectedDate.value;
    const endDate = scheduleView.value === 'week' ? addDays(startDate, 6) : startDate;
    const filterDoctor = doctorFilter.value;
    const appointments = window.SANAD_SHARED_APPOINTMENTS.list()
      .filter(appointment =>
        assignedDoctors.includes(appointment.doctor) &&
        appointment.date >= startDate && appointment.date <= endDate &&
        (filterDoctor === 'all' || appointment.doctor === filterDoctor)
      )
      .sort((left, right) => left.date.localeCompare(right.date) || left.time.localeCompare(right.time));
    if (!appointments.length) {
      emptyRow(scheduleRows, 'No appointments in this date range.', 6);
      return;
    }
    appointments.forEach(appointment => {
      const row = document.createElement('tr');
      row.dataset.appointmentId = appointment.id;
      row.append(
        tableCell(appointment.patient, 'patient-name'),
        tableCell(translate(appointment.doctor)),
        tableCell(formatDate(appointment.date)),
        tableCell(appointment.time)
      );
      const statusCell = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `status-pill ${appointment.status}`;
      badge.textContent = translate(appointment.status[0].toUpperCase() + appointment.status.slice(1));
      statusCell.appendChild(badge);
      const actionsCell = document.createElement('td');
      const actions = document.createElement('div');
      actions.className = 'row-actions';
      actions.append(actionButton('Edit', 'edit'), actionButton('Delete', 'delete'));
      actionsCell.appendChild(actions);
      row.append(statusCell, actionsCell);
      scheduleRows.appendChild(row);
    });
  }
  function renderRequests() {
    requestRows.replaceChildren();
    requests.filter(request => assignedDoctors.includes(request.doctor))
      .sort((left, right) => left.date.localeCompare(right.date) || left.time.localeCompare(right.time))
      .forEach(request => {
        const row = document.createElement('tr');
        row.dataset.requestId = request.id;
        row.append(
          tableCell(request.patient, 'patient-name'),
          tableCell(translate(request.doctor)),
          tableCell(formatDate(request.date)),
          tableCell(request.time)
        );
        const statusCell = document.createElement('td');
        const statusLabel = request.status === 'pending' ? 'Pending'
          : request.status === 'approved' ? 'Approved'
            : request.status === 'rejected' ? 'Rejected' : 'Rescheduled';
        const badge = document.createElement('span');
        badge.className = `status-pill ${request.status === 'rejected' ? 'cancelled' : request.status === 'rescheduled' ? 'rescheduled' : request.status === 'approved' ? 'completed' : 'pending'}`;
        badge.textContent = translate(statusLabel);
        statusCell.appendChild(badge);
        const actionsCell = document.createElement('td');
        const actions = document.createElement('div');
        actions.className = 'row-actions';
        if (request.status !== 'approved' && request.status !== 'rejected') {
          actions.append(actionButton('Approve', 'approve'), actionButton('Reject', 'reject'), actionButton('Reschedule', 'reschedule'));
        }
        actionsCell.appendChild(actions);
        row.append(statusCell, actionsCell);
        requestRows.appendChild(row);
      });
    if (!requestRows.children.length) emptyRow(requestRows, 'No appointment requests for your assigned doctors.', 6);
  }
  function updateStaticLanguage() {
    document.querySelectorAll('[data-nurse-i18n]').forEach(element => {
      element.textContent = translate(element.dataset.nurseI18n);
    });
    populateDoctorOptions();
    renderAssignedDoctors();
    renderSchedule();
    renderRequests();
    vitalsModule.render();
    document.getElementById('vitalsNavLink').textContent = vitalsModule.t('vitalsNav');
    document.getElementById('todayLabel').textContent = new Date().toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-EG', {
      weekday: 'short', year: 'numeric', month: 'short', day: 'numeric'
    });
    document.getElementById('languageToggle').textContent = lang === 'ar' ? 'EN' : 'العربية';
    if (analyticsView) analyticsView.update({ language: lang });
  }
  function updateAnalytics() {
    if (!analyticsView) return;
    analyticsView.updateContext({
      assignedDoctors,
      appointments: window.SANAD_SHARED_APPOINTMENTS.list(),
      requests
    });
  }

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
      const title = el(role === 'nurse' ? 'h2' : 'h3', 'vitals-title', vt('vitalsTitle'));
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

  function nurseVitalsPatients() {
    const known = new Map();
    const add = (name, id) => {
      const cleanName = String(name || '').trim();
      if (!cleanName) return;
      const key = vitalsPatientKey(cleanName, id);
      if (!known.has(key)) known.set(key, { key, name: cleanName, id: key.startsWith('name:') ? '' : key });
    };
    VITALS_ROSTER.forEach(([id, name]) => add(name, id));
    window.SANAD_SHARED_APPOINTMENTS.list().forEach(appointment => add(appointment.patient, appointment.patientId));
    (requests || []).forEach(request => add(request.patient));
    return [...known.values()];
  }
  const vitalsModule = createVitalsModule({
    root: document.getElementById('patientVitalsRoot'),
    role: 'nurse',
    getLang: () => lang,
    getUserName: () => nurseSession.name,
    getPatients: nurseVitalsPatients
  });

  selectedDate.min = todayValue;
  selectedDate.value = todayValue;
  scheduleForm.elements.date.min = todayValue;
  scheduleForm.elements.date.value = todayValue;
  populateDoctorOptions();
  requests = readRequests();
  createSeedAppointments();
  analyticsView = window.SANAD_ANALYTICS.mount(document.querySelector('[data-analytics-root]'), {
    role: 'nurse',
    language: lang,
    context: {
      assignedDoctors,
      appointments: window.SANAD_SHARED_APPOINTMENTS.list(),
      requests
    }
  });
  updateStaticLanguage();
  selectedDate.addEventListener('change', renderSchedule);
  scheduleView.addEventListener('change', renderSchedule);
  doctorFilter.addEventListener('change', renderSchedule);
  window.SANAD_SHARED_APPOINTMENTS.subscribe(() => {
    renderSchedule();
    updateAnalytics();
    vitalsModule.refresh();
  });
  window.addEventListener('storage', event => {
    if (event.key === requestStorageKey) {
      requests = readRequests();
      renderRequests();
      updateAnalytics();
      vitalsModule.refresh();
    }
  });
  window.addEventListener('sanadlanguagechange', event => {
    event.preventDefault();
    lang = event.detail.language;
    updateStaticLanguage();
  });

  function makeInput(type, value, minimum = '') {
    const input = document.createElement('input');
    input.type = type;
    input.value = value;
    if (minimum) input.min = minimum;
    return input;
  }
  function makeDoctorSelect(value) {
    const select = document.createElement('select');
    assignedDoctors.forEach(doctor => {
      const option = document.createElement('option');
      option.value = doctor;
      option.textContent = translate(doctor);
      select.appendChild(option);
    });
    select.value = value;
    return select;
  }
  scheduleRows.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const row = button.closest('tr');
    const appointment = window.SANAD_SHARED_APPOINTMENTS.list()
      .find(item => item.id === row.dataset.appointmentId);
    if (!appointment) return;
    if (button.dataset.action === 'delete') {
      window.SANAD_SHARED_APPOINTMENTS.remove(appointment.id);
      return;
    }
    if (button.dataset.action === 'cancel-edit') {
      renderSchedule();
      return;
    }
    if (button.dataset.action === 'save-edit') {
      const inputs = row.querySelectorAll('input, select');
      const [doctorInput, dateInput, timeInput, statusInput] = inputs;
      if (!dateInput.value || dateInput.value < todayValue || !timeInput.value) {
        dateInput.setCustomValidity(translate('A future date is required.'));
        dateInput.reportValidity();
        dateInput.setCustomValidity('');
        return;
      }
      saveAppointment({
        ...appointment,
        date: dateInput.value,
        time: timeInput.value,
        doctor: doctorInput.value,
        status: statusInput.value
      });
      return;
    }
    if (button.dataset.action !== 'edit') return;
    row.replaceChildren();
    row.append(tableCell(appointment.patient, 'patient-name'));
    const doctorCell = document.createElement('td');
    const doctorSelect = makeDoctorSelect(appointment.doctor);
    doctorCell.appendChild(doctorSelect);
    const dateCell = document.createElement('td');
    dateCell.appendChild(makeInput('date', appointment.date, todayValue));
    const timeCell = document.createElement('td');
    timeCell.appendChild(makeInput('time', appointment.time));
    const statusCell = document.createElement('td');
    const statusSelect = document.createElement('select');
    statusSelect.dataset.statusSelect = 'true';
    scheduleStatuses.forEach(status => {
      const option = document.createElement('option');
      option.value = status;
      option.textContent = translate(status[0].toUpperCase() + status.slice(1));
      statusSelect.appendChild(option);
    });
    statusSelect.value = appointment.status;
    statusCell.appendChild(statusSelect);
    const actionsCell = document.createElement('td');
    const actions = document.createElement('div');
    actions.className = 'row-actions';
    actions.append(actionButton('Save', 'save-edit'), actionButton('Cancel', 'cancel-edit'));
    actionsCell.appendChild(actions);
    row.append(doctorCell, dateCell, timeCell, statusCell, actionsCell);
  });
  scheduleForm.addEventListener('submit', event => {
    event.preventDefault();
    if (!scheduleForm.reportValidity()) return;
    const values = new FormData(scheduleForm);
    const date = String(values.get('date'));
    const doctor = String(values.get('doctor'));
    if (date < todayValue || !assignedDoctors.includes(doctor)) {
      throw new Error(translate(date < todayValue ? 'A future date is required.' : 'The selected doctor is not assigned to this nurse.'));
    }
    saveAppointment({
      id: `nurse-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      patient: String(values.get('patient')).trim(),
      doctor,
      date,
      time: String(values.get('time')),
      status: 'scheduled'
    });
    scheduleForm.reset();
    scheduleForm.elements.date.value = todayValue;
    scheduleForm.elements.doctor.value = '';
  });
  requestRows.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const request = requests.find(item => item.id === button.closest('tr').dataset.requestId);
    if (!request || !assignedDoctors.includes(request.doctor)) return;
    if (button.dataset.action === 'approve') {
      request.status = 'approved';
      request.appointmentId = request.appointmentId || `request-${request.id}`;
      saveAppointment({
        id: request.appointmentId,
        patient: request.patient,
        doctor: request.doctor,
        date: request.date,
        time: request.time,
        status: 'scheduled'
      });
      saveRequests();
      return;
    }
    if (button.dataset.action === 'reject') {
      request.status = 'rejected';
      saveRequests();
      return;
    }
    if (button.dataset.action === 'cancel-reschedule') {
      renderRequests();
      return;
    }
    if (button.dataset.action === 'save-reschedule') {
      const [dateInput, timeInput] = button.closest('tr').querySelectorAll('input');
      if (!dateInput.value || dateInput.value < todayValue || !timeInput.value) {
        dateInput.setCustomValidity(translate('A future date is required.'));
        dateInput.reportValidity();
        dateInput.setCustomValidity('');
        return;
      }
      request.date = dateInput.value;
      request.time = timeInput.value;
      request.status = 'rescheduled';
      saveRequests();
      return;
    }
    if (button.dataset.action === 'reschedule') {
      const row = button.closest('tr');
      const cells = row.querySelectorAll('td');
      cells[2].replaceChildren(makeInput('date', request.date, todayValue));
      cells[3].replaceChildren(makeInput('time', request.time));
      const actions = cells[5].querySelector('.row-actions');
      actions.replaceChildren(actionButton('Save Reschedule', 'save-reschedule'), actionButton('Cancel', 'cancel-reschedule'));
    }
  });

  const requestedSection = location.hash.slice(1);
  if (panels.some(panel => panel.dataset.panel === requestedSection)) updateActiveNav(requestedSection);
})();
