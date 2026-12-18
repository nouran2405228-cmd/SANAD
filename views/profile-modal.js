(() => {
  'use strict';

  const API = '../controllers/profile_api.php';
  const $ = (selector, root = document) => root.querySelector(selector);
  const make = (tag, properties = {}) => Object.assign(document.createElement(tag), properties);
  const translate = text => window.sanadTranslate
    ? window.sanadTranslate(text, document.documentElement.lang === 'ar' ? 'ar' : 'en')
    : text;

  const trigger = $('#profileTrigger');
  if (!trigger) return;

  const backdrop = make('div', { className: 'profile-modal-backdrop', hidden: true });
  const dialog = make('section', {
    className: 'profile-modal',
    role: 'dialog',
    tabIndex: -1
  });
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', 'profileModalTitle');
  const header = make('header', { className: 'profile-modal-header' });
  const headingGroup = make('div');
  const title = make('h2', { id: 'profileModalTitle', textContent: 'My profile' });
  title.dataset.i18n = 'My profile';
  const intro = make('p', { textContent: 'Manage your contact details and profile photo.' });
  intro.dataset.i18n = 'Manage your contact details and profile photo.';
  headingGroup.append(title, intro);

  const closeButton = make('button', {
    className: 'profile-modal-close',
    type: 'button',
    textContent: 'Close profile'
  });
  closeButton.dataset.i18n = 'Close profile';
  closeButton.setAttribute('aria-label', 'Close profile');
  closeButton.dataset.i18nAriaLabel = 'Close profile';
  header.append(headingGroup, closeButton);

  const form = make('form', { className: 'profile-form', noValidate: true });
  const nameInput = make('input', {
    type: 'text',
    name: 'full_name',
    required: true,
    minLength: 2,
    maxLength: 120,
    autocomplete: 'name',
    dir: 'auto'
  });
  const phoneInput = make('input', {
    type: 'tel',
    name: 'phone_number',
    required: true,
    maxLength: 16,
    autocomplete: 'tel',
    inputMode: 'tel',
    pattern: '\\+\\d{8,15}',
    dir: 'ltr'
  });

  function labeledField(labelText, input) {
    const label = make('label');
    const caption = make('span', { textContent: labelText });
    caption.dataset.i18n = labelText;
    label.append(caption, input);
    return label;
  }

  const photoField = make('div', { className: 'profile-photo-field', hidden: true });
  const photoCaption = make('label', {
    htmlFor: 'profilePhotoInput',
    textContent: 'Profile photo'
  });
  photoCaption.dataset.i18n = 'Profile photo';
  const photoInput = make('input', {
    type: 'file',
    id: 'profilePhotoInput',
    name: 'photo',
    accept: 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp'
  });
  photoInput.setAttribute('aria-label', 'Choose photo');
  photoInput.dataset.i18nAriaLabel = 'Choose photo';
  const photoHelp = make('span', {
    className: 'profile-photo-help',
    textContent: 'Choose a JPG, PNG, or WebP image up to 2 MB.'
  });
  photoHelp.dataset.i18n = 'Choose a JPG, PNG, or WebP image up to 2 MB.';
  const photoPreview = make('img', {
    className: 'profile-photo-preview',
    alt: 'New profile photo preview',
    hidden: true
  });
  photoPreview.dataset.i18nAlt = 'New profile photo preview';
  photoField.append(photoCaption, photoInput, photoHelp, photoPreview);

  const status = make('p', {
    className: 'profile-modal-status',
    role: 'status',
    ariaLive: 'polite'
  });
  const actions = make('div', { className: 'profile-modal-actions' });
  const cancelButton = make('button', {
    className: 'profile-modal-cancel',
    type: 'button',
    textContent: 'Cancel'
  });
  cancelButton.dataset.i18n = 'Cancel';
  const saveButton = make('button', {
    className: 'profile-modal-save',
    type: 'submit',
    textContent: 'Save changes',
    disabled: true
  });
  saveButton.dataset.i18n = 'Save changes';
  actions.append(cancelButton, saveButton);

  form.append(
    labeledField('Full name', nameInput),
    labeledField('Mobile number', phoneInput),
    photoField,
    status,
    actions
  );
  dialog.append(header, form);
  backdrop.append(dialog);
  document.body.append(backdrop);

  let csrfToken = '';
  let currentProfile = null;
  let activeObjectUrl = '';
  let previousFocus = null;
  let photoSelectionInvalid = false;

  function setStatus(message, state = 'error') {
    status.textContent = translate(message);
    status.dataset.state = state;
  }

  function setPhotoPreview(url, fromFile = false) {
    const objectUrl = fromFile && typeof url === 'string' && url.startsWith('blob:') ? url : '';
    if (activeObjectUrl && activeObjectUrl !== objectUrl) {
      URL.revokeObjectURL(activeObjectUrl);
    }
    activeObjectUrl = objectUrl;
    const source = fromFile ? url : safeImageSource(url);
    photoPreview.hidden = !source;
    if (source) photoPreview.src = source;
    else photoPreview.removeAttribute('src');
  }

  function safeImageSource(value) {
    if (typeof value !== 'string' || value === '') return '';
    if (value.startsWith('blob:') && value === activeObjectUrl) return value;
    try {
      const source = new URL(value, window.location.href);
      return source.origin === window.location.origin && /^https?:$/.test(source.protocol)
        ? source.href
        : '';
    } catch (error) {
      return '';
    }
  }

  function updateAvatar(imageUrl) {
    const avatar = $('.profile-trigger-avatar', trigger);
    const icon = $('svg', trigger);
    const source = safeImageSource(imageUrl);
    if (source) {
      avatar.src = source;
      avatar.hidden = false;
      icon.hidden = true;
      avatar.onerror = () => {
        avatar.hidden = true;
        icon.hidden = false;
      };
    } else {
      avatar.removeAttribute('src');
      avatar.hidden = true;
      icon.hidden = false;
    }
  }

  function updateIdentity(profile) {
    const name = profile.full_name;
    ['#patientGreeting', '#doctorGreeting', '#nurseGreeting', '#adminGreeting'].forEach(selector => {
      const greeting = $(selector);
      if (greeting) {
        greeting.textContent = name;
        greeting.setAttribute('aria-label', name);
      }
    });
    localStorage.setItem('sanad_session_name', name);
    updateAvatar(profile.can_upload_photo ? profile.image_url : null);
  }

  async function request(url, options = {}) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    let data;
    try {
      data = await response.json();
    } catch (error) {
      throw Object.assign(new Error('Could not load your profile. Please try again.'), {
        status: response.status,
        cause: error
      });
    }
    if (!response.ok || data.success === false) {
      throw Object.assign(new Error(data.message || 'Could not load your profile. Please try again.'), {
        status: response.status
      });
    }
    return data;
  }

  function openModal() {
    previousFocus = document.activeElement;
    backdrop.hidden = false;
    dialog.focus();
    saveButton.disabled = true;
    status.textContent = translate('Loading profile...');
    status.dataset.state = '';

    request(`${API}?action=profile`)
      .then(data => {
        csrfToken = data.csrf_token;
        currentProfile = data.profile;
        nameInput.value = currentProfile.full_name;
        phoneInput.value = currentProfile.phone_number;
        photoField.hidden = !currentProfile.can_upload_photo;
        setPhotoPreview(currentProfile.can_upload_photo ? currentProfile.image_url : '');
        updateIdentity(currentProfile);
        status.textContent = '';
        saveButton.disabled = false;
        nameInput.focus();
      })
      .catch(error => {
        setStatus(error.status === 401
          ? error.message
          : error.message || 'Could not load your profile. Please try again.');
      });
  }

  function closeModal() {
    backdrop.hidden = true;
    saveButton.disabled = false;
    photoInput.value = '';
    photoSelectionInvalid = false;
    setPhotoPreview(currentProfile && currentProfile.can_upload_photo ? currentProfile.image_url : '');
    status.textContent = '';
    status.dataset.state = '';
    if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
  }

  trigger.addEventListener('click', openModal);
  closeButton.addEventListener('click', closeModal);
  cancelButton.addEventListener('click', closeModal);
  backdrop.addEventListener('click', event => {
    if (event.target === backdrop) closeModal();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !backdrop.hidden) closeModal();
  });

  photoInput.addEventListener('change', () => {
    const file = photoInput.files && photoInput.files[0];
    if (!file) {
      photoSelectionInvalid = false;
      setPhotoPreview(currentProfile && currentProfile.image_url ? currentProfile.image_url : '');
      status.textContent = '';
      return;
    }

    const extension = file.name.split('.').pop().toLowerCase();
    const allowed = {
      'image/jpeg': ['jpg', 'jpeg'],
      'image/png': ['png'],
      'image/webp': ['webp']
    };
    if (!allowed[file.type] || !allowed[file.type].includes(extension)) {
      photoInput.value = '';
      photoSelectionInvalid = true;
      setPhotoPreview(currentProfile.image_url || '');
      setStatus('The photo must be JPEG, PNG, or WebP.');
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      photoInput.value = '';
      photoSelectionInvalid = true;
      setPhotoPreview(currentProfile.image_url || '');
      setStatus('The photo must be no larger than 2 MB.');
      return;
    }

    photoSelectionInvalid = false;
    const previewUrl = URL.createObjectURL(file);
    setPhotoPreview(previewUrl, true);
    status.textContent = '';
    status.dataset.state = '';
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (!currentProfile || saveButton.disabled) return;
    if (photoSelectionInvalid) return;

    const fullName = nameInput.value.trim();
    if (Array.from(fullName).length < 2 || Array.from(fullName).length > 120
      || !/^[\p{L}\p{M}][\p{L}\p{M} .'-]*$/u.test(fullName)
    ) {
      setStatus('Please enter a valid full name (2-120 characters).');
      nameInput.focus();
      return;
    }
    if (!/^\+\d{8,15}$/.test(phoneInput.value.trim())) {
      setStatus('Please enter a valid mobile number.');
      phoneInput.focus();
      return;
    }

    saveButton.disabled = true;
    status.textContent = '';
    const body = new FormData(form);
    body.set('action', 'save');
    body.set('csrf_token', csrfToken);
    body.set('full_name', fullName);
    body.set('phone_number', phoneInput.value.trim());

    try {
      const data = await request(API, { method: 'POST', body });
      currentProfile = data.profile;
      nameInput.value = currentProfile.full_name;
      phoneInput.value = currentProfile.phone_number;
      photoInput.value = '';
      setPhotoPreview(currentProfile.can_upload_photo ? currentProfile.image_url : '');
      updateIdentity(currentProfile);
      setStatus(data.message || 'Profile saved successfully.', 'success');
    } catch (error) {
      setStatus(error.message || 'Profile could not be saved. Please try again.');
    } finally {
      saveButton.disabled = false;
    }
  });
})();
