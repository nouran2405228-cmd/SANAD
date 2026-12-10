/*
 * Connects the existing (JavaScript-rendered) sign-up form to the PHP backend.
 * It does not touch the markup or styles: it only replaces the mock "save to
 * memory" submit logic with a real POST to controllers/signup_process.php and
 * shows server messages in the existing #authFeedback area.
 */
(() => {
  'use strict';

  if (document.body.dataset.authPage !== 'signup') return;

  const ENDPOINT = '../controllers/signup_process.php';
  const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const language = () => (document.documentElement.lang === 'ar' ? 'ar' : 'en');
  const theme = () => (document.body.classList.contains('dark') ? 'dark' : 'light');

  function showMessages(messages) {
    const target = document.getElementById('authFeedback');
    if (!target) return;
    target.replaceChildren();
    messages.forEach(message => {
      const notice = document.createElement('div');
      notice.className = 'status-message';
      notice.setAttribute('role', 'alert');
      notice.textContent = message; // textContent => no XSS
      target.append(notice);
    });
  }

  // Small pop-up notification (used for "pending approval").
  function showToast(message) {
    document.querySelector('.sanad-toast')?.remove();
    const toast = document.createElement('div');
    toast.className = 'sanad-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    toast.textContent = message; // textContent => no XSS
    document.body.append(toast);
    requestAnimationFrame(() => toast.classList.add('show'));
    setTimeout(() => {
      toast.classList.remove('show');
      setTimeout(() => toast.remove(), 300);
    }, 6000);
  }

  function startFrontendSession(session) {
    // Same keys the existing dashboards already read.
    sessionStorage.setItem('isLoggedIn', 'true');
    sessionStorage.setItem('userRole', session.role);
    localStorage.setItem('sanad_session_active', 'true');
    localStorage.setItem('sanad_session_role', session.role);
    localStorage.setItem('sanad_session_name', session.name);
  }

  // ---- Doctor / Nurse: Specialty / Department as a <select> filled from the departments table ----
  const departments = (() => {
    try {
      return JSON.parse(document.getElementById('departmentsData')?.textContent || '[]');
    } catch (error) {
      return [];
    }
  })();

  function syncDepartmentField() {
    const role = document.getElementById('signupRole')?.value;
    const wrapper = document.getElementById('staffDepartmentField');
    const textInput = document.getElementById('staffDepartment');
    if (!wrapper || !textInput || !departments.length) return; // no departments: keep the text field

    let select = document.getElementById('departmentId');
    if (!select) {
      select = document.createElement('select');
      select.className = 'auth-select';
      select.id = 'departmentId';
      select.name = 'departmentId'; // department_id is what the server saves
      wrapper.append(select);
    }

    const copy = typeof TRANSLATIONS !== 'undefined' ? TRANSLATIONS.authValidation?.[language()] : null;
    const chosen = select.value;
    select.replaceChildren();
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = copy?.staffDepartmentPlaceholder || 'Select';
    select.append(placeholder);
    departments.forEach(department => {
      const option = document.createElement('option');
      option.value = String(department.department_id);
      option.textContent = department.name; // textContent => no XSS
      select.append(option);
    });
    select.value = chosen;

    const isDoctor = role === 'doctor' || role === 'nurse'; // doctors and nurses pick from the dropdown
    select.hidden = !isDoctor;
    select.disabled = !isDoctor;
    select.required = isDoctor;
    wrapper.querySelector('label')?.setAttribute('for', isDoctor ? 'departmentId' : 'staffDepartment');
    textInput.hidden = isDoctor;
    textInput.disabled = isDoctor;
    if (isDoctor) textInput.required = false;
  }

  document.addEventListener('change', event => {
    if (event.target.id === 'signupRole') syncDepartmentField();
  });
  const authRoot = document.getElementById('authRoot');
  if (authRoot) new MutationObserver(syncDepartmentField).observe(authRoot, { childList: true });
  syncDepartmentField();

  // Capture phase on document: runs before the original handlers, which are
  // then never reached (stopImmediatePropagation).
  document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form || form.id !== 'authForm') return;

    event.preventDefault();
    event.stopImmediatePropagation();
    if (!form.reportValidity()) return;

    const body = new URLSearchParams(new FormData(form));
    body.set('csrf_token', csrfToken());
    body.set('lang', language());

    const submit = form.querySelector('[type="submit"]');
    if (submit) submit.disabled = true;

    try {
      const response = await fetch(ENDPOINT, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      });
      const data = await response.json();

      if (!data.success) {
        const errors = data.errors ? Object.values(data.errors) : [];
        showMessages(errors.length ? errors : [data.message]);
        return;
      }

      if (!data.redirect) {
        // Staff / admin request: waiting for approval -> small notification
        document.getElementById('authFeedback')?.replaceChildren();
        showToast(data.message);
      } else {
        showMessages([data.message]);
      }

      if (data.redirect && data.session) {
        startFrontendSession(data.session);
        location.href = `${data.redirect}?${new URLSearchParams({ lang: language(), theme: theme() })}`;
        return;
      }

      form.reset(); // staff request pending approval
      document.getElementById('signupRole')?.dispatchEvent(new Event('change', { bubbles: true }));
    } catch (error) {
      showMessages([language() === 'ar' ? 'حدث خطأ ما. يرجى المحاولة لاحقًا.' : 'Something went wrong. Please try again later.']);
    } finally {
      if (submit) submit.disabled = false;
    }
  }, true);
})();
