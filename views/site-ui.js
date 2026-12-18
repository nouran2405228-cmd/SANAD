(() => {
  const lang = document.documentElement.lang === 'ar' ? 'ar' : 'en';
  const chatbotCopy = {
    en: {
      dashboard: 'Dashboard',
      patientDashboard: 'Patient Dashboard',
      backToSite: 'Back to Site',
      assistant: 'SANAD AI Assistant',
      status: 'General information',
      intro: 'Explore general information about symptoms, appointments, and prescriptions. For medical advice, contact your care team.',
      open: 'Open AI assistant',
      close: 'Close AI assistant',
      input: 'Type your message…',
      send: 'Send',
      form: 'Send a message to the SANAD AI Assistant',
      providerConsent: 'I agree to send my message and chat history to Google Gemini or Groq for processing.',
      contextConsent: 'I agree to send my message, chat history, and relevant SANAD account context to Google Gemini or Groq for processing.',
      user: 'You',
      assistantMessage: 'SANAD AI Assistant',
      loading: 'The assistant is responding…',
      error: 'The assistant could not respond. Please try again.'
    },
    ar: {
      dashboard: 'لوحة التحكم',
      patientDashboard: 'لوحة المريض',
      backToSite: 'العودة إلى الموقع',
      assistant: 'مساعد سند الذكي',
      status: 'معلومات عامة',
      intro: 'استكشف معلومات عامة عن الأعراض والمواعيد والوصفات الطبية. للحصول على المشورة الطبية، تواصل مع فريق الرعاية.',
      open: 'افتح المساعد الذكي',
      close: 'إغلاق المساعد الذكي',
      input: 'اكتب رسالتك…',
      send: 'إرسال',
      form: 'أرسل رسالة إلى مساعد سند الذكي',
      providerConsent: 'أوافق على إرسال رسالتي وسجل المحادثة إلى Google Gemini أو Groq لمعالجتهما.',
      contextConsent: 'أوافق على إرسال رسالتي وسجل المحادثة ومعلومات حساب سند ذات الصلة إلى Google Gemini أو Groq لمعالجتها.',
      user: 'أنت',
      assistantMessage: 'مساعد سند الذكي',
      loading: 'المساعد يكتب الرد…',
      error: 'تعذر على المساعد الرد. حاول مرة أخرى.'
    }
  };
  let labels = chatbotCopy[lang];
  const apiUrl = new URL('../controllers/chatbot_api.php', location.href);

  function updateBackLinks() {
    const currentLanguage = document.documentElement.lang === 'ar' ? 'ar' : 'en';
    const currentTheme = localStorage.getItem('sanad_theme') || 'light';
    const home = new URL('index.html', location.href);
    home.search = new URLSearchParams({
      lang: currentLanguage,
      theme: currentTheme,
      ...(localStorage.getItem('admin_role') ? { adminRole: localStorage.getItem('admin_role') } : {})
    }).toString();
    document.querySelectorAll('.back-to-site').forEach(link => {
      link.href = home.href;
      link.textContent = chatbotCopy[currentLanguage].backToSite;
    });
  }
  updateBackLinks();
  document.addEventListener('click', event => {
    if (event.target.closest('#themeToggle')) setTimeout(updateBackLinks, 0);
  });

  const trigger = document.createElement('button');
  trigger.className = 'ai-chat-trigger';
  trigger.type = 'button';
  trigger.setAttribute('aria-label', labels.open);
  trigger.setAttribute('aria-controls', 'aiChatDrawer');
  trigger.setAttribute('aria-expanded', 'false');
  trigger.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3 13.8 8.2 19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Z"/><path d="m19 15 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z"/></svg>';
  const backdrop = document.createElement('div');
  backdrop.className = 'ai-chat-backdrop';
  backdrop.hidden = true;
  backdrop.setAttribute('aria-hidden', 'true');
  const drawer = document.createElement('section');
  drawer.className = 'ai-chat-drawer';
  drawer.id = 'aiChatDrawer';
  drawer.setAttribute('role', 'dialog');
  drawer.setAttribute('aria-modal', 'true');
  drawer.setAttribute('aria-labelledby', 'aiChatTitle');
  drawer.setAttribute('aria-hidden', 'true');
  drawer.innerHTML = `<header class="ai-chat-header"><div><h2 id="aiChatTitle">${labels.assistant}</h2><span class="ai-chat-status">${labels.status}</span></div><button class="ai-chat-close" type="button" aria-label="${labels.close}">×</button></header><div class="ai-chat-body"><span class="ai-chat-mark" aria-hidden="true">✦</span><p>${labels.intro}</p></div>`;
  const messageFeed = document.createElement('div');
  messageFeed.className = 'ai-chat-messages';
  messageFeed.setAttribute('role', 'log');
  messageFeed.setAttribute('aria-live', 'polite');
  messageFeed.setAttribute('aria-relevant', 'additions');

  const form = document.createElement('form');
  form.className = 'ai-chat-form';
  form.setAttribute('aria-label', labels.form);
  const providerConsentLabel = document.createElement('label');
  providerConsentLabel.className = 'ai-chat-consent';
  const providerConsent = document.createElement('input');
  providerConsent.type = 'checkbox';
  providerConsent.name = 'provider_consent';
  providerConsent.value = '1';
  const consentStorageKey = 'sanad_ai_chat_provider_consent';
  let providerConsentAccepted = sessionStorage.getItem(consentStorageKey) === '1';
  providerConsent.checked = providerConsentAccepted;
  providerConsent.addEventListener('change', () => {
    providerConsentAccepted = providerConsent.checked;
    if (providerConsent.checked) {
      sessionStorage.setItem(consentStorageKey, '1');
    } else {
      sessionStorage.removeItem(consentStorageKey);
    }
  });
  const consentText = document.createElement('span');
  providerConsentLabel.append(providerConsent, consentText);

  const composer = document.createElement('div');
  composer.className = 'ai-chat-composer';
  const messageInput = document.createElement('input');
  messageInput.className = 'ai-chat-input';
  messageInput.type = 'text';
  messageInput.name = 'message';
  messageInput.maxLength = 1000;
  messageInput.required = true;
  messageInput.autocomplete = 'off';
  messageInput.placeholder = labels.input;
  const sendButton = document.createElement('button');
  sendButton.className = 'ai-chat-send';
  sendButton.type = 'submit';
  const loading = document.createElement('p');
  loading.className = 'ai-chat-loading';
  loading.setAttribute('role', 'status');
  loading.hidden = true;
  const errorMessage = document.createElement('p');
  errorMessage.className = 'ai-chat-error';
  errorMessage.setAttribute('role', 'alert');
  errorMessage.hidden = true;
  composer.append(messageInput, sendButton);
  form.append(providerConsentLabel, composer, loading, errorMessage);
  drawer.append(messageFeed, form);
  document.body.append(trigger, backdrop, drawer);
  const disclaimer = drawer.querySelector('.ai-chat-body');
  let disclaimerDismissed = false;
  function dismissDisclaimer() {
    if (disclaimerDismissed) return;
    disclaimerDismissed = true;
    disclaimer.classList.add('is-dismissed');
    disclaimer.setAttribute('aria-hidden', 'true');
  }
  messageFeed.addEventListener('scroll', () => {
    if (messageFeed.scrollTop > 24) dismissDisclaimer();
  });

  let csrfToken = '';
  let contextConsentRequired = true;
  let initialized = false;
  let initializationPromise = null;
  function updateConsentLabel() {
    consentText.textContent = contextConsentRequired ? labels.contextConsent : labels.providerConsent;
  }
  function updateMessageLabels() {
    messageFeed.querySelectorAll('.ai-chat-message-role').forEach(roleLabel => {
      roleLabel.textContent = roleLabel.closest('.ai-chat-message').dataset.role === 'user'
        ? labels.user
        : labels.assistantMessage;
    });
  }
  function appendMessage(role, content) {
    const message = document.createElement('div');
    message.className = `ai-chat-message ai-chat-message-${role}`;
    message.dataset.role = role;
    const roleLabel = document.createElement('span');
    roleLabel.className = 'ai-chat-message-role';
    roleLabel.textContent = role === 'user' ? labels.user : labels.assistantMessage;
    const text = document.createElement('p');
    text.className = 'ai-chat-message-text';
    text.textContent = content;
    message.append(roleLabel, text);
    messageFeed.append(message);
    messageFeed.scrollTop = messageFeed.scrollHeight;
    if (role === 'user') dismissDisclaimer();
  }
  function showError(message) {
    errorMessage.textContent = message || labels.error;
    errorMessage.hidden = false;
  }
  async function initializeChat() {
    if (initialized) return;
    if (initializationPromise) return initializationPromise;
    initializationPromise = (async () => {
      const response = await fetch(`${apiUrl.href}?action=init`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      });

      const data = await response.json();
      if (!response.ok || !data.success || typeof data.csrf_token !== 'string') {
        throw new Error(data.message || labels.error);
      }
      csrfToken = data.csrf_token;
      contextConsentRequired = data.context_consent_required === true;
      updateConsentLabel();
      if (Array.isArray(data.history)) {
        data.history.forEach(turn => {
          if (turn && (turn.role === 'user' || turn.role === 'assistant') && typeof turn.content === 'string') {
            appendMessage(turn.role, turn.content);
          }
        });
      }
      initialized = true;
    })();
    try {
      await initializationPromise;
    } finally {
      initializationPromise = null;
    }
  }

  messageInput.placeholder = labels.input;
  sendButton.textContent = labels.send;
  loading.textContent = labels.loading;
  updateConsentLabel();

  form.addEventListener('submit', async event => {
    event.preventDefault();
    errorMessage.hidden = true;
    const message = messageInput.value.trim();
    if (!providerConsent.checked && sessionStorage.getItem(consentStorageKey) === '1') {
      providerConsentAccepted = true;
      providerConsent.checked = true;
    }
    if (providerConsent.checked) {
      providerConsentAccepted = true;
      sessionStorage.setItem(consentStorageKey, '1');
    }
    if (!message || !providerConsentAccepted) {
      showError(!providerConsentAccepted ? consentText.textContent : labels.error);
      return;
    }
    sendButton.disabled = true;
    messageInput.disabled = true;
    loading.hidden = false;
    try {
      await initializeChat();
      const body = new URLSearchParams({
        action: 'message',
        csrf_token: csrfToken,
        message,
        provider_consent: providerConsentAccepted ? '1' : '0'
      });
      const response = await fetch(apiUrl.href, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
        },
        body
      });
      const data = await response.json();
      if (!response.ok || !data.success || typeof data.reply !== 'string') {
        throw new Error(data.message || labels.error);
      }
      appendMessage('user', message);
      appendMessage('assistant', data.reply);
      messageInput.value = '';
    } catch (error) {
      showError(error instanceof Error ? error.message : labels.error);
    } finally {
      loading.hidden = true;
      sendButton.disabled = false;
      messageInput.disabled = false;
      messageInput.focus();
    }
  });

  function updateChatLanguage(event) {
    labels = chatbotCopy[event.detail.language];
    trigger.setAttribute('aria-label', labels.open);
    drawer.querySelector('#aiChatTitle').textContent = labels.assistant;
    drawer.querySelector('.ai-chat-status').textContent = labels.status;
    drawer.querySelector('.ai-chat-body p').textContent = labels.intro;
    closeButton.setAttribute('aria-label', labels.close);
    form.setAttribute('aria-label', labels.form);
    messageInput.placeholder = labels.input;
    sendButton.textContent = labels.send;
    loading.textContent = labels.loading;
    if (errorMessage.hidden) errorMessage.textContent = labels.error;
    updateConsentLabel();
    updateMessageLabels();
    updateBackLinks();
  }

  const closeButton = drawer.querySelector('.ai-chat-close');
  window.addEventListener('sanadlanguagechange', updateChatLanguage);
  let previousFocus = null;
  function setDrawerOpen(open) {
    drawer.classList.toggle('is-open', open);
    backdrop.classList.toggle('is-visible', open);
    backdrop.hidden = !open;
    drawer.setAttribute('aria-hidden', String(!open));
    trigger.setAttribute('aria-expanded', String(open));
    document.body.classList.toggle('ai-chat-open', open);
    if (open) {
      previousFocus = document.activeElement;
      closeButton.focus();
      initializeChat().catch(error => showError(error instanceof Error ? error.message : labels.error));
      return;
    }
    if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
  }
  trigger.addEventListener('click', () => setDrawerOpen(true));
  closeButton.addEventListener('click', () => setDrawerOpen(false));
  backdrop.addEventListener('click', () => setDrawerOpen(false));
  document.addEventListener('keydown', event => {
    if (!drawer.classList.contains('is-open')) return;
    if (event.key === 'Escape') {
      setDrawerOpen(false);
    } else if (event.key === 'Tab') {
      const focusable = [closeButton, providerConsent, messageInput, sendButton].filter(element =>
        !element.disabled && !element.hidden
      );
      const currentIndex = focusable.indexOf(document.activeElement);
      event.preventDefault();
      const nextIndex = event.shiftKey
        ? (currentIndex <= 0 ? focusable.length - 1 : currentIndex - 1)
        : (currentIndex < 0 || currentIndex === focusable.length - 1 ? 0 : currentIndex + 1);
      focusable[nextIndex].focus();
    }
  });
})();
