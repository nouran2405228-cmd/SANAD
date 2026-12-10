/*
 * Database login check for the existing login form. It runs before the
 * original handler:
 *  - account found + approved  -> PHP session started, redirect to dashboard
 *  - non-patient still pending -> shows "Your request is pending and waiting for approval."
 *  - anything else (unknown email, wrong password, server down) -> the original
 *    handler in auth.js runs exactly as before.
 */
(() => {
  'use strict';

  if (document.body.dataset.authPage !== 'login') return;

  const ENDPOINT = '../controllers/login_process.php';
  const language = () => (document.documentElement.lang === 'ar' ? 'ar' : 'en');
  const theme = () => (document.body.classList.contains('dark') ? 'dark' : 'light');
  let passThrough = false;

  function showMessage(message) {
    const target = document.getElementById('authFeedback');
    if (!target) return;
    const notice = document.createElement('div');
    notice.className = 'status-message';
    notice.setAttribute('role', 'alert');
    notice.textContent = message; // textContent => no XSS
    target.replaceChildren(notice);
  }

  function startFrontendSession(session) {
    // Same keys the existing dashboards already read.
    sessionStorage.setItem('isLoggedIn', 'true');
    sessionStorage.setItem('userRole', session.role);
    localStorage.setItem('sanad_session_active', 'true');
    localStorage.setItem('sanad_session_role', session.role);
    localStorage.setItem('sanad_session_name', session.name);
    if (session.role === 'admin') localStorage.setItem('admin_role', session.adminRole);
    else localStorage.removeItem('admin_role');
  }

  function runOriginalHandler(form) {
    passThrough = true;
    try {
      form.requestSubmit();
    } finally {
      passThrough = false;
    }
  }

  document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form || form.id !== 'authForm' || passThrough) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    if (!form.reportValidity()) return;

    try {
      const tokenResponse = await fetch(`${ENDPOINT}?action=csrf`, { credentials: 'same-origin' });
      const { csrf_token: csrfToken } = await tokenResponse.json();

      const body = new URLSearchParams(new FormData(form));
      body.set('csrf_token', csrfToken);
      body.set('lang', language());

      const response = await fetch(ENDPOINT, { method: 'POST', body, credentials: 'same-origin' });
      const data = await response.json();

      if (data.success) {
        startFrontendSession(data.session);
        const params = new URLSearchParams({ lang: language(), theme: theme() });
        if (data.session.role === 'admin') params.set('adminRole', data.session.adminRole);
        location.href = `${data.redirect}?${params}`;
        return;
      }
      if (data.code === 'pending') {
        showMessage(data.message);
        return;
      }
    } catch (error) {
      // database/PHP unreachable: fall through to the original behaviour
    }

    runOriginalHandler(form);
  }, true);
})();
