(() => {
  'use strict';

  const $ = (selector) => document.querySelector(selector);
  const elements = {
    conversationList: $('#conversationList'),
    messages: $('#messages'),
    welcome: $('#welcomeScreen'),
    welcomeOrb: $('#welcomeOrb'),
    chatScroll: $('#chatScroll'),
    form: $('#chatForm'),
    input: $('#messageInput'),
    send: $('#sendButton'),
    status: $('#connectionStatus'),
    counter: $('#charCounter'),
    sidebar: $('#sidebar'),
    backdrop: $('#mobileBackdrop'),
    quotaText: $('#quotaText'),
    quotaFill: $('#quotaFill'),
  };

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const state = {
    conversationId: null,
    conversations: [],
    sending: false,
    remaining: 10,
    limit: 10,
    viewToken: 0, // Bumped whenever the visible conversation changes.
    api: { connected: false, label: '' },
    serviceAvailable: true,
  };
  const maxChars = elements.input.maxLength > 0 ? elements.input.maxLength : 1600;

  const persianNumber = (number) => new Intl.NumberFormat('fa-IR').format(number);
  const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);

  function renderInline(text) {
    // Inline code is set aside first so emphasis rules never rewrite its contents.
    const codes = [];
    const stripped = text.replace(/\u0000/g, '')
      .replace(/`([^`\n]+)`/g, (match, code) => `\u0000${codes.push(code) - 1}\u0000`);
    // No regex lookbehind: it is a syntax error on iOS Safari below 16.4.
    return escapeHtml(stripped)
      .replace(/\*\*(?=\S)(.*?\S)\*\*/g, '<strong>$1</strong>')
      .replace(/(^|[^*])\*(?=[^\s*])([^*\n]*?[^\s*])\*(?!\*)/g, '$1<em>$2</em>')
      .replace(/\u0000(\d+)\u0000/g, (match, i) => `<code class="inline-code">${escapeHtml(codes[i])}</code>`);
  }

  function renderText(lines) {
    const parts = [];
    let textLines = [];
    let listItems = [];
    const flushText = () => {
      while (textLines.length && !textLines[0].trim()) textLines.shift();
      while (textLines.length && !textLines[textLines.length - 1].trim()) textLines.pop();
      if (textLines.length) parts.push(textLines.join('<br>'));
      textLines = [];
    };
    const flushList = () => {
      if (listItems.length) parts.push(`<ul>${listItems.join('')}</ul>`);
      listItems = [];
    };

    lines.forEach((line) => {
      let match = line.match(/^(?:- |\* )(.+)$/);
      if (match) {
        flushText();
        listItems.push(`<li>${renderInline(match[1])}</li>`);
        return;
      }
      flushList();
      if ((match = line.match(/^(#{1,3}) (.+)$/))) {
        flushText();
        parts.push(`<h${match[1].length}>${renderInline(match[2])}</h${match[1].length}>`);
      } else if ((match = line.match(/^> (.+)$/))) {
        flushText();
        parts.push(`<blockquote>${renderInline(match[1])}</blockquote>`);
      } else {
        textLines.push(renderInline(line));
      }
    });
    flushText();
    flushList();
    return parts.length ? `<div class="markdown-text">${parts.join('')}</div>` : '';
  }

  function renderCode(language, lines) {
    return `<pre class="code-block"><div class="code-header"><span>${escapeHtml(language || 'code')}</span><button type="button" class="copy-code">کپی کد</button></div><code>${escapeHtml(lines.join('\n'))}</code></pre>`;
  }

  function markdownToHtml(markdown) {
    const lines = String(markdown ?? '').replace(/\r\n?/g, '\n').split('\n');
    let html = '';
    let plain = [];
    let code = null; // Open fence: still rendered as code while streaming or if the answer is cut off.

    lines.forEach((line) => {
      if (code) {
        if (/^[ \t]*```[ \t]*$/.test(line)) {
          html += renderCode(code.language, code.lines);
          code = null;
        } else {
          let cut = 0;
          while (cut < code.indent && (line[cut] === ' ' || line[cut] === '\t')) cut += 1;
          code.lines.push(line.slice(cut));
        }
        return;
      }
      const fence = line.match(/^([ \t]*)```([^`]*)$/);
      if (fence) {
        html += renderText(plain);
        plain = [];
        code = { indent: fence[1].length, language: fence[2].trim().split(/\s+/)[0], lines: [] };
        return;
      }
      plain.push(line);
    });

    html += code ? renderCode(code.language, code.lines) : renderText(plain);
    return html || '<span class="empty-response"></span>';
  }

  // While an answer streams, only follow it if the reader has not scrolled up.
  function isNearBottom() {
    const box = elements.chatScroll;
    return box.scrollHeight - box.scrollTop - box.clientHeight < 80;
  }

  function scrollToBottom() {
    requestAnimationFrame(() => {
      elements.chatScroll.scrollTop = elements.chatScroll.scrollHeight;
    });
  }

  function showWelcome() {
    elements.welcome.hidden = false;
    elements.messages.hidden = true;
    elements.messages.replaceChildren();
    if (elements.welcomeOrb) elements.welcomeOrb.dataset.state = 'idle';
  }

  function showMessages() {
    elements.welcome.hidden = true;
    elements.messages.hidden = false;
  }

  function addMessage(role, content, options = {}) {
    showMessages();
    const wrapper = document.createElement('article');
    wrapper.className = `message message-${role}`;
    const avatar = document.createElement('div');
    avatar.className = `message-avatar ${role === 'assistant' ? 'assistant-avatar' : 'user-avatar'}`;
    avatar.textContent = role === 'assistant' ? 'J' : 'ش';
    const body = document.createElement('div');
    body.className = 'message-body';
    const heading = document.createElement('div');
    heading.className = 'message-heading';
    heading.textContent = role === 'assistant' ? 'JGPT' : 'شما';
    const contentElement = document.createElement('div');
    contentElement.className = 'message-content';
    contentElement.innerHTML = options.typing
      ? '<div class="typing-indicator" aria-label="در حال نوشتن"><span></span><span></span><span></span></div>'
      : markdownToHtml(content);
    body.append(heading, contentElement);
    wrapper.append(avatar, body);
    elements.messages.append(wrapper);
    scrollToBottom();
    return { wrapper, contentElement };
  }

  function renderConversationMessages(messages) {
    elements.messages.replaceChildren();
    if (!Array.isArray(messages) || messages.length === 0) {
      showWelcome();
      return;
    }
    showMessages();
    messages.forEach((message) => {
      if (message && ['user', 'assistant'].includes(message.role)) {
        addMessage(message.role, message.content || '');
      }
    });
    scrollToBottom();
  }

  function setSidebar(open) {
    document.body.classList.toggle('sidebar-open', open);
    $('#mobileMenuButton').setAttribute('aria-expanded', String(open));
  }

  function closeMobileSidebar() {
    setSidebar(false);
  }

  function showToast(message) {
    const old = document.querySelector('.toast-message');
    if (old) old.remove();
    const toast = document.createElement('div');
    toast.className = 'toast-message';
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    document.body.append(toast);
    window.setTimeout(() => toast.remove(), 3500);
  }

  function httpError(status, data) {
    // The login session has expired: go back to the sign-in page.
    if (status === 401) window.location.assign('auth.php?mode=login');
    const error = new Error(data.error || `خطای سرور (${status})`);
    error.status = status;
    return error;
  }

  async function fetchJson(url, options = {}) {
    const response = await fetch(url, { cache: 'no-store', ...options });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw httpError(response.status, data);
    return data;
  }

  async function refreshConversations() {
    try {
      const data = await fetchJson('api/conversations.php');
      const list = Array.isArray(data.conversations) ? data.conversations : [];
      state.conversations = list.map((item) => ({
        id: String(item.id || ''),
        title: String(item.title || 'گفتگوی جدید'),
        updatedAt: Number(item.updatedAt || 0),
        messageCount: Number(item.messageCount || 0),
      })).filter((item) => /^[a-f0-9]{32}$/.test(item.id));
      renderConversations();
    } catch (error) {
      showToast(error.message || 'دریافت تاریخچه ممکن نشد.');
      const placeholder = elements.conversationList.querySelector('.history-empty');
      if (placeholder) placeholder.textContent = 'دریافت تاریخچه ممکن نشد.';
    }
  }

  function upsertConversationInList(id, title) {
    const normalizedId = String(id || '');
    if (!/^[a-f0-9]{32}$/.test(normalizedId)) return;
    const existingIndex = state.conversations.findIndex((item) => item.id === normalizedId);
    const nextTitle = String(title || 'گفتگوی جدید');
    if (existingIndex >= 0) {
      const current = state.conversations[existingIndex];
      state.conversations.splice(existingIndex, 1);
      state.conversations.unshift({
        ...current,
        id: normalizedId,
        title: current.title || nextTitle,
        updatedAt: Math.floor(Date.now() / 1000),
      });
    } else {
      state.conversations.unshift({
        id: normalizedId,
        title: nextTitle,
        updatedAt: Math.floor(Date.now() / 1000),
        messageCount: 1,
      });
    }
    renderConversations();
  }

  function renderConversations() {
    elements.conversationList.replaceChildren();
    if (state.conversations.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'history-empty';
      empty.textContent = 'هنوز گفتگویی ذخیره نشده است.';
      elements.conversationList.append(empty);
      return;
    }

    state.conversations.forEach((conversation, index) => {
      const item = document.createElement('div');
      item.className = `history-item${conversation.id === state.conversationId ? ' active' : ''}`;
      item.dataset.conversationId = conversation.id;
      item.style.setProperty('--stagger-index', String(Math.min(index, 12)));

      const openButton = document.createElement('button');
      openButton.className = 'history-open';
      openButton.type = 'button';
      openButton.title = conversation.title || 'گفتگوی جدید';
      const icon = document.createElement('span');
      icon.className = 'history-chat-icon';
      icon.textContent = '◌';
      const title = document.createElement('span');
      title.className = 'history-title';
      title.textContent = conversation.title || 'گفتگوی جدید';
      openButton.append(icon, title);
      openButton.addEventListener('click', () => {
        if (conversation.id === state.conversationId && !elements.welcome.hidden) return;
        loadConversation(conversation.id);
      });

      const deleteButton = document.createElement('button');
      deleteButton.className = 'history-delete';
      deleteButton.type = 'button';
      deleteButton.title = 'حذف گفتگو';
      deleteButton.setAttribute('aria-label', 'حذف گفتگو');
      deleteButton.textContent = '×';
      deleteButton.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        deleteConversation(conversation.id);
      });
      item.append(openButton, deleteButton);
      elements.conversationList.append(item);
    });
  }

  async function loadConversation(id) {
    if (state.sending) return;
    const normalizedId = String(id || '');
    if (!/^[a-f0-9]{32}$/.test(normalizedId)) {
      showToast('شناسه گفتگو معتبر نیست.');
      return;
    }
    if (state.conversationId === normalizedId && !elements.messages.hidden) {
      closeMobileSidebar();
      return;
    }
    const token = ++state.viewToken;
    try {
      const data = await fetchJson('api/conversations.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify({ action: 'read', id: normalizedId }),
      });
      if (token !== state.viewToken) return; // A newer click or message replaced this request.
      const conversation = data.conversation || {};
      state.conversationId = String(conversation.id || normalizedId);
      renderConversationMessages(Array.isArray(conversation.messages) ? conversation.messages : []);
      renderConversations();
      closeMobileSidebar();
    } catch (error) {
      if (token !== state.viewToken) return;
      if (error.status === 404) {
        state.conversations = state.conversations.filter((item) => item.id !== normalizedId);
        if (state.conversationId === normalizedId) {
          state.conversationId = null;
          showWelcome();
        }
        renderConversations();
      }
      showToast(error.message || 'بازکردن گفتگو انجام نشد.');
    }
  }

  async function deleteConversation(id) {
    if (state.sending) return;
    const normalizedId = String(id || '');
    const conversation = state.conversations.find((item) => item.id === normalizedId);
    if (!conversation) return;
    const label = conversation.title || 'گفتگوی جدید';
    if (!window.confirm(`گفتگوی «${label}» حذف شود؟\nاین کار قابل بازگشت نیست.`)) return;

    // Optimistic UI: remove from list immediately, restore on failure.
    const previousList = state.conversations.slice();
    const wasActive = state.conversationId === normalizedId;
    state.conversations = state.conversations.filter((item) => item.id !== normalizedId);
    if (wasActive) {
      state.viewToken += 1;
      state.conversationId = null;
      showWelcome();
    }
    const token = state.viewToken;
    renderConversations();

    try {
      await fetchJson('api/conversations.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify({ action: 'delete', id: normalizedId }),
      });
      showToast('گفتگو حذف شد.');
    } catch (error) {
      state.conversations = previousList;
      renderConversations();
      showToast(error.message || 'حذف گفتگو انجام نشد.');
      // Bring the messages back too, unless the user has moved on.
      if (wasActive && token === state.viewToken && !state.sending) loadConversation(normalizedId);
    }
  }

  function setConnectionStatus(connected, label) {
    elements.status.classList.toggle('connected', connected);
    elements.status.classList.toggle('disconnected', !connected);
    const statusText = elements.status.querySelector('span:last-child');
    if (statusText) statusText.textContent = label;
  }

  function renderStatus() {
    if (!state.serviceAvailable) setConnectionStatus(false, 'ظرفیت امروز سایت تکمیل است');
    else if (state.api.label) setConnectionStatus(state.api.connected, state.api.label);
  }

  async function checkApi() {
    try {
      const data = await fetchJson('api/models.php');
      state.api = { connected: Boolean(data.configured), label: data.label || 'وضعیت نامشخص' };
    } catch (error) {
      state.api = { connected: false, label: 'تنظیمات در دسترس نیست' };
    }
    renderStatus();
  }

  async function refreshUsage() {
    try {
      const data = await fetchJson('api/usage.php');
      state.remaining = Number(data.remaining ?? 0);
      state.limit = Number(data.limit ?? 10);
      elements.quotaText.textContent = `${persianNumber(state.remaining)} از ${persianNumber(state.limit)}`;
      const used = Math.max(0, state.limit - state.remaining);
      elements.quotaFill.style.width = `${Math.max(0, Math.min(100, (used / Math.max(1, state.limit)) * 100))}%`;
      if (!state.sending) elements.send.disabled = state.remaining <= 0;
      state.serviceAvailable = data.serviceAvailable !== false;
      renderStatus();
    } catch (error) {
      console.warn('JGPT usage status unavailable:', error.message);
    }
  }

  function updateCounter() {
    elements.counter.textContent = `${persianNumber(elements.input.value.length)} / ${persianNumber(maxChars).replace(/٬/g, '')}`;
    elements.input.style.height = 'auto';
    elements.input.style.height = `${Math.min(elements.input.scrollHeight, 180)}px`;
  }

  function parseSseBlock(block, handler) {
    let eventName = 'message';
    const dataLines = [];
    block.split(/\r?\n/).forEach((line) => {
      if (line.startsWith('event:')) eventName = line.slice(6).trim();
      else if (line.startsWith('data:')) dataLines.push(line.slice(5).trim());
    });
    if (!dataLines.length) return;
    try {
      handler(eventName, JSON.parse(dataLines.join('\n')));
    } catch (error) {
      console.warn('Invalid JGPT stream event:', error);
    }
  }

  async function sendMessage(text) {
    if (state.sending || !text.trim()) return;
    if (state.remaining <= 0) {
      showToast('سهمیه روزانه حساب شما تمام شده است.');
      return;
    }

    state.sending = true;
    state.viewToken += 1;
    document.body.classList.add('is-sending');
    elements.send.disabled = true;
    elements.input.disabled = true;
    addMessage('user', text);
    const assistant = addMessage('assistant', '', { typing: true });
    let answer = '';
    let receivedError = '';
    let outputLimitReached = false;

    try {
      const response = await fetch('api/chat.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'text/event-stream, application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({
          conversationId: state.conversationId || '',
          message: text,
        }),
      });

      if (!response.ok) {
        const errorData = await response.json().catch(() => ({}));
        // Refused before it was stored: give the text back so it is not lost.
        elements.input.value = text;
        updateCounter();
        throw httpError(response.status, errorData);
      }
      if (!response.body) throw new Error('مرورگر امکان دریافت پاسخ زنده را ندارد.');

      const reader = response.body.getReader();
      const decoder = new TextDecoder('utf-8');
      let pending = '';
      const handleEvent = (eventName, data) => {
        if (eventName === 'meta' && data.conversationId) {
          const newId = String(data.conversationId);
          state.conversationId = newId;
          upsertConversationInList(newId, Array.from(text).slice(0, 58).join('') || 'گفتگوی جدید');
        } else if (eventName === 'token' && typeof data.text === 'string') {
          answer += data.text;
          const follow = isNearBottom();
          assistant.contentElement.innerHTML = markdownToHtml(answer);
          if (follow) scrollToBottom();
        } else if (eventName === 'done') {
          outputLimitReached = data.outputLimitReached === true;
        } else if (eventName === 'error') {
          receivedError = data.message || 'در دریافت پاسخ خطایی رخ داد.';
        }
      };

      while (true) {
        const { value, done } = await reader.read();
        if (value) pending += decoder.decode(value, { stream: true });
        if (done) pending += decoder.decode();
        const blocks = pending.split(/\r?\n\r?\n/);
        pending = blocks.pop() || '';
        blocks.forEach((block) => parseSseBlock(block, handleEvent));
        if (done) break;
      }
      if (pending.trim()) parseSseBlock(pending, handleEvent);
      if (receivedError) throw new Error(receivedError);
      if (!answer.trim()) throw new Error('مدل پاسخ متنی برنگرداند. تنظیمات Cloudflare یا وضعیت مدل را بررسی کنید.');
      if (outputLimitReached) {
        const note = document.createElement('div');
        note.className = 'response-note';
        note.textContent = 'این پاسخ به سقف طول خروجی مدل رسیده است و ممکن است ادامه مطلب جا مانده باشد. برای پاسخ بسیار طولانی، سؤال را به چند بخش تقسیم کنید.';
        assistant.contentElement.appendChild(note);
      }
    } catch (error) {
      const message = error.message || 'ارتباط با سرویس هوش مصنوعی برقرار نشد.';
      assistant.contentElement.innerHTML = `<div class="response-error"><span>!</span><div><strong>پاسخی دریافت نشد</strong><p>${escapeHtml(message)}</p></div></div>`;
      scrollToBottom();
    } finally {
      state.sending = false;
      document.body.classList.remove('is-sending');
      elements.input.disabled = false;
      elements.send.disabled = state.remaining <= 0;
      elements.input.focus();
      await Promise.all([refreshConversations(), refreshUsage()]);
    }
  }

  function startNewChat() {
    if (state.sending) return;
    state.viewToken += 1;
    state.conversationId = null;
    showWelcome();
    renderConversations();
    elements.input.value = '';
    updateCounter();
    closeMobileSidebar();
    elements.input.focus();
  }

  elements.form.addEventListener('submit', (event) => {
    event.preventDefault();
    const text = elements.input.value.trim();
    if (!text || state.sending) return;
    if (text.length > maxChars) {
      showToast(`متن پیام بیش از ${persianNumber(maxChars)} نویسه است.`);
      return;
    }
    if (state.remaining <= 0) {
      showToast('سهمیه روزانه حساب شما تمام شده است.');
      refreshUsage(); // The quota may have reset since the page loaded.
      return;
    }
    elements.input.value = '';
    updateCounter();
    sendMessage(text);
  });

  elements.input.addEventListener('input', () => {
    updateCounter();
    if (elements.welcomeOrb && !elements.welcome.hidden) elements.welcomeOrb.dataset.state = elements.input.value ? 'engaged' : 'idle';
  });
  elements.input.addEventListener('focus', () => {
    if (elements.welcomeOrb && !elements.welcome.hidden) elements.welcomeOrb.dataset.state = 'engaged';
  });
  elements.input.addEventListener('blur', () => {
    if (elements.welcomeOrb && !elements.welcome.hidden && !elements.input.value) elements.welcomeOrb.dataset.state = 'idle';
  });
  elements.input.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      elements.form.requestSubmit();
    }
  });

  elements.messages.addEventListener('click', async (event) => {
    const button = event.target.closest('.copy-code');
    if (!button) return;
    const code = button.closest('.code-block')?.querySelector('code')?.textContent || '';
    try {
      await navigator.clipboard.writeText(code);
      showToast('کد کپی شد.');
    } catch (error) {
      showToast('کپی خودکار در این مرورگر در دسترس نیست.');
    }
  });

  $('#newChatButton').addEventListener('click', startNewChat);
  $('#plansButton').addEventListener('click', () => showToast('پلن‌های JGPT به‌زودی معرفی می‌شوند؛ فعلاً همه حساب‌ها سهمیه رایگان یکسان دارند.'));
  $('#mobileMenuButton').addEventListener('click', () => setSidebar(true));
  $('#sidebarClose').addEventListener('click', closeMobileSidebar);
  elements.backdrop.addEventListener('click', closeMobileSidebar);

  document.querySelectorAll('.suggestion-card').forEach((button) => {
    button.addEventListener('click', () => {
      elements.input.value = button.dataset.prompt || '';
      updateCounter();
      elements.form.requestSubmit();
    });
  });

  document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && (event.code === 'KeyK' || event.key.toLowerCase() === 'k')) { // event.code also works on a Persian layout.
      event.preventDefault();
      startNewChat();
    }
    if (event.key === 'Escape') closeMobileSidebar();
  });

  // Close off-canvas sidebar when viewport crosses into desktop layout
  let resizeTimer = 0;
  window.addEventListener('resize', () => {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
      if (window.innerWidth > 800) closeMobileSidebar();
    }, 120);
  });

  // Refresh the quota when returning to the tab (it resets at 00:00 UTC).
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !state.sending) refreshUsage();
  });

  document.documentElement.classList.add('motion-ready');
  updateCounter();
  refreshConversations();
  checkApi();
  refreshUsage();
})();
