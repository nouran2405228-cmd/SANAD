(() => {
  'use strict';

  const ADMIN_API = '../controllers/admin_dashboard_api.php';
  const HR_API = '../controllers/hr_manager_api.php';
  const PATIENT_ACCESS_API = '../controllers/patient_access_api.php';
  const LOGOUT_API = '../controllers/logout_process.php';
  let csrfToken = '';
  // login-bridge.js stores the admin role; each role has its own PHP endpoint.
  const ROLE_APIS = { hr_manager: HR_API, patient_access_manager: PATIENT_ACCESS_API };
  const endpoint = () => ROLE_APIS[localStorage.getItem('admin_role')] || ADMIN_API;

  async function call(url, options = {}) {
    const response = await fetch(url, {
      credentials: 'same-origin',
      ...options,
    });
    let data;
    try {
      data = await response.json();
    } catch (error) {
      throw Object.assign(new Error('The dashboard returned an invalid response.'), {
        status: response.status,
        cause: error,
      });
    }

    if (!response.ok || data.success === false) {
      throw Object.assign(new Error(data.message || 'The dashboard request failed.'), {
        status: response.status,
      });
    }
    return data;
  }

  async function get(action) {
    const data = await call(`${endpoint()}?action=${encodeURIComponent(action)}`);
    if (action === 'init') csrfToken = data.csrf_token || '';
    return data;
  }

  function post(fields) {
    if (!csrfToken) {
      return Promise.reject(Object.assign(new Error('Reload the dashboard to refresh its security token.'), {
        status: 419,
      }));
    }
    const body = new URLSearchParams();
    Object.entries({ ...fields, csrf_token: csrfToken }).forEach(([key, value]) => {
      if (value !== undefined && value !== null) body.set(key, String(value));
    });
    return call(endpoint(), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body,
    });
  }

  async function logout() {
    const body = new URLSearchParams({ csrf_token: csrfToken });
    return call(LOGOUT_API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body,
    });
  }

  window.SANAD_ADMIN_BRIDGE = { get, post, init: () => get('init'), logout };
})();
