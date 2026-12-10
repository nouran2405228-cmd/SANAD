(() => {
  const months = ['2026-12', '2026-11', '2026-10'];
  const palette = ['#0d5448', 'rgb(20, 123, 105)', '#20b298', '#74cbb8', '#b7e5d9', '#587e75'];
  const monthLabels = ['December 2026', 'November 2026', 'October 2026'];
  const monthly = values => ({ values });
  const barSeries = (title, labels, completedByMonth) => ({ title, labels, completedByMonth });
  const donutSegment = (label, values) => ({ label, values });
  const donutMode = (key, segments) => ({ key, segments });
  const nurseDemo = {
    dailyProgress: [
      [[4, 5], [4, 5], [4, 5]],
      [[4, 5], [3, 4], [4, 5]],
      [[3, 4], [4, 5], [3, 4]]
    ],
    pendingRequests: [[2, 1, 1], [1, 2, 1], [2, 1, 2]],
    approvalRates: [88.5, 86.7, 90.2],
    rescheduledRates: [6.2, 7.1, 5.8],
    doctorLoads: [[84, 76, 68], [79, 72, 65], [74, 69, 61]],
    weeklyStatus: [
      { completed: [24, 21, 19], changed: [2, 1, 2] },
      { completed: [22, 20, 18], changed: [1, 2, 1] },
      { completed: [20, 18, 17], changed: [2, 1, 2] }
    ]
  };
  const data = {
    hospital_admin: {
      title: 'Hospital Administrator',
      kpis: [
        { label: 'monthlyGrossRevenue', format: 'currency', metric: monthly([1842500, 1698000, 1589000]), trend: 'upComparedToLastMonth', tone: 'positive' },
        { label: 'totalBookings', format: 'number', metric: monthly([382, 351, 329]), trend: 'bookingsInReportingPeriod', tone: 'positive' },
        { label: 'averageRevenuePerVisit', format: 'currency', metric: monthly([482, 484, 483]), trend: 'stableComparedToLastMonth', tone: 'positive' },
        { label: 'lowStockSupplies', format: 'number', metric: monthly([4, 5, 7]), trend: 'requiresAttention', tone: 'alert' }
      ],
      bar: barSeries('revenueByDepartment', ['Cardiology', 'Pediatrics', 'Orthopedics', 'Diagnostics', 'Other Clinics'],
        [[420000, 315000, 278000, 512000, 317500], [390000, 296000, 254000, 465000, 293000], [366000, 275000, 231000, 438000, 279000]]),
      donut: {
        title: 'consultationsVsDiagnostics',
        modes: [
          donutMode('byRevenue', [
            donutSegment('consultations', [1024000, 938000, 876000]),
            donutSegment('labServices', [346500, 318000, 298000]),
            donutSegment('imagingServices', [472000, 436000, 415000])
          ]),
          donutMode('byBookings', [
            donutSegment('consultations', [236, 218, 204]),
            donutSegment('labServices', [91, 83, 78]),
            donutSegment('imagingServices', [55, 50, 47])
          ])
        ]
      }
    },
    hr_manager: {
      title: 'Human Resources Manager',
      kpis: [
        { label: 'activeMedicalStaff', format: 'number', metric: monthly([84, 82, 79]), trend: 'activeRoster', tone: 'positive' },
        { label: 'doctorToNurseRatio', format: 'label', metric: monthly(['1:2.4', '1:2.3', '1:2.2']), trend: 'careTeamCoverage', tone: 'positive' },
        { label: 'pendingOnboardingRequests', format: 'number', metric: monthly([7, 9, 11]), trend: 'awaitingReview', tone: 'alert' },
        { label: 'inactiveOrOnLeaveStaff', format: 'number', metric: monthly([5, 6, 8]), trend: 'staffAvailability', tone: 'alert' }
      ],
      bar: barSeries('activeStaffByDepartment', ['Cardiology', 'Pediatrics', 'Orthopedics', 'Diagnostics', 'Outpatient Center'],
        [[18, 15, 13, 21, 17], [17, 15, 12, 20, 18], [16, 14, 12, 19, 18]]),
      donut: {
        title: 'shiftAllocation',
        modes: [donutMode('shiftAllocation', [
          donutSegment('morningShift', [36, 35, 33]),
          donutSegment('eveningShift', [29, 28, 27]),
          donutSegment('nightShift', [19, 19, 19])
        ])]
      }
    },
    patient_access_manager: {
      title: 'Patient Access Manager',
      kpis: [
        { label: 'appointmentCompletionRate', format: 'percent', metric: monthly([91.4, 90.8, 89.9]), trend: 'completionTrend', tone: 'positive' },
        { label: 'cancellationNoShowRate', format: 'percent', metric: monthly([6.2, 6.8, 7.1]), trend: 'cancellationTrend', tone: 'alert' },
        { label: 'mostBookedDiagnosticService', format: 'label', metric: monthly(['MRI scan', 'Complete blood count', 'MRI scan']), trend: 'topDiagnosticService', tone: 'positive' },
        { label: 'pendingApprovalQueue', format: 'number', metric: monthly([18, 23, 27]), trend: 'awaitingReview', tone: 'alert' }
      ],
      bar: barSeries('bookingsByClinic', ['Cardiology', 'Pediatrics', 'Orthopedics', 'Central Laboratory', 'Advanced Imaging'],
        [[126, 98, 84, 112, 76], [118, 93, 79, 104, 72], [109, 88, 75, 96, 68]]),
      donut: {
        title: 'peakBookingTimeSlots',
        modes: [donutMode('bookingTimeSlots', [
          donutSegment('morningSlot', [168, 155, 143]),
          donutSegment('afternoonSlot', [221, 204, 191]),
          donutSegment('eveningSlot', [107, 98, 91])
        ])]
      }
    },
    doctor: {
      title: 'Doctor',
      kpis: [
        { label: 'todaysConsultationProgress', format: 'label', metric: monthly(['18 / 24', '16 / 22', '15 / 21']), trend: 'completedOfTodayTotal', tone: 'positive' },
        { label: 'estimatedMonthlyConsultationFees', format: 'currency', metric: monthly([24600, 22100, 20500]), trend: 'feeEstimate', tone: 'positive' },
        { label: 'personalCancellationRate', format: 'percent', metric: monthly([4.8, 5.2, 5.6]), trend: 'cancellationTrend', tone: 'positive' },
        { label: 'followUpReturnRate', format: 'percent', metric: monthly([72, 69, 67]), trend: 'returnRateTrend', tone: 'positive' }
      ],
      bar: barSeries('weeklyConsultationLoad', ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
        [[14, 17, 19, 16, 20, 12], [13, 16, 17, 15, 18, 11], [12, 15, 16, 14, 17, 10]]),
      donut: {
        title: 'visitTypeSplit',
        modes: [donutMode('visitTypeSplit', [
          donutSegment('firstTimeConsultation', [154, 142, 131]),
          donutSegment('followUpVisit', [108, 99, 94]),
          donutSegment('serviceReview', [42, 38, 35])
        ])]
      }
    },
    nurse: {
      title: 'Nurse',
      kpis: [
        { label: 'todaysAssignedDoctorAppointments', format: 'progress', metric: monthly([{ completed: 12, total: 15 }, { completed: 11, total: 14 }, { completed: 10, total: 13 }]), trend: 'assignedDoctorScope', tone: 'positive' },
        { label: 'pendingRequestsToReview', format: 'number', metric: monthly([4, 4, 5]), trend: 'awaitingReview', tone: 'alert' },
        { label: 'requestApprovalRate', format: 'percent', metric: monthly(nurseDemo.approvalRates), trend: 'approvedRequests', tone: 'positive' },
        { label: 'rescheduledPostponedRate', format: 'percent', metric: monthly(nurseDemo.rescheduledRates), trend: 'scheduleChanges', tone: 'alert' }
      ],
      bar: barSeries('appointmentLoadPerDoctor', [], [[], [], []]),
      donut: {
        title: 'weeklyScheduleStatus',
        modes: [donutMode('weeklyScheduleStatus', [
          donutSegment('Completed', [64, 60, 55]),
          donutSegment('postponedRescheduled', [5, 4, 5])
        ])]
      }
    }
  };

  function clone(value) {
    return JSON.parse(JSON.stringify(value));
  }
  function valueAt(metric, monthIndex) {
    return metric.values[monthIndex];
  }
  function formatValue(value, format, locale, language) {
    if (format === 'currency') return `${Number(value).toLocaleString(locale)} EGP`;
    if (format === 'number') return Number(value).toLocaleString(locale);
    if (format === 'percent') return `${Number(value).toLocaleString(locale, { maximumFractionDigits: 1 })}%`;
    if (format === 'progress') return `${Number(value.completed).toLocaleString(locale)} / ${Number(value.total).toLocaleString(locale)} ${translate('Completed', language)}`;
    if (format === 'label') return translate(value, language);
    return String(value);
  }
  function translationsFor(language) {
    return window.TRANSLATIONS.analytics[language] || window.TRANSLATIONS.analytics.en;
  }
  function translate(key, language) {
    return translationsFor(language)[key] || key;
  }
  function numberLocale(language) {
    return language === 'ar' ? 'ar-EG' : 'en-US';
  }
  function currentMonthIndex() {
    const current = `${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}`;
    const index = months.indexOf(current);
    return index < 0 ? 0 : index;
  }
  function nurseModel(base, monthIndex, context) {
    const assigned = context.assignedDoctors || [];
    const progress = nurseDemo.dailyProgress[monthIndex].slice(0, assigned.length);
    const completedToday = progress.reduce((sum, item) => sum + item[0], 0);
    const totalToday = progress.reduce((sum, item) => sum + item[1], 0);
    const pending = nurseDemo.pendingRequests[monthIndex]
      .slice(0, assigned.length)
      .reduce((sum, count) => sum + count, 0);
    const weekly = nurseDemo.weeklyStatus[monthIndex];
    base.kpis[0].metric.values[monthIndex] = { completed: completedToday, total: totalToday };
    base.kpis[1].metric.values[monthIndex] = pending;
    base.kpis[2].metric.values[monthIndex] = nurseDemo.approvalRates[monthIndex];
    base.kpis[3].metric.values[monthIndex] = nurseDemo.rescheduledRates[monthIndex];
    base.bar.labels = assigned;
    base.bar.completedByMonth[monthIndex] = nurseDemo.doctorLoads[monthIndex].slice(0, assigned.length);
    base.donut.modes[0].segments[0].values[monthIndex] = weekly.completed
      .slice(0, assigned.length)
      .reduce((sum, count) => sum + count, 0);
    base.donut.modes[0].segments[1].values[monthIndex] = weekly.changed
      .slice(0, assigned.length)
      .reduce((sum, count) => sum + count, 0);
    return base;
  }

  function mount(root, options = {}) {
    const hasRole = value => Object.prototype.hasOwnProperty.call(data, value);
    let role = hasRole(options.role) ? options.role : 'hospital_admin';
    let language = options.language || (document.documentElement.lang === 'ar' ? 'ar' : 'en');
    let monthIndex = currentMonthIndex();
    let descending = true;
    let donutModeIndex = 0;
    let customContext = options.context || {};
    let model;
    let barChart;
    let donutChart;
    root.classList.add('analytics-section');
    root.setAttribute('dir', language === 'ar' ? 'rtl' : 'ltr');
    root.innerHTML = `
      <div class="analytics-shell">
        <div class="analytics-heading">
          <div><span class="analytics-kicker" data-text="analyticsKicker"></span><h2 data-text="analyticsTitle"></h2><p data-text="analyticsIntro"></p></div>
        </div>
        <div class="analytics-controls">
          <label class="analytics-month-control"><span data-text="reportingMonth"></span><select data-month></select></label>
        </div>
        <div class="analytics-kpi-grid" data-kpis></div>
        <div class="analytics-charts-grid">
          <article class="analytics-chart-card">
            <div class="analytics-chart-heading"><div><h3 data-bar-title></h3><p data-chart-caption></p></div>
              <div class="analytics-chart-tools"><button type="button" data-sort></button></div>
            </div>
            <div class="analytics-bar-wrap"><canvas data-bar-chart></canvas></div>
          </article>
          <article class="analytics-chart-card">
            <div class="analytics-chart-heading"><div><h3 data-donut-title></h3><p data-donut-caption></p></div>
              <div class="analytics-mode-toggle" data-donut-modes></div>
            </div>
            <div class="analytics-donut-wrap"><canvas data-donut-chart></canvas><div class="analytics-donut-center"><span data-center-label></span><strong data-center-value></strong></div></div>
            <div class="analytics-legend" data-legend></div>
          </article>
        </div>
      </div>`;
    const monthSelect = root.querySelector('[data-month]');
    months.forEach((month, index) => {
      const option = document.createElement('option');
      option.value = month;
      option.textContent = translate(monthLabels[index], language);
      monthSelect.appendChild(option);
    });
    monthSelect.value = months[monthIndex];
    function buildKpis() {
      const container = root.querySelector('[data-kpis]');
      container.replaceChildren();
      model.kpis.forEach((card, index) => {
        const value = valueAt(card.metric, monthIndex);
        const article = document.createElement('article');
        article.className = 'analytics-kpi';
        const header = document.createElement('div');
        header.className = 'analytics-kpi-top';
        const label = document.createElement('span');
        label.className = 'analytics-kpi-label';
        label.textContent = translate(card.label, language);
        const icon = document.createElement('span');
        icon.className = 'analytics-kpi-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = ['↗', '▤', '◉', '⌑'][index];
        header.append(label, icon);
        const primary = document.createElement('strong');
        primary.className = `analytics-kpi-value${card.format === 'label' ? ' is-text' : ''}`;
        primary.textContent = formatValue(value, card.format, numberLocale(language), language);
        const footer = document.createElement('div');
        footer.className = 'analytics-kpi-footer';
        const trend = document.createElement('span');
        trend.className = `analytics-trend${card.tone === 'alert' ? ' is-alert' : ''}`;
        trend.textContent = translate(card.trend, language);
        const context = document.createElement('span');
        context.className = 'analytics-kpi-context';
        context.textContent = translate(monthLabels[monthIndex], language);
        footer.append(trend, context);
        article.append(header, primary, footer);
        container.appendChild(article);
      });
    }
    function selectedBarValues() {
      return [...model.bar.completedByMonth[monthIndex]];
    }
    function chartColors() {
      return getComputedStyle(root).getPropertyValue('--color-text-muted').trim() || '#70817c';
    }
    function renderBar() {
      const labels = [...model.bar.labels];
      const values = selectedBarValues();
      const sorted = labels.map((label, index) => ({ label, value: values[index] || 0 }))
        .sort((left, right) => descending ? right.value - left.value : left.value - right.value);
      const context = root.querySelector('[data-bar-chart]').getContext('2d');
      const gradient = context.createLinearGradient(0, 0, 0, 220);
      gradient.addColorStop(0, '#20b298');
      gradient.addColorStop(1, '#0d5448');
      if (barChart) barChart.destroy();
      if (typeof Chart !== 'function') return;
      barChart = new Chart(context, {
        type: 'bar',
        data: {
          labels: sorted.map(item => translate(item.label, language)),
          datasets: [{
            data: sorted.map(item => item.value),
            backgroundColor: gradient,
            borderRadius: { topLeft: 7, topRight: 7 },
            borderSkipped: 'bottom',
            maxBarThickness: 45
          }]
        },
        options: {
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: item => {
                  const total = item.dataset.data.reduce((sum, value) => sum + value, 0);
                  const share = total ? (item.raw / total * 100).toFixed(1) : '0.0';
                  return `${item.raw.toLocaleString(numberLocale(language))} · ${share}% ${translate('shareOfTotal', language)}`;
                }
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: chartColors(), font: { size: 9 } } },
            y: { beginAtZero: true, grid: { color: 'rgba(125,145,138,.12)' }, ticks: { color: chartColors(), font: { size: 9 }, precision: 0 } }
          }
        }
      });
    }
    function renderDonut() {
      const mode = model.donut.modes[donutModeIndex] || model.donut.modes[0];
      const segments = mode.segments.map(segment => ({
        label: segment.label,
        value: segment.values[monthIndex] || 0
      }));
      const total = segments.reduce((sum, item) => sum + item.value, 0);
      const context = root.querySelector('[data-donut-chart]').getContext('2d');
      if (donutChart) donutChart.destroy();
      if (typeof Chart === 'function') {
        donutChart = new Chart(context, {
          type: 'doughnut',
          data: {
            labels: segments.map(item => translate(item.label, language)),
            datasets: [{ data: segments.map(item => item.value), backgroundColor: palette, borderColor: getComputedStyle(root).getPropertyValue('--color-surface').trim() || '#fff', borderWidth: 3, hoverOffset: 4 }]
          },
          options: {
            maintainAspectRatio: false,
            cutout: '72%',
            plugins: {
              legend: { display: false },
              tooltip: { callbacks: { label: item => `${item.label}: ${item.raw.toLocaleString(numberLocale(language))} · ${(total ? item.raw / total * 100 : 0).toFixed(1)}%` } }
            }
          }
        });
      }
      root.querySelector('[data-center-label]').textContent = translate('total', language);
      root.querySelector('[data-center-value]').textContent = total.toLocaleString(numberLocale(language));
      const legend = root.querySelector('[data-legend]');
      legend.replaceChildren();
      segments.forEach((segment, index) => {
        const card = document.createElement('div');
        card.className = 'analytics-legend-card';
        const swatch = document.createElement('span');
        swatch.className = 'analytics-legend-swatch';
        swatch.style.background = palette[index % palette.length];
        const copy = document.createElement('span');
        copy.className = 'analytics-legend-copy';
        const label = document.createElement('span');
        label.textContent = translate(segment.label, language);
        const value = document.createElement('strong');
        value.textContent = segment.value.toLocaleString(numberLocale(language));
        copy.append(label, value);
        card.append(swatch, copy);
        legend.appendChild(card);
      });
    }
    function rebuildModel() {
      model = clone(data[role]);
      if (role === 'nurse') model = nurseModel(model, monthIndex, customContext);
      root.querySelector('[data-bar-title]').textContent = translate(model.bar.title, language);
      root.querySelector('[data-donut-title]').textContent = translate(model.donut.title, language);
      root.querySelector('[data-chart-caption]').textContent = translate(monthLabels[monthIndex], language);
      root.querySelector('[data-donut-caption]').textContent = translate(monthLabels[monthIndex], language);
      const modes = root.querySelector('[data-donut-modes]');
      modes.replaceChildren();
      modes.hidden = model.donut.modes.length < 2;
      if (donutModeIndex >= model.donut.modes.length) donutModeIndex = 0;
      model.donut.modes.forEach((mode, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = translate(mode.key, language);
        button.setAttribute('aria-pressed', String(index === donutModeIndex));
        button.addEventListener('click', () => {
          donutModeIndex = index;
          rebuildModel();
        });
        modes.appendChild(button);
      });
      const sortButton = root.querySelector('[data-sort]');
      sortButton.textContent = translate(descending ? 'sortHighestFirst' : 'sortLowestFirst', language);
      sortButton.setAttribute('aria-pressed', String(descending));
      buildKpis();
      renderBar();
      renderDonut();
    }
    function updateLabels() {
      root.querySelectorAll('[data-text]').forEach(element => {
        element.textContent = translate(element.dataset.text, language);
      });
      monthSelect.querySelectorAll('option').forEach((option, index) => {
        option.textContent = translate(monthLabels[index], language);
      });
      rebuildModel();
    }

    monthSelect.addEventListener('change', () => {
      monthIndex = months.indexOf(monthSelect.value);
      rebuildModel();
    });
    root.querySelector('[data-sort]').addEventListener('click', () => {
      descending = !descending;
      rebuildModel();
    });
    updateLabels();

    return {
      update(next = {}) {
        if (hasRole(next.role)) {
          role = next.role;
        }
        if (next.language) {
          language = next.language;
          root.setAttribute('dir', language === 'ar' ? 'rtl' : 'ltr');
        }
        if (next.context) customContext = next.context;
        updateLabels();
      },
      updateContext(context) {
        customContext = context;
        rebuildModel();
      },
      getRole() {
        return role;
      }
    };
  }

  window.SANAD_ANALYTICS = { mount, months: [...months] };
})();
