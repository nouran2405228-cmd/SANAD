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

  const store = window.SANAD_NURSE_STORE;
  const nurseSession = window.__SANAD_NURSE_SESSION__;
  const assignedDoctors = nurseSession.assignedDoctors;
  if (!Array.isArray(assignedDoctors) || 
      assignedDoctors.some(doctor => typeof doctor !== 'string' || !doctor.trim())) {
    throw new Error('The nurse session has an invalid doctor list.');
  }
  const scheduleRows = document.getElementById('scheduleRows');
  const requestRows = document.getElementById('requestRows');
  const serviceRequestRows = document.getElementById('serviceRequestRows');
  const selectedDate = document.getElementById('selectedDate');
  const scheduleView = document.getElementById('scheduleView');
  const doctorFilter = document.getElementById('doctorFilter');
  const scheduleForm = document.getElementById('scheduleForm');
  const nurseToday = new Date();
  nurseToday.setHours(0, 0, 0, 0);
  const todayValue = localDateValue(nurseToday);
  const translate = text => window.sanadTranslate(text, lang);
  const scheduleStatuses = ['scheduled', 'completed', 'postponed', 'cancelled'];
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
  function saveAppointment(appointment) {
    const action = appointment.id ? 'update_appointment' : 'create_appointment';
    return store.send(action, appointment);
  }
  function renderSchedule() {
    scheduleRows.replaceChildren();
    const startDate = selectedDate.value;
    const endDate = scheduleView.value === 'week' ? addDays(startDate, 6) : startDate;
    const filterDoctor = doctorFilter.value;
    const appointments = store.list()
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
  function fillRequestRows(container, items, subject, emptyMessage) {
    container.replaceChildren();
    const open = item => item.status === 'pending' || item.status === 'rescheduled';
    // Requests waiting for a decision come first.
    [...items].sort((left, right) => open(right) - open(left) || left.date.localeCompare(right.date) || left.time.localeCompare(right.time))
      .forEach(request => {
        const row = document.createElement('tr');
        row.dataset.requestId = request.id;
        row.append(
          tableCell(request.patient, 'patient-name'),
          tableCell(subject(request)),
          tableCell(formatDate(request.date)),
          tableCell(request.time)
        );
        const statusCell = document.createElement('td');
        const badge = document.createElement('span');
        const styles = { rejected: 'cancelled', rescheduled: 'rescheduled', approved: 'completed' };
        badge.className = `status-pill ${styles[request.status] || 'pending'}`;
        badge.textContent = translate(request.status[0].toUpperCase() + request.status.slice(1));
        statusCell.appendChild(badge);
        const actionsCell = document.createElement('td');
        const actions = document.createElement('div');
        actions.className = 'row-actions';
        if (open(request)) {
          actions.append(actionButton('Approve', 'approve'), actionButton('Reject', 'reject'), actionButton('Reschedule', 'reschedule'));
        }
        actionsCell.appendChild(actions);
        row.append(statusCell, actionsCell);
        container.appendChild(row);
      });
    if (!container.children.length) emptyRow(container, emptyMessage, 6);
  }
  function renderRequests() {
    fillRequestRows(requestRows, requests.filter(request => assignedDoctors.includes(request.doctor)),
      request => translate(request.doctor), 'No appointment requests for your assigned doctors.');
    fillRequestRows(serviceRequestRows, store.state.serviceRequests,
      request => (lang === 'ar' && request.service_ar) || request.service, 'No lab test or service requests.');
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
      appointments: store.list(),
      requests,
      stats: store.state.stats
    });
  }

  /* ===== Patient Vitals & Clinical Observations (frontend module) =====
     Records blood pressure, weight, heart rate, temperature and blood type.
     Readings are stored in the MySQL table `patient_vitals`. */
  const VITAL_ORDER = ['bp', 'weight', 'hr', 'temp', 'blood'];
  Object.assign(TRANSLATIONS.vitals.en, { vitalBlood: 'Blood Type', recordBlood: 'Record Blood Type', fieldBlood: 'Blood type', selectBlood: 'Select blood type',
    vitalsIntro: 'Record and review blood pressure, weight, heart rate, temperature, and blood type.' });
  Object.assign(TRANSLATIONS.vitals.ar, { vitalBlood: 'فصيلة الدم', recordBlood: 'تسجيل فصيلة الدم', fieldBlood: 'فصيلة الدم', selectBlood: 'اختر فصيلة الدم',
    vitalsIntro: 'سجّل وراجع ضغط الدم والوزن ومعدل ضربات القلب ودرجة الحرارة وفصيلة الدم.' });
  const VITAL_TYPES = {
    blood: {
      label: 'vitalBlood', record: 'recordBlood',
      fields: [{ name: 'blood', label: 'fieldBlood', options: ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] }]
    },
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
    blood: '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z"/>',
    bp: '<path d="M4 16a8 8 0 1 1 16 0"/><path d="m12 16 4-5"/>',
    weight: '<path d="M6 8h12l2 12H4L6 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/>',
    hr: '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
    temp: '<path d="M14 14.8V5a2 2 0 1 0-4 0v9.8a4 4 0 1 0 4 0Z"/>'
  };

  function createVitalsModule({ root, role, getLang, getUserName, getPatients, canRecord = true }) {
    const state = { patient: null, mode: 'view', draft: {}, error: '', notice: '', pendingFocus: '' };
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

    const entriesFor = key => store.vitalsFor(key);
    function describe(type, values) {
      if (type === 'blood') return { number: values.blood, unit: '' };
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
        if (field.options) { values[field.name] = raw; continue; }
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
    async function saveReading(type) {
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
      if (!await store.send('record_vital', { ...result.values, type, patient_id: patient.dbId })) return;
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
        const input = el(field.options ? 'select' : 'input');
        input.name = field.name;
        if (field.options) {
          input.append(new Option(vt('selectBlood'), ''), ...field.options.map(value => new Option(value, value)));
        } else {
          input.type = 'number';
          input.inputMode = field.step === 1 ? 'numeric' : 'decimal';
          input.min = String(field.min);
          input.max = String(field.max);
          input.step = String(field.step);
        }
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
        } else if (type === 'blood' && state.patient.bloodType) {
          card.append(valueNode(type, { blood: state.patient.bloodType }, 'vitals-card-value'));
        } else {
          card.classList.add('is-empty');
          card.append(el('span', 'vitals-card-value is-empty', vt('notRecorded')));
        }
        cards.append(card);
      });
      return cards;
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
      header.append(heading, live);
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

    return {
      render,
      refresh: render,
      t: vt
    };
  }

  function nurseVitalsPatients() {
    return store.state.patients.map(p => ({ key: p.code, id: p.code, name: p.name, dbId: p.patient_id, bloodType: p.blood_type }));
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
  requests = store.state.requests;
  analyticsView = window.SANAD_ANALYTICS.mount(document.querySelector('[data-analytics-root]'), {
    role: 'nurse',
    language: lang,
    context: {
      assignedDoctors,
      appointments: store.list(),
      requests,
      stats: store.state.stats
    }
  });
  updateStaticLanguage();
  selectedDate.addEventListener('change', renderSchedule);
  scheduleView.addEventListener('change', renderSchedule);
  doctorFilter.addEventListener('change', renderSchedule);
  store.subscribe(() => {
    requests = store.state.requests;
    renderSchedule();
    renderRequests();
    updateAnalytics();
    vitalsModule.refresh();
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
    const appointment = store.list()
      .find(item => item.id === row.dataset.appointmentId);
    if (!appointment) return;
    if (button.dataset.action === 'delete') {
      store.send('delete_appointment', { id: appointment.id });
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
      patient: String(values.get('patient')).trim(),
      doctor,
      date,
      time: String(values.get('time')),
      status: 'scheduled'
    }).then(saved => {
      if (!saved) return;
      scheduleForm.reset();
      scheduleForm.elements.date.value = todayValue;
      scheduleForm.elements.doctor.value = '';
    });
  });
  function handleDecisions(container, action, items, render) {
    container.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const request = items().find(item => item.id === button.closest('tr').dataset.requestId);
    if (!request) return;
    if (button.dataset.action === 'approve' || button.dataset.action === 'reject') {
      store.send(action, { id: request.id, decision: button.dataset.action });
      return;
    }
    if (button.dataset.action === 'cancel-reschedule') {
      render();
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
      store.send(action, { id: request.id, decision: 'reschedule', date: dateInput.value, time: timeInput.value });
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
  }
  handleDecisions(requestRows, 'decide_request', () => requests, renderRequests);
  handleDecisions(serviceRequestRows, 'decide_service', () => store.state.serviceRequests, renderRequests);
  // Do not redraw while a row is being edited.
  setInterval(() => {
    if (!document.hidden && !document.querySelector('.nurse-table-scroll :is(input, select)')) store.refresh();
  }, 30000);

  const requestedSection = location.hash.slice(1);
  if (panels.some(panel => panel.dataset.panel === requestedSection)) updateActiveNav(requestedSection);
})();
