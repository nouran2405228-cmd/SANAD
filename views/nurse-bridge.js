/* Loads the nurse data from MySQL, THEN starts controllers/nurse-dashboard.js. */
(async () => {
  'use strict';
  const API = '../controllers/nurse_dashboard_api.php';

  /** Single source of truth; notifies subscribers after every change (Observer). */
  class NurseStore {
    #listeners = new Set();
    state = null;
    subscribe(listener) { this.#listeners.add(listener); }
    list() { return this.state.appointments.map(item => ({ ...item })); }
    async request(fields) {
      const response = await fetch(API, fields && { method: 'POST', body: new URLSearchParams({ ...fields, csrf_token: this.state.csrf_token }) });
      const data = await response.json();
      if (!data.success) throw Object.assign(new Error(data.message), { status: response.status });
      this.state = data.nurse ? data : this.state;
    }
    async send(action, fields) {
      try {
        await this.request({ action, ...fields });
      } catch (error) {
        alert(window.sanadTranslate(error.message, document.documentElement.lang));
        return false;
      }
      this.#listeners.forEach(listener => listener());
      return true;
    }
    /** Picks up new requests without a page reload; re-renders only when something changed. */
    async refresh() {
      const stamp = () => JSON.stringify([this.state.requests, this.state.serviceRequests, this.state.appointments]);
      const before = stamp();
      try { await this.request(); } catch { return; }
      if (stamp() !== before) this.#listeners.forEach(listener => listener());
    }
    vitalsFor(code) {
      const patient = this.state.patients.find(item => item.code === code);
      return this.state.vitals.filter(v => patient && v.patient_id === patient.patient_id).map(v => ({
        ...v, values: JSON.parse(v.reading), recordedBy: { name: v.recorder, role: 'nurse' }
      }));
    }
  }

  const store = new NurseStore();
  try {
    await store.request();
  } catch (error) {
    if (error.status === 401 || error.status === 403) {
      sessionStorage.removeItem('isLoggedIn');
      location.replace('login.html');
    } else {
      document.body.classList.add('authorized');
      document.querySelector('.nurse-main').textContent = 'Could not load the nurse dashboard. Check MySQL and import nurse_dashboard.sql.';
    }
    return;
  }

  localStorage.setItem('sanad_session_name', store.state.nurse.name);
  window.__SANAD_NURSE_SESSION__ = store.state.nurse;
  window.SANAD_NURSE_STORE = store;

  const [root] = store.state.menu;
  const labels = [[document.querySelector('.sidebar-label'), root]];
  document.getElementById('nurseNav').replaceChildren(...root.children.map(item => {
    const link = Object.assign(document.createElement('a'), { href: `#${item.section_key}` });
    link.dataset.section = item.section_key;
    if (item.section_key === 'patient-vitals') link.id = 'vitalsNavLink';
    labels.push([link, item]);
    return link;
  }));
  const translateMenu = () => labels.forEach(([node, item]) => { node.textContent = document.documentElement.lang === 'ar' ? item.label_ar : item.label_en; });
  translateMenu();
  new MutationObserver(translateMenu).observe(document.documentElement, { attributeFilter: ['lang'] });

  document.getElementById('logoutButton').addEventListener('click', () => {
    fetch(API, { method: 'POST', keepalive: true, body: new URLSearchParams({ action: 'logout', csrf_token: store.state.csrf_token }) });
  });
  document.body.append(Object.assign(document.createElement('script'), { src: '../controllers/nurse-dashboard.js' }));
})();
