(async () => {
  const query = new URLSearchParams(location.search);
  const language = document.documentElement.lang;
  const theme = localStorage.getItem('sanad_theme') || 'light';
  const allowedAdminRoles = ['hospital_admin', 'patient_access_manager', 'hr_manager'];
  const serverAdminRoles = ['hospital_admin', 'patient_access_manager', 'hr_manager']; // roles backed by a PHP API
  const storedAdminRole = localStorage.getItem('admin_role');
  const requestedAdminRole = sessionStorage.getItem('userRole') === 'admin'
    ? storedAdminRole || query.get('adminRole') || 'hospital_admin'
    : query.get('adminRole') || storedAdminRole || 'hospital_admin';
  let adminRole = allowedAdminRoles.includes(requestedAdminRole) ? requestedAdminRole : 'hospital_admin';
  let apiInit = null;
  if (serverAdminRoles.includes(adminRole)) {
    try {
      apiInit = await window.SANAD_ADMIN_BRIDGE.init();
      adminRole = apiInit.profile.admin_role;
      window.__SANAD_SESSION__ = {
        name: apiInit.profile.full_name,
        role: 'admin',
        adminRole,
      };
    } catch (error) {
      sessionStorage.removeItem('isLoggedIn');
      localStorage.removeItem('sanad_session_active');
      localStorage.removeItem('sanad_session_role');
      const message = document.createElement('p');
      message.className = 'dashboard-load-error';
      message.setAttribute('role', 'alert');
      message.textContent = error.status === 401 || error.status === 403
        ? `A valid ${adminRole === 'hr_manager' ? 'HR Manager' : adminRole === 'patient_access_manager' ? 'Patient Access Manager' : 'Hospital Admin'} session is required to open this dashboard.`
        : error.message || 'Could not load the Hospital Admin dashboard.';
      document.querySelector('.admin-main').replaceChildren(message);
      document.querySelector('.admin-sidebar').hidden = true;
      document.body.classList.add('authorized');
      return;
    }
  }
  const serverAdmin = apiInit !== null;
  localStorage.setItem('admin_role', adminRole);

  const hospitalUrl = new URL('index.html', location.href);
  hospitalUrl.search = new URLSearchParams({ lang: language, theme, adminRole }).toString();
  document.querySelectorAll('a[href="index.html"]').forEach(link => { link.href = hospitalUrl.href; });

  window.__SANAD_SESSION__ = window.__SANAD_SESSION__ || { name: 'Hospital Administrator', role: 'admin', adminRole };
  const currentUser = { name: window.__SANAD_SESSION__.name || 'Hospital Administrator', role: 'admin', adminRole };
  document.getElementById('adminGreeting').textContent = currentUser.name;

  const copy = TRANSLATIONS.admin;
  let lang = language === 'ar' ? 'ar' : 'en';
  let dark = theme === 'dark';
  const t = key => copy[lang][key] ?? copy.en[key] ?? key;
  const requestText = key => TRANSLATIONS.adminRequests[lang][key] || TRANSLATIONS.adminRequests.en[key];
  const rbacText = key => TRANSLATIONS.adminRbac[lang][key] || TRANSLATIONS.adminRbac.en[key];
  const fmtDate = date => new Date(`${date}T12:00:00`).toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-EG',{day:'numeric',month:'short'});
  const fmtFullDate = date => new Date(`${date}T12:00:00`).toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-GB',{day:'numeric',month:'short',year:'numeric'});
  document.querySelectorAll('[data-request-i18n]').forEach(element => { element.textContent = requestText(element.dataset.requestI18n); });
  document.querySelectorAll('[data-rbac-i18n]').forEach(element => { element.textContent = rbacText(element.dataset.rbacI18n); });
  function applyAdminRole(nextRole) {
    if (!allowedAdminRoles.includes(nextRole)) return;
    adminRole = nextRole;
    localStorage.setItem('admin_role', adminRole);
    if (window.__SANAD_SESSION__) window.__SANAD_SESSION__.adminRole = adminRole;
    hospitalUrl.search = new URLSearchParams({ lang, theme: dark ? 'dark' : 'light', adminRole }).toString();
    document.querySelectorAll('a[href*="index.html"]').forEach(link => { link.href = hospitalUrl.href; });
    document.querySelectorAll('[data-rbac]').forEach(element => {
      element.hidden = !element.dataset.rbac.split(/\s+/).includes(adminRole);
    });
    const roleTitleKey = adminRole === 'patient_access_manager' ? 'rolePatientAccessManager' : adminRole === 'hr_manager' ? 'roleHrManager' : 'roleHospitalAdmin';
    document.getElementById('adminRoleTitle').textContent = rbacText(roleTitleKey);
    if (analyticsView) analyticsView.update({ role: adminRole });
    const routeParams = new URLSearchParams(location.search);
    routeParams.set('adminRole', adminRole);
    routeParams.set('lang', lang);
    routeParams.set('theme', dark ? 'dark' : 'light');
    history.replaceState({ section: 'statistical-analysis' }, '', `${location.pathname}?${routeParams}#statistical-analysis`);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  let analyticsView;
  let overviewData = serverAdmin ? apiInit.overview : null;
  const formatMoney = value => `${Number(value || 0).toLocaleString('en-US')} EGP`;
  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  const id = () => `sanad-${Date.now()}-${Math.random().toString(36).slice(2,8)}`;
  const read = (key, seed) => {
    if (serverAdmin) return seed;
    const currentState = window.__SANAD_ADMIN_STATE__ || {};
    return Object.prototype.hasOwnProperty.call(currentState, key) ? currentState[key] : seed;
  };
  const write = (key, value) => {
    if (serverAdmin) return;
    window.__SANAD_ADMIN_STATE__ = { ...(window.__SANAD_ADMIN_STATE__ || {}), [key]: value };
  };
  const storage = {
    staff: 'sanad_admin_staff', departments: 'sanad_departments', doctors: 'sanad_admin_doctors', resources: 'sanad_admin_resources', inventory: 'sanad_admin_inventory', alerts: 'sanad_admin_alerts'
  };
  const tableRecords = (selector, convert) => [...document.querySelectorAll(selector)].map(row => convert(row.dataset));
  const seed = {
    staff:tableRecords('#staffRows tr[data-id]', row => ({id:row.id,name:row.name,position:row.position,clinic:row.clinic,shift:row.shift,active:row.active === 'true'})),
    departments:tableRecords('#departmentRows tr[data-id]', row => ({id:row.id,name:row.name,arName:row.arName,lead:row.lead,clinic:row.clinic,status:row.status})),
    doctors:tableRecords('#doctorRows tr[data-id]', row => ({id:row.id,name:row.name,arName:row.arName,departmentId:row.departmentId,departmentName:row.departmentName,specialty:row.specialty,title:row.title,clinic:row.clinic,fee:Number(row.fee),active:row.active === 'true'})),
    resources:tableRecords('#resourceRows tr[data-id]', row => ({id:row.id,name:row.name,arName:row.arName,category:row.category,price:Number(row.price),duration:row.duration,clinic:row.clinic,preparation:row.preparation})),
    inventory:tableRecords('#inventoryRows tr[data-id]', row => ({id:row.id,name:row.name,category:row.category,quantity:Number(row.quantity),threshold:Number(row.threshold)})),
    alerts:[]
  };
  if (serverAdmin) {
    seed.staff = apiInit.staff ?? [];
    seed.departments = apiInit.departments ?? [];
    seed.doctors = apiInit.doctors ?? [];
    seed.resources = apiInit.resources ?? [];
    seed.inventory = apiInit.inventory ?? [];
  }
  const stateSeed = Object.fromEntries(Object.entries(storage).map(([key, name]) => [name, seed[key]]));
  if (!serverAdmin && !window.__SANAD_ADMIN_STATE__) {
    window.__SANAD_ADMIN_STATE__ = { ...stateSeed, [storage.departments]: seed.departments };
  }
  
  
  
  function renderNurseDirectory() {
    const nurses = serverAdmin ? records.nurses : records.staff.filter(member => /nurse/i.test(member.position));
    bodyRows('#nurseRows', nurses, member => dataRow(member, [
      tableCell(member.name, 'cell-title'), tableCell(member.position), tableCell(member.clinic),
      tableCell(t(member.shift.toLowerCase())), status(member.active),
      ...(['hr_manager', 'hospital_admin'].includes(adminRole)
        ? [actions('nurse', member, adminRole === 'hr_manager')]
        : [])
    ]));
  }
  const records = Object.fromEntries(Object.entries(storage).map(([key, name]) => [key, read(name, seed[key])]));
  records.nurses = serverAdmin ? apiInit.nurses ?? [] : [];
  let doctorsMigrated = false;
  records.doctors.forEach(doctor => {
    const department = records.departments.find(item => item.id === doctor.departmentId || item.name.toLocaleLowerCase() === String(doctor.departmentName || doctor.department || doctor.specialty || '').toLocaleLowerCase());
    if (!department) return;
    if (doctor.departmentId !== department.id || doctor.departmentName !== department.name) doctorsMigrated = true;
    doctor.departmentId = department.id;
    doctor.departmentName = department.name;
  });
  if (doctorsMigrated) write(storage.doctors, records.doctors);
  const setText = (selector, value) => { const element = document.querySelector(selector); if (element) element.textContent = value; };
  const initialStaffRequests = tableRecords('#staffRequestRows tr[data-id]', row => ({
    id:row.id, name:row.name, role:row.role || 'doctor', email:row.email || '', mobile:row.mobile || '',
    specialty:row.specialty, licenseId:row.license, submitted:row.submitted, status:row.status || 'pending'
  }));
  const adminRequestMocks = serverAdmin ? [] : [
    { id:'request-patient-access-manager-demo', name:'Patient Access Manager Applicant', email:'patientaccess-applicant@sanad.com', mobile:'+201234567893', role:'patient_access_manager', specialty:'Patient Services', licenseId:'PA-EG-2026-01', submitted:'2026-10-24', status:'pending' },
    { id:'request-hr-manager-demo', name:'HR Manager Applicant', email:'hrmanager-applicant@sanad.com', mobile:'+201234567894', role:'hr_manager', specialty:'Administration', licenseId:'HR-EG-2026-01', submitted:'2026-10-24', status:'pending' }
  ];
  const staffRequests = serverAdmin
    ? apiInit.staff_requests ?? []
    : Array.isArray(window.__SANAD_STAFF_REQUESTS__)
    ? window.__SANAD_STAFF_REQUESTS__
    : [...initialStaffRequests, ...adminRequestMocks];
  if (!serverAdmin) window.__SANAD_STAFF_REQUESTS__ = staffRequests;
  if (!serverAdmin) window.__SANAD_USERS__ = Array.isArray(window.__SANAD_USERS__) ? window.__SANAD_USERS__ : [
    { id:'patient-access-manager-request', name:'Patient Access Manager Applicant', email:'patientaccess-applicant@sanad.com', mobile:'+201234567893', password:'patientaccess123', role:'admin', adminRole:'patient_access_manager', status:'pending' },
    { id:'hr-manager-request', name:'HR Manager Applicant', email:'hrmanager-applicant@sanad.com', mobile:'+201234567894', password:'hrmanager123', role:'admin', adminRole:'hr_manager', status:'pending' }
  ];
  function updateAdminAccountStatus(request, status) {
    if (!['admin', 'hospital_admin', 'patient_access_manager', 'hr_manager'].includes(request.role)) return;
    const account = window.__SANAD_USERS__.find(user =>
      String(user.email || '').toLowerCase() === String(request.email || '').toLowerCase()
    );
    if (!account) throw new Error(`Could not find the Admin account for request ${request.id}.`);
    account.status = status;
  }
  function addApprovedStaffToDirectory(request) {
    if (['admin', 'hospital_admin', 'patient_access_manager', 'hr_manager'].includes(request.role)) return;
    const staffMember = {
      id: request.id,
      name: request.name,
      position: request.role === 'doctor' ? 'Doctor' : 'Nurse',
      clinic: request.specialty,
      shift: 'Unassigned',
      active: true
    };
    if (!records.staff.some(member => member.id === staffMember.id)) records.staff.unshift(staffMember);
    write(storage.staff, records.staff);
    if (request.role === 'doctor' && !records.doctors.some(doctor => doctor.id === request.id)) {
      const department = records.departments.find(item =>
        item.name.toLocaleLowerCase() === request.specialty.toLocaleLowerCase()
      ) || records.departments[0];
      records.doctors.unshift({
        id: request.id,
        name: request.name,
        arName: '',
        departmentId: department?.id || '',
        departmentName: department?.name || request.specialty,
        specialty: request.specialty,
        title: 'Doctor',
        clinic: department?.clinic || request.specialty,
        fee: 0,
        active: true
      });
      write(storage.doctors, records.doctors);
    }
  }
  staffRequests.filter(request => request.status === 'approved').forEach(addApprovedStaffToDirectory);

  document.documentElement.classList.toggle('dark', dark);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
  document.body.classList.toggle('dark',dark);
  document.body.classList.add('authorized');
  applyAdminRole(adminRole);
  document.getElementById('languageToggle').textContent = lang === 'ar' ? 'EN' : 'العربية';
  const themeToggle = document.getElementById('themeToggle');
  const themeIcons = {
    light: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>',
    dark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.5 1.5m11.2 11.2 1.5 1.5M2 12h2m16 0h2M4.9 19.1l1.5-1.5m12.7-12.7 1.5-1.5"/></svg>'
  };
  themeToggle.innerHTML = themeIcons[dark ? 'dark' : 'light'];
  document.getElementById('todayLabel').textContent = new Date().toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-EG',{weekday:'short',year:'numeric',month:'short',day:'numeric'});
  document.querySelectorAll('[data-i18n]').forEach(element => { element.textContent = t(element.dataset.i18n); });
  document.querySelectorAll('[data-i18n-placeholder]').forEach(element => { element.placeholder = t(element.dataset.i18nPlaceholder); });
  document.getElementById('brandText').innerHTML = `${escapeHtml(t('brand'))}<small>${escapeHtml(t('brandSub'))}</small>`;
  analyticsView = window.SANAD_ANALYTICS.mount(document.querySelector('[data-analytics-root]'), {
    role: adminRole,
    language: lang,
    context: serverAdmin && adminRole === 'hr_manager' ? { hr: apiInit.analytics }
      : serverAdmin && adminRole === 'patient_access_manager' ? { patientAccess: apiInit.analytics }
      : undefined
  });
  let liveOverviewGrid = null;
  let hospitalDepartmentChart = null;
  let hospitalInventoryChart = null;
  const renderLiveOverview = () => {
    if (!serverAdmin || !liveOverviewGrid) return;
    const labels = {
      patients: ['Patients', 'المرضى'],
      doctors: ['Doctors', 'الأطباء'],
      nurses: ['Nurses', 'الممرضون'],
      departments: ['Departments', 'الأقسام'],
      resources: ['Services', 'الخدمات'],
      low_stock: ['Low-stock items', 'أصناف منخفضة المخزون'],
      pending_staff_requests: ['Pending staff requests', 'طلبات الموظفين المعلقة'],
    };
    liveOverviewGrid.replaceChildren(...Object.entries(labels).map(([key, pair], index) => {
      const card = document.createElement('article');
      card.className = 'analytics-kpi';
      const header = document.createElement('div');
      header.className = 'analytics-kpi-top';
      const label = document.createElement('span');
      label.className = 'analytics-kpi-label';
      label.textContent = pair[lang === 'ar' ? 1 : 0];
      const icon = document.createElement('span');
      icon.className = 'analytics-kpi-icon';
      icon.setAttribute('aria-hidden', 'true');
      icon.textContent = ['↗', '▤', '◉', '⌑', '✚', '!', '◷'][index];
      const value = document.createElement('strong');
      value.className = 'analytics-kpi-value';
      value.textContent = Number(overviewData?.[key] || 0).toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US');
      const footer = document.createElement('div');
      footer.className = 'analytics-kpi-footer';
      const trend = document.createElement('span');
      trend.className = 'analytics-trend';
      trend.textContent = lang === 'ar' ? 'نظرة مباشرة' : 'Live overview';
      const context = document.createElement('span');
      context.className = 'analytics-kpi-context';
      context.textContent = new Date().toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-US', { month: 'long', year: 'numeric' });
      header.append(label, icon);
      footer.append(trend, context);
      card.append(header, value, footer);
      return card;
    }));
  };
  if (serverAdmin) {
    if (adminRole === 'hospital_admin') document.querySelector('[data-analytics-root]').hidden = true;
    liveOverviewGrid = document.getElementById('hospitalOverviewMetrics');
    liveOverviewGrid.hidden = false;
    renderLiveOverview();
  }
  const chartPalette = ['#20b298', '#e4b14a', '#e77d6c', '#587e75', '#74cbb8'];
  function chartTextColor() {
    return getComputedStyle(document.getElementById('overview')).getPropertyValue('--color-text-muted').trim() || '#526b63';
  }
  function chartSurfaceColor() {
    return getComputedStyle(document.getElementById('overview')).getPropertyValue('--color-surface').trim() || '#ffffff';
  }
  function departmentChartData() {
    const departments = new Map();
    const addDepartment = (id, name, arName, clinic) => {
      const key = String(id || name || clinic || '');
      if (!key) return;
      if (!departments.has(key)) {
        departments.set(key, {
          name: lang === 'ar' && arName ? arName : name || clinic || (lang === 'ar' ? 'غير محدد' : 'Unassigned'),
          aliases: [name, clinic].filter(Boolean).map(value => String(value).toLocaleLowerCase()),
          doctors: 0,
          staff: 0
        });
      }
      return departments.get(key);
    };
    records.departments.forEach(department => {
      addDepartment(department.id, department.name, department.arName, department.clinic);
    });
    records.doctors.filter(doctor => doctor.active).forEach(doctor => {
      const department = addDepartment(doctor.departmentId, doctor.departmentName, '', doctor.clinic);
      if (department) department.doctors += 1;
    });
    [...records.nurses, ...records.staff].filter(member => member.active).forEach(member => {
      const clinic = String(member.clinic || '').toLocaleLowerCase();
      const department = [...departments.values()].find(item =>
        item.aliases.some(alias => alias.toLocaleLowerCase() === clinic)
      ) || addDepartment('', '', '', member.clinic);
      if (department) department.staff += 1;
    });
    return [...departments.values()].filter(item => item.doctors > 0 || item.staff > 0);
  }
  function renderHospitalOverviewCharts() {
    if (!serverAdmin || adminRole !== 'hospital_admin') return;
    const departmentCanvas = document.getElementById('hospitalDepartmentChart');
    const departmentEmpty = document.getElementById('hospitalDepartmentChartEmpty');
    const departmentData = departmentChartData();
    const departmentTitle = document.getElementById('hospitalDepartmentChartTitle');
    const departmentCaption = document.getElementById('hospitalDepartmentChartCaption');
    departmentTitle.textContent = t('departmentChartTitle');
    departmentCaption.textContent = t('departmentChartCaption');
    if (hospitalDepartmentChart) {
      hospitalDepartmentChart.destroy();
      hospitalDepartmentChart = null;
    }
    departmentCanvas.hidden = departmentData.length === 0 || typeof Chart !== 'function';
    departmentEmpty.hidden = departmentData.length > 0 && typeof Chart === 'function';
    departmentEmpty.textContent = t('departmentChartEmpty');
    if (departmentData.length && typeof Chart === 'function') {
      const context = departmentCanvas.getContext('2d');
      const gradient = context.createLinearGradient(0, 0, 0, 220);
      gradient.addColorStop(0, '#20b298');
      gradient.addColorStop(1, '#0d5448');
      hospitalDepartmentChart = new Chart(context, {
        type: 'bar',
        data: {
          labels: departmentData.map(item => item.name),
          datasets: [
            {
              label: t('chartDoctors'),
              data: departmentData.map(item => item.doctors),
              backgroundColor: gradient,
              borderRadius: 6,
              maxBarThickness: 34
            },
            {
              label: t('chartStaff'),
              data: departmentData.map(item => item.staff),
              backgroundColor: '#74cbb8',
              borderRadius: 6,
              maxBarThickness: 34
            }
          ]
        },
        options: {
          maintainAspectRatio: false,
          plugins: {
            legend: {
              display: true,
              labels: { color: chartTextColor(), boxWidth: 10, boxHeight: 10, font: { size: 9 } }
            },
            tooltip: {
              callbacks: {
                label: item => `${item.dataset.label}: ${item.raw.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US')}`
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: chartTextColor(), font: { size: 9 } } },
            y: { beginAtZero: true, grid: { color: 'rgba(125,145,138,.12)' }, ticks: { color: chartTextColor(), font: { size: 9 }, precision: 0 } }
          }
        }
      });
    }

    const inventoryCanvas = document.getElementById('hospitalInventoryChart');
    const inventoryEmpty = document.getElementById('hospitalInventoryChartEmpty');
    const inventoryLegend = document.getElementById('hospitalInventoryChartLegend');
    const inventoryTitle = document.getElementById('hospitalInventoryChartTitle');
    const inventoryCaption = document.getElementById('hospitalInventoryChartCaption');
    const centerLabel = document.getElementById('hospitalInventoryChartCenterLabel');
    const centerValue = document.getElementById('hospitalInventoryChartCenterValue');
    const pendingRequests = staffRequests.filter(request => request.status === 'pending').length;
    const inventorySegments = [
      {
        label: t('stocked'),
        value: records.inventory.filter(item => Number(item.quantity) > Number(item.threshold)).length
      },
      {
        label: t('lowStock'),
        value: records.inventory.filter(item => Number(item.quantity) > 0 && Number(item.quantity) <= Number(item.threshold)).length
      },
      {
        label: t('outOfStock'),
        value: records.inventory.filter(item => Number(item.quantity) <= 0).length
      }
    ];
    const inventoryTotal = inventorySegments.reduce((sum, item) => sum + item.value, 0);
    inventoryTitle.textContent = t('inventoryChartTitle');
    inventoryCaption.textContent = t('inventoryChartCaption').replace('0', pendingRequests.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US'));
    centerLabel.textContent = t('total');
    centerValue.textContent = inventoryTotal.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US');
    if (hospitalInventoryChart) {
      hospitalInventoryChart.destroy();
      hospitalInventoryChart = null;
    }
    inventoryCanvas.hidden = inventoryTotal === 0 || typeof Chart !== 'function';
    centerLabel.parentElement.hidden = inventoryCanvas.hidden;
    inventoryLegend.hidden = inventoryTotal === 0;
    inventoryEmpty.hidden = inventoryTotal > 0 && typeof Chart === 'function';
    inventoryEmpty.textContent = t('inventoryChartEmpty');
    inventoryLegend.replaceChildren();
    inventorySegments.forEach((segment, index) => {
      const card = document.createElement('div');
      card.className = 'analytics-legend-card';
      const swatch = document.createElement('span');
      swatch.className = 'analytics-legend-swatch';
      swatch.style.background = chartPalette[index];
      const copy = document.createElement('span');
      copy.className = 'analytics-legend-copy';
      const label = document.createElement('span');
      label.textContent = segment.label;
      const value = document.createElement('strong');
      value.textContent = segment.value.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US');
      copy.append(label, value);
      card.append(swatch, copy);
      inventoryLegend.appendChild(card);
    });
    if (inventoryTotal && typeof Chart === 'function') {
      const context = inventoryCanvas.getContext('2d');
      hospitalInventoryChart = new Chart(context, {
        type: 'doughnut',
        data: {
          labels: inventorySegments.map(item => item.label),
          datasets: [{
            data: inventorySegments.map(item => item.value),
            backgroundColor: chartPalette.slice(0, inventorySegments.length),
            borderColor: chartSurfaceColor(),
            borderWidth: 3,
            hoverOffset: 4
          }]
        },
        options: {
          maintainAspectRatio: false,
          cutout: '72%',
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: item => `${item.label}: ${item.raw.toLocaleString(lang === 'ar' ? 'ar-EG' : 'en-US')} · ${inventoryTotal ? (item.raw / inventoryTotal * 100).toFixed(1) : '0.0'}%`
              }
            }
          }
        }
      });
    }
  }
  window.addEventListener('sanadlanguagechange', event => {
    lang = event.detail.language;
    analyticsView.update({ language: lang });
    renderLiveOverview();
    renderHospitalOverviewCharts();
    document.getElementById('adminRoleTitle').textContent = rbacText(adminRole === 'patient_access_manager' ? 'rolePatientAccessManager' : adminRole === 'hr_manager' ? 'roleHrManager' : 'roleHospitalAdmin');
  });
  themeToggle.addEventListener('click',() => { dark = !dark; window.__SANAD_PREFS__ = { ...(window.__SANAD_PREFS__ || {}), theme: dark ? 'dark' : 'light' }; localStorage.setItem('sanad_theme', dark ? 'dark' : 'light'); document.documentElement.classList.toggle('dark', dark); document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light'); document.body.classList.toggle('dark',dark); themeToggle.innerHTML = themeIcons[dark ? 'dark' : 'light']; analyticsView.update({ theme: dark ? 'dark' : 'light' }); renderHospitalOverviewCharts(); });
  document.getElementById('logoutButton').addEventListener('click', async () => {
    if (serverAdmin) {
      try {
        await window.SANAD_ADMIN_BRIDGE.logout();
      } catch (error) {
        notify(error.message || 'Could not log out. Please try again.');
        return;
      }
    }
    window.__SANAD_SESSION__ = null;
    sessionStorage.removeItem('isLoggedIn');
    sessionStorage.removeItem('userRole');
    localStorage.removeItem('admin_role');
    localStorage.removeItem('sanad_session_active');
    localStorage.removeItem('sanad_session_role');
    localStorage.removeItem('sanad_session_name');
    location.href = `index.html?lang=${lang}&theme=${dark ? 'dark' : 'light'}`;
  });

  function status(value) {
    const text = value === 'archived' ? t('archived') : value === false ? t('inactive') : t('active');
    const cls = value === 'archived' ? 'archived' : value === false ? 'inactive' : '';
    const pill = document.createElement('span');
    pill.className = `status-pill ${cls}`;
    pill.textContent = text;
    return pill;
  }
  function actions(type,record, includeEdit = true) {
    const container = document.createElement('div');
    container.className = 'row-actions';
    const addAction = (action, label, className = 'row-action') => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = className;
      button.dataset.action = action;
      button.dataset.type = type;
      button.dataset.id = record.id;
      button.textContent = label;
      container.appendChild(button);
    };
    if (includeEdit) addAction('edit', t('edit'));
    if (type === 'department') addAction('archive', record.status === 'archived' ? t('restore') : t('archive'));
    addAction('delete', t('delete'), 'row-action danger');
    return container;
  }
  const tableCell = (value, className = '') => {
    const cell = document.createElement('td');
    cell.textContent = value;
    if (className) cell.className = className;
    return cell;
  };
  const patientTableSorts = new Map();
  const isSortPlaceholder = value => {
    const normalized = String(value ?? '').trim().toLocaleLowerCase();
    return !normalized || ['—', '-', 'n/a', 'not recorded'].includes(normalized);
  };
  const sortValue = (value, type) => {
    if (isSortPlaceholder(value)) return null;
    if (type === 'number') {
      const number = Number(value);
      return Number.isFinite(number) ? number : null;
    }
    if (type === 'date') {
      const timestamp = Date.parse(String(value));
      return Number.isFinite(timestamp) ? timestamp : null;
    }
    if (type === 'time') {
      const match = String(value).trim().match(/^(\d{1,2}):(\d{2})(?:\s*(AM|PM))?$/i);
      if (!match) return null;
      let hour = Number(match[1]);
      const minute = Number(match[2]);
      if (match[3]) {
        if (hour === 12) hour = 0;
        if (match[3].toUpperCase() === 'PM') hour += 12;
      }
      return hour * 60 + minute;
    }
    return String(value).trim();
  };
  function setupSortableTable(tableId, renderRows) {
    const table = document.getElementById(tableId);
    const state = { key: null, direction: 'ascending', types: new Map() };
    patientTableSorts.set(tableId, state);
    table.querySelectorAll('th[data-sort-key]').forEach(header => {
      const key = header.dataset.sortKey;
      const type = header.dataset.sortType || 'text';
      const label = header.textContent.trim();
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'sortable-column';
      button.textContent = label;
      button.setAttribute('aria-label', `${label}: sort ascending`);
      header.setAttribute('aria-sort', 'none');
      header.replaceChildren(button);
      button.addEventListener('click', () => {
        const direction = state.key === key && state.direction === 'ascending' ? 'descending' : 'ascending';
        state.key = key;
        state.direction = direction;
        table.querySelectorAll('th[data-sort-key]').forEach(current => {
          const active = current.dataset.sortKey === key;
          current.setAttribute('aria-sort', active ? direction : 'none');
          const currentButton = current.querySelector('.sortable-column');
          const currentLabel = current.textContent.trim();
          currentButton.setAttribute('aria-label', active
            ? `${currentLabel}: sort ${direction === 'ascending' ? 'descending' : 'ascending'}`
            : `${currentLabel}: sort ascending`);
        });
        renderRows();
      });
      state.types.set(key, type);
    });
  }
  function sortedPatientRows(tableId, rows) {
    const state = patientTableSorts.get(tableId);
    if (!state?.key) return rows;
    const type = state.types.get(state.key) || 'text';
    const direction = state.direction === 'ascending' ? 1 : -1;
    return [...rows].sort((left, right) => {
      const leftValue = sortValue(left[state.key], type);
      const rightValue = sortValue(right[state.key], type);
      if (leftValue === null && rightValue === null) return 0;
      if (leftValue === null) return 1;
      if (rightValue === null) return -1;
      if (typeof leftValue === 'string' && typeof rightValue === 'string') {
        return leftValue.localeCompare(rightValue, lang === 'ar' ? 'ar-EG' : 'en-US', {
          numeric: true,
          sensitivity: 'base'
        }) * direction;
      }
      return (leftValue - rightValue) * direction;
    });
  }
  const dataRow = (item, values) => {
    const row = document.createElement('tr');
    Object.entries(item).forEach(([key, value]) => {
      if (value !== undefined && value !== null && typeof value !== 'object') row.dataset[key] = String(value);
    });
    values.forEach(value => {
      if (value instanceof HTMLTableCellElement) {
        row.appendChild(value);
        return;
      }
      const cell = document.createElement('td');
      cell.appendChild(value);
      row.appendChild(cell);
    });
    return row;
  };
  const bodyRows = (selector,items,renderRow) => {
    const body = document.querySelector(selector);
    body.replaceChildren();
    if (items.length) {
      items.forEach(item => body.appendChild(renderRow(item)));
      return;
    }
    const row = document.createElement('tr');
    const cell = tableCell(t('noRecords'), 'empty-state');
    cell.colSpan = 8;
    row.appendChild(cell);
    body.appendChild(row);
  };
  function renderStaffManagement() {
    bodyRows('#staffRows',records.staff,item => dataRow(item, [
      tableCell(item.name, 'cell-title'), tableCell(item.position), tableCell(item.clinic),
      tableCell(t(item.shift.toLowerCase())), status(item.active), actions('staff',item)
    ]));
  }
  function renderDepartmentManager() {
    bodyRows('#departmentRows',records.departments,item => dataRow(item, [
      tableCell(item.name, 'cell-title'), tableCell(item.lead || '—'), tableCell(item.clinic || '—'),
      tableCell(String(records.doctors.filter(doctor => doctor.departmentId === item.id).length), 'department-count'),
      status(item.status), actions('department',item)
    ]));
  }
  const departmentForDoctor = doctor => records.departments.find(item => item.id === doctor.departmentId) || records.departments.find(item => item.name === doctor.departmentName) || null;
  function renderNurseDepartmentOptions(selectedId = document.getElementById('nurseDepartment').value) {
    const select = document.getElementById('nurseDepartment');
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = t('chooseDepartment');
    const options = records.departments.filter(item => item.status !== 'archived').map(item => {
      const option = document.createElement('option');
      option.value = String(item.id);
      option.textContent = lang === 'ar' && item.arName ? item.arName : item.name;
      return option;
    });
    select.replaceChildren(placeholder, ...options);
    select.value = String(selectedId ?? '');
  }
  function renderDoctorDepartmentOptions(selectedId = document.getElementById('doctorDepartment').value) {
    const select = document.getElementById('doctorDepartment');
    const departments = records.departments.filter(item => item.status !== 'archived' || String(item.id) === String(selectedId));
    const options = [document.createElement('option')];
    options[0].value = '';
    options[0].textContent = t('chooseDepartment');
    departments.forEach(item => {
      const option = document.createElement('option');
      option.value = String(item.id);
      option.dir = 'auto';
      option.textContent = lang === 'ar' && item.arName ? item.arName : item.name;
      options.push(option);
    });
    select.replaceChildren(...options);
    if (departments.some(item => String(item.id) === String(selectedId))) select.value = selectedId;
  }
  function renderDoctors() {
    bodyRows('#doctorRows',records.doctors,item => dataRow(item, [
      tableCell(item.name, 'cell-title'), tableCell(departmentForDoctor(item)?.name || item.departmentName || '—'),
      tableCell(item.specialty), tableCell(item.clinic), tableCell(formatMoney(item.fee)),
      status(item.active), actions('doctor',item)
    ]));
  }
  function renderResources() {
    bodyRows('#resourceRows',records.resources,item => dataRow(item, [
      tableCell(item.name, 'cell-title'), tableCell(t(item.category)), tableCell(formatMoney(item.price)),
      tableCell(item.duration), actions('resource',item)
    ]));
  }
  function renderStaffRequests() {
    const body = document.getElementById('staffRequestRows');
    body.replaceChildren();
    staffRequests.forEach(request => {
      const row = document.createElement('tr');
      row.dataset.id = request.id;
      row.append(
        tableCell(request.name, 'cell-title'),
        tableCell(requestText(request.role)),
        tableCell(request.specialty),
        tableCell(request.licenseId),
        tableCell(new Date(`${request.submitted}T12:00:00`).toLocaleDateString(lang === 'ar' ? 'ar-EG' : 'en-GB', {day:'numeric',month:'short',year:'numeric'}))
      );
      const actionCell = document.createElement('td');
      if (request.status === 'pending') {
        const actions = document.createElement('div');
        actions.className = 'row-actions';
        [['approve', requestText('approve'), 'row-action'], ['reject', requestText('reject'), 'row-action danger']].forEach(([action, label, className]) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = className;
          button.dataset.staffRequestAction = action;
          button.dataset.id = request.id;
          button.textContent = label;
          actions.appendChild(button);
        });
        actionCell.appendChild(actions);
      } else {
        const badge = document.createElement('span');
        badge.className = `status-pill ${request.status}`;
        badge.textContent = requestText(request.status);
        actionCell.appendChild(badge);
      }
      row.appendChild(actionCell);
      body.appendChild(row);
    });
  }
  function renderInventory() {
    const low = records.inventory.filter(item => Number(item.quantity) <= Number(item.threshold));
    bodyRows('#inventoryRows',records.inventory,item => {
      const isLow = Number(item.quantity) <= Number(item.threshold);
      const stockStatus = document.createElement('span');
      stockStatus.className = `status-pill ${isLow ? 'low' : ''}`;
      stockStatus.textContent = isLow ? t('lowStock') : t('stocked');
      const actionCell = document.createElement('div');
      actionCell.className = 'row-actions';
      const itemActions = actions('inventory',item);
      while (itemActions.firstChild) actionCell.appendChild(itemActions.firstChild);
      const decrease = document.createElement('button');
      decrease.type = 'button';
      decrease.className = 'row-action';
      decrease.dataset.action = 'decrease';
      decrease.dataset.type = 'inventory';
      decrease.dataset.id = item.id;
      decrease.textContent = '−1';
      actionCell.appendChild(decrease);
      return dataRow(item, [
        tableCell(item.name, 'cell-title'),
        tableCell(t(item.category === 'Surgical supply' ? 'surgicalSupply' : item.category === 'Medication' ? 'medication' : item.category === 'PPE' ? 'ppe' : 'laboratory')),
        tableCell(Number(item.quantity).toLocaleString('en-US')), tableCell(Number(item.threshold).toLocaleString('en-US')),
        stockStatus, actionCell
      ]);
    });
    const pill = document.getElementById('inventoryAlertPill');
    pill.textContent = t('alertCount')(low.length);
    pill.classList.toggle('has-alerts',low.length > 0);
    const banner = document.getElementById('inventoryAlertBanner');
    banner.hidden = low.length === 0;
    banner.textContent = low.length
      ? `${t('alertCount')(low.length)}: ${low.map(item => `${item.name} (${item.quantity})`).join(', ')}`
      : '';
    const alerts = document.getElementById('alertsList');
    alerts.replaceChildren(...(low.length ? low.map(item => {
      const entry = document.createElement('article');
      entry.className = 'alert-entry';
      const name = document.createElement('strong');
      name.textContent = item.name;
      const detail = document.createElement('span');
      detail.textContent = t('alertLow')(item.name, item.quantity);
      entry.append(name, detail);
      return entry;
    }) : [Object.assign(document.createElement('div'), {
      className: 'empty-state',
      textContent: t('noAlerts'),
    })]));
  }
  function renderPatientAccessData() {
    document.getElementById('patientRecordCount').textContent = String(PATIENT_MEDICAL_RECORDS.length);
    bodyRows('#patientRecordsRows', sortedPatientRows('patientRecordsTable', PATIENT_MEDICAL_RECORDS), patient => dataRow(patient, [
      tableCell(patient.name, 'cell-title'), tableCell(String(patient.age ?? '—')), tableCell(patient.bloodType || 'Not recorded'),
      tableCell(patient.allergies || 'Not recorded'), tableCell(patient.conditions || 'Not recorded'), tableCell(patient.medications || 'Not recorded'), tableCell(patient.lastVisit ? fmtDate(patient.lastVisit) : '—'),
      tableCell(patient.phone || '—'), tableCell(patient.birthDate ? fmtFullDate(patient.birthDate) : '—')
    ]));
    bodyRows('#patientVisitsRows', sortedPatientRows('patientVisitsTable', PATIENT_UPCOMING_VISITS), visit => dataRow(visit, [
      tableCell(visit.patient, 'cell-title'), tableCell(fmtFullDate(visit.date)), tableCell(visit.time),
      tableCell(visit.doctor), tableCell(visit.reason)
    ]));
    bodyRows('#assignedDoctorsRows', sortedPatientRows('assignedDoctorsTable', PATIENT_ASSIGNED_DOCTORS), doctor => dataRow(doctor, [
      tableCell(doctor.doctor, 'cell-title'), tableCell(doctor.specialty), tableCell(String(doctor.patientCount)),
      tableCell(doctor.nextVisit ? fmtFullDate(doctor.nextVisit) : '—')
    ]));
    bodyRows('#admissionLogsRows', sortedPatientRows('admissionLogsTable', PATIENT_ADMISSION_LOGS), admission => dataRow(admission, [
      tableCell(admission.patient, 'cell-title'), tableCell(fmtDate(admission.admitted)),
      tableCell(admission.discharged ? fmtDate(admission.discharged) : '—'), tableCell(admission.department), tableCell(admission.outcome)
    ]));
  }
  setupSortableTable('patientRecordsTable', renderPatientAccessData);
  setupSortableTable('patientVisitsTable', renderPatientAccessData);
  setupSortableTable('assignedDoctorsTable', renderPatientAccessData);
  setupSortableTable('admissionLogsTable', renderPatientAccessData);
  function renderAll() { renderStaffManagement(); renderDepartmentManager(); renderDoctorDepartmentOptions(); renderNurseDepartmentOptions(); renderDoctors(); renderNurseDirectory(); renderResources(); renderStaffRequests(); renderInventory(); renderPatientAccessData(); renderHospitalOverviewCharts(); }

  const forms = {
    staff:{form:'staffForm',key:'staff',fields:['name','position','clinic','shift','active']},
    department:{form:'departmentForm',key:'departments',fields:['name','arName','lead','clinic','status']},
    doctor:{form:'doctorForm',key:'doctors',fields:['name','arName','departmentId','specialty','title','clinic','fee','active']},
    nurse:{form:'nurseForm',key:'nurses',fields:['name','position','departmentId','shift','active']},
    resource:{form:'resourceForm',key:'resources',fields:['name','arName','category','price','duration','clinic','preparation']},
    inventory:{form:'inventoryForm',key:'inventory',fields:['name','category','quantity','threshold']}
  };
  function resetForm(type) {
    const spec = forms[type]; if (!spec) return;
    const form = document.getElementById(spec.form); form.reset(); form.elements.id.value = '';
    if (form.elements.active) form.elements.active.checked = true;
    const button = form.querySelector('[type=submit]'); button.textContent = t(({staff:'saveStaff',department:'saveDepartment',doctor:'saveDoctor',nurse:'saveNurse',resource:'saveResource',inventory:'saveInventory'})[type]);
  }
  function fillForm(type,item) {
    const form = document.getElementById(forms[type].form);
    if (type === 'doctor') renderDoctorDepartmentOptions(item.departmentId || departmentForDoctor(item)?.id || '');
    if (type === 'nurse') renderNurseDepartmentOptions(item.departmentId);
    form.elements.id.value = item.id;
    forms[type].fields.forEach(field => { if (form.elements[field]?.type === 'checkbox') form.elements[field].checked = Boolean(item[field]); else if (form.elements[field]) form.elements[field].value = item[field] ?? ''; });
    form.querySelector('[type=submit]').textContent = t('edit');
    form.scrollIntoView({behavior:'smooth',block:'center'});
  }
  function notify(message) {
    const toast = document.getElementById('adminToast'); toast.textContent = message; toast.classList.add('show');
    clearTimeout(notify.timer); notify.timer = setTimeout(() => toast.classList.remove('show'),2600);
  }
  function showConfirmModal({ title, message, confirmLabel, cancelLabel, onConfirm }) {
    const dialog = document.getElementById('confirmDeleteDialog');
    const form = document.getElementById('confirmDeleteForm');
    const titleElement = document.getElementById('confirmDeleteTitle');
    const messageElement = document.getElementById('confirmDeleteMessage');
    const cancelButton = document.getElementById('cancelDeleteButton');
    const confirmButton = document.getElementById('confirmDeleteButton');
    titleElement.textContent = title;
    messageElement.textContent = message;
    cancelButton.textContent = cancelLabel;
    confirmButton.textContent = confirmLabel;

    return new Promise(resolve => {
      let busy = false;
      let settled = false;
      const setBusy = value => {
        busy = value;
        confirmButton.disabled = value;
        cancelButton.disabled = value;
        dialog.setAttribute('aria-busy', String(value));
      };
      const cleanup = () => {
        form.removeEventListener('submit', handleSubmit);
        cancelButton.removeEventListener('click', handleCancel);
        dialog.removeEventListener('cancel', handleCancel);
        dialog.removeEventListener('click', handleBackdrop);
      };
      const finish = confirmed => {
        if (settled) return;
        settled = true;
        cleanup();
        dialog.close();
        resolve(confirmed);
      };
      function handleCancel(event) {
        event.preventDefault();
        if (!busy) finish(false);
      }
      function handleBackdrop(event) {
        if (event.target === dialog && !busy) finish(false);
      }
      async function handleSubmit(event) {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        try {
          await onConfirm();
          finish(true);
        } catch (error) {
          setBusy(false);
          notify(error.message || 'Could not delete this record.');
        }
      }
      form.addEventListener('submit', handleSubmit);
      cancelButton.addEventListener('click', handleCancel);
      dialog.addEventListener('cancel', handleCancel);
      dialog.addEventListener('click', handleBackdrop);
      setBusy(false);
      dialog.showModal();
      cancelButton.focus();
    });
  }
  function deleteConfirmation(type, item) {
    const labels = {
      staff: lang === 'ar' ? 'موظف' : 'staff member',
      department: lang === 'ar' ? 'قسم' : 'department',
      doctor: lang === 'ar' ? 'طبيب' : 'doctor',
      nurse: lang === 'ar' ? 'ممرض' : 'nurse',
      resource: lang === 'ar' ? 'خدمة طبية' : 'medical resource',
      inventory: lang === 'ar' ? 'صنف مخزون' : 'inventory item'
    };
    const role = item.position || item.category || item.specialty || '';
    const name = item.name || item.title || '';
    return {
      title: lang === 'ar' ? `حذف ${labels[type]}؟` : `Delete ${labels[type]}?`,
      message: role ? `${name} — ${role}` : name,
      confirmLabel: t('delete'),
      cancelLabel: t('cancel')
    };
  }
  async function refreshServerData(keys) {
    const responses = await Promise.all(keys.map(key =>
      window.SANAD_ADMIN_BRIDGE.get(key === 'staffRequests' ? 'staff_requests' : key)
    ));
    keys.forEach((key, index) => {
      const property = key === 'staffRequests' ? 'staff_requests' : key;
      if (key === 'overview') {
        overviewData = responses[index][property];
        renderLiveOverview();
      } else if (key === 'analytics') {
        analyticsView.updateContext({ hr: responses[index][property] });
      } else if (key === 'staffRequests') {
        staffRequests.splice(0, staffRequests.length, ...responses[index][property]);
      } else {
        records[key] = responses[index][property];
      }
    });
  }
  async function serverMutation(action, fields, refreshKeys) {
    const result = await window.SANAD_ADMIN_BRIDGE.post({ action, ...fields });
    await refreshServerData(adminRole === 'hr_manager' ? [...refreshKeys, 'analytics'] : refreshKeys);
    renderAll();
    notify(t('saved'));
    return result;
  }
  function saveDepartments() {
    write(storage.departments, records.departments);
    window.__SANAD_ADMIN_STATE__ = { ...(window.__SANAD_ADMIN_STATE__ || {}), [storage.departments]: records.departments };
  }
  Object.entries(forms).forEach(([type,spec]) => document.getElementById(spec.form).addEventListener('submit',async event => {
    event.preventDefault(); const form = event.currentTarget; if (!form.reportValidity()) return;
    const data = new FormData(form); const oldId = String(data.get('id') || '');
    const item = Object.fromEntries(spec.fields.map(field => [field,form.elements[field].type === 'checkbox' ? form.elements[field].checked : form.elements[field].type === 'number' ? Number(data.get(field)) : String(data.get(field) ?? '').trim()]));
    item.id = oldId || id();
    if (type === 'department') {
      const normalized = item.name.trim().toLocaleLowerCase();
      if (records.departments.some(department => String(department.id) !== oldId && department.name.trim().toLocaleLowerCase() === normalized)) { notify(t('duplicateDepartment')); return; }
      if (!item.arName) item.arName = '';
    }
    if (type === 'doctor') {
      const department = records.departments.find(entry => String(entry.id) === String(item.departmentId));
      if (!department) { form.elements.departmentId.focus(); return; }
      item.departmentName = department.name;
    }
    if (type === 'inventory' && (!Number.isFinite(item.quantity) || !Number.isFinite(item.threshold) || item.quantity < 0 || item.threshold < 0)) {
      form.elements.quantity.focus();
      return;
    }
    if (serverAdmin) {
      if (type === 'doctor' && !oldId && adminRole !== 'hr_manager') {
        notify(lang === 'ar'
          ? 'يجب تسجيل الأطباء الجدد عبر طلب تسجيل الموظفين.'
          : 'New doctors must register through the staff signup flow.');
        return;
      }
      const fields = { ...item };
      if (oldId) fields.id = oldId;
      else delete fields.id;
      const action = `${oldId ? 'update' : 'create'}_${type}`;
      const refreshKeys = {
        staff: ['staff', 'overview'],
        department: ['departments', 'doctors', 'overview'],
        doctor: ['doctors', 'overview'],
        nurse: ['nurses', 'overview'],
        resource: ['resources', 'overview'],
        inventory: ['inventory', 'overview'],
      }[type];
      try {
        await serverMutation(action, fields, refreshKeys);
        resetForm(type);
      } catch (error) {
        notify(error.message || 'Could not save this change.');
      }
      return;
    }
    const index = records[spec.key].findIndex(row => row.id === oldId);
    if (index >= 0) records[spec.key][index] = {...records[spec.key][index],...item}; else records[spec.key].unshift(item);
    if (type === 'department') saveDepartments(); else write(storage[spec.key], records[spec.key]);
    window.__SANAD_ADMIN_STATE__ = { ...(window.__SANAD_ADMIN_STATE__ || {}), ...Object.fromEntries(Object.entries(storage).map(([key, name]) => [name, records[key]])) };
    resetForm(type); renderAll(); notify(t('saved'));
  }));
  const departmentDialog = document.getElementById('departmentCreateDialog');
  document.getElementById('quickAddDepartment').addEventListener('click',() => departmentDialog.showModal());
  document.getElementById('closeDepartmentDialog').addEventListener('click',() => departmentDialog.close());
  document.getElementById('cancelDepartmentDialog').addEventListener('click',() => departmentDialog.close());
  document.getElementById('quickDepartmentForm').addEventListener('submit',async event => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    const data = new FormData(form);
    const name = String(data.get('name')).trim();
    const normalized = name.toLocaleLowerCase();
    if (records.departments.some(item => item.name.trim().toLocaleLowerCase() === normalized)) {
      form.elements.name.setCustomValidity(t('duplicateDepartment'));
      form.reportValidity();
      form.elements.name.setCustomValidity('');
      return;
    }
    const department = {
      id:id(),
      name,
      arName:String(data.get('arName') || '').trim(),
      lead:t('unassigned'),
      clinic:t('unassigned'),
      status:'active'
    };
    if (serverAdmin) {
      try {
        const result = await serverMutation('create_department', {
          name: department.name,
          arName: department.arName,
          lead: department.lead,
          clinic: department.clinic,
          status: department.status,
        }, ['departments', 'overview']);
        const created = records.departments.find(entry => String(entry.id) === String(result?.id));
        renderDepartmentManager();
        renderDoctorDepartmentOptions(created?.id);
        document.getElementById('doctorDepartment').value = created?.id || '';
        form.reset();
        departmentDialog.close();
      } catch (error) {
        notify(error.message || 'Could not create the department.');
      }
      return;
    }
    records.departments.unshift(department);
    saveDepartments();
    renderDepartmentManager();
    renderDoctorDepartmentOptions(department.id);
    document.getElementById('doctorDepartment').value = department.id;
    form.reset();
    departmentDialog.close();
    notify(t('saved'));
  });
  document.getElementById('staffRequestRows').addEventListener('click', async event => {
    const button = event.target.closest('[data-staff-request-action]');
    if (!button) return;
    const request = staffRequests.find(item => String(item.id) === button.dataset.id);
    if (!request || request.status !== 'pending') return;
    const nextStatus = button.dataset.staffRequestAction === 'approve' ? 'approved' : 'rejected';
    if (serverAdmin) {
      try {
        await serverMutation(
          nextStatus === 'approved' ? 'approve_staff_request' : 'reject_staff_request',
          { request_id: request.id },
          ['staffRequests', 'staff', 'doctors', 'nurses', 'overview']
        );
      } catch (error) {
        notify(error.message || 'Could not update this staff request.');
      }
      return;
    }
    updateAdminAccountStatus(request, nextStatus);
    request.status = nextStatus;
    if (request.status === 'approved') addApprovedStaffToDirectory(request);
    window.__SANAD_ADMIN_STATE__ = {
      ...(window.__SANAD_ADMIN_STATE__ || {}),
      [storage.staff]: records.staff,
      [storage.doctors]: records.doctors
    };
    renderStaffRequests();
    renderNurseDirectory();
    renderStaffManagement();
    renderDoctors();
  });

  document.getElementById('inventoryRows').addEventListener('click', async event => {
    const button = event.target.closest('[data-action]');
    if (!button || !event.currentTarget.contains(button)) return;
    event.stopPropagation();
    const {action, id:recordId} = button.dataset;
    const item = records.inventory.find(row => String(row.id) === recordId);
    if (!item) return;
    if (action === 'decrease') {
      if (serverAdmin) {
        try {
          await serverMutation('decrease_inventory', { id: recordId }, ['inventory', 'overview']);
        } catch (error) {
          notify(error.message || 'Could not update inventory.');
        }
        return;
      }
      item.quantity = Math.max(0, Number(item.quantity) - 1);
      write(storage.inventory, records.inventory);
      renderInventory();
      notify(item.quantity <= item.threshold ? t('alertLow')(item.name,item.quantity) : t('saved'));
      return;
    }
    if (action === 'edit') {
      fillForm('inventory', item);
      return;
    }
    if (action === 'delete') {
      await showConfirmModal({
        ...deleteConfirmation('inventory', item),
        onConfirm: async () => {
          if (serverAdmin) {
            await serverMutation('delete_inventory', { id: recordId }, ['inventory', 'overview']);
            return;
          }
          records.inventory = records.inventory.filter(row => row.id !== recordId);
          write(storage.inventory, records.inventory);
          renderInventory();
          notify(t('saved'));
        }
      });
    }
  });

  document.addEventListener('click',async event => {
    const button = event.target.closest('[data-action],[data-form-reset]'); if (!button) return;
    if (button.dataset.formReset) { resetForm(button.dataset.formReset); return; }
    const {action,type,id:recordId} = button.dataset;
    if (type === 'inventory') return;
    if (action === 'decrease') {
      const item = records.inventory.find(row => row.id === recordId); if (!item) return;
      item.quantity = Math.max(0,Number(item.quantity) - 1); recordLowStock(item); write(storage.inventory,records.inventory); renderInventory(); notify(item.quantity <= item.threshold ? t('alertLow')(item.name,item.quantity) : t('saved')); return;
    }
    if (action === 'edit') {
      const row = records[forms[type].key].find(item => String(item.id) === recordId); if (row) fillForm(type,row); return;
    }
    if (action === 'archive') {
      const item = records.departments.find(row => String(row.id) === recordId); if (!item) return;
      if (serverAdmin) {
        try {
          await serverMutation('set_department_status', {
            id: recordId,
            status: item.status === 'archived' ? 'active' : 'archived',
          }, ['departments', 'doctors', 'overview']);
        } catch (error) {
          notify(error.message || 'Could not update the department.');
        }
        return;
      }
      item.status = item.status === 'archived' ? 'active' : 'archived'; saveDepartments(); renderDepartmentManager(); renderDoctorDepartmentOptions(); notify(t('saved')); return;
    }
    if (action === 'delete') {
      const item = records[forms[type].key].find(row => String(row.id) === recordId);
      if (!item) return;
      if (type === 'department' && records.doctors.some(doctor => doctor.departmentId === recordId)) {
        notify(t('cannotDeleteDepartment'));
        return;
      }
      await showConfirmModal({
        ...deleteConfirmation(type, item),
        onConfirm: async () => {
          if (serverAdmin) {
            const refreshKeys = type === 'department'
              ? ['departments', 'doctors', 'overview']
              : type === 'doctor'
                ? ['doctors', 'overview']
                : type === 'nurse'
                  ? ['nurses', 'overview']
                : type === 'resource'
                  ? ['resources', 'overview']
                  : ['staff', 'overview'];
            if (type !== 'doctor' && type !== 'nurse') {
              await serverMutation(`delete_${type}`, { id: recordId }, refreshKeys);
              return;
            }
            await window.SANAD_ADMIN_BRIDGE.post({ action: `delete_${type}`, id: recordId });
            const spec = forms[type];
            records[spec.key] = records[spec.key].filter(row => String(row.id) !== recordId);
            window.__SANAD_ADMIN_STATE__ = {
              ...(window.__SANAD_ADMIN_STATE__ || {}),
              [storage[spec.key]]: records[spec.key]
            };
            renderAll();
            try {
              await refreshServerData(adminRole === 'hr_manager' ? [...refreshKeys, 'analytics'] : refreshKeys);
              renderAll();
              notify(t('saved'));
            } catch (error) {
              notify(error.message || 'Deleted, but could not refresh the dashboard.');
            }
            return;
          }
          const spec = forms[type]; records[spec.key] = records[spec.key].filter(row => row.id !== recordId);
          if (type === 'department') saveDepartments(); else write(storage[spec.key], records[spec.key]);
          window.__SANAD_ADMIN_STATE__ = { ...(window.__SANAD_ADMIN_STATE__ || {}), ...Object.fromEntries(Object.entries(storage).map(([key, name]) => [name, records[key]])) };
          renderAll(); notify(t('saved'));
        }
      });
    }
  });
  const adminNavLinks = [...document.querySelectorAll('#adminNav a[data-section]')];
  const visibleAdminSections = () => adminNavLinks
    .filter(link => !link.hidden)
    .map(link => document.getElementById(link.dataset.section))
    .filter(section => section && !section.hidden);
  let activeAdminSection = '';
  function updateAdminSection(sectionId, updateLocation = false) {
    adminNavLinks.forEach(link => link.classList.toggle('active', link.dataset.section === sectionId));
    if (activeAdminSection === sectionId) return;
    activeAdminSection = sectionId;
    if (updateLocation) {
      const routeParams = new URLSearchParams(location.search);
      routeParams.set('lang', lang);
      routeParams.set('theme', dark ? 'dark' : 'light');
      history.replaceState({ section: sectionId }, '', `${location.pathname}?${routeParams}#${sectionId}`);
    }
  }
  function syncAdminSection() {
    const sections = visibleAdminSections();
    if (!sections.length) return;
    const activationPoint = window.innerHeight * 0.3;
    let currentSection = sections[0];
    sections.forEach(section => {
      if (section.getBoundingClientRect().top <= activationPoint) currentSection = section;
    });
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
      currentSection = sections[sections.length - 1];
    }
    updateAdminSection(currentSection.id, true);
  }
  let adminScrollSyncScheduled = false;
  function scheduleAdminSectionSync() {
    if (adminScrollSyncScheduled) return;
    adminScrollSyncScheduled = true;
    window.requestAnimationFrame(() => {
      adminScrollSyncScheduled = false;
      syncAdminSection();
    });
  }
  adminNavLinks.forEach(link => link.addEventListener('click', event => {
    event.preventDefault();
    const sectionId = link.dataset.section;
    document.getElementById(sectionId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    updateAdminSection(sectionId, true);
  }));
  window.addEventListener('scroll', scheduleAdminSectionSync, { passive: true });
  window.addEventListener('resize', scheduleAdminSectionSync);
  renderAll();
  scheduleAdminSectionSync();
})();
