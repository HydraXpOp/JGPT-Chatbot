(() => {
  'use strict';

  const STORAGE_KEY = 'jgpt-theme';
  const root = document.documentElement;
  const media = typeof window.matchMedia === 'function'
    ? window.matchMedia('(prefers-color-scheme: dark)')
    : null;

  function readSavedTheme() {
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      return saved === 'dark' || saved === 'light' ? saved : null;
    } catch (error) {
      return null;
    }
  }

  function currentTheme() {
    return root.dataset.theme === 'dark' ? 'dark' : 'light';
  }

  function paint(theme) {
    const normalized = theme === 'dark' ? 'dark' : 'light';
    root.dataset.theme = normalized;
    root.style.colorScheme = normalized;

    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.setAttribute('content', normalized === 'dark' ? '#101922' : '#FFF8F9');

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.textContent = normalized === 'dark' ? '☼' : '☾';
      button.setAttribute('aria-label', normalized === 'dark' ? 'فعال‌کردن تم روشن' : 'فعال‌کردن تم تاریک');
      button.setAttribute('title', normalized === 'dark' ? 'تم روشن' : 'تم تاریک');
      button.setAttribute('aria-pressed', normalized === 'dark' ? 'true' : 'false');
    });
  }

  function setTheme(theme, persist = true) {
    const normalized = theme === 'dark' ? 'dark' : 'light';
    if (persist) {
      try { localStorage.setItem(STORAGE_KEY, normalized); } catch (error) { /* Storage can be disabled. */ }
    }
    paint(normalized);
    return normalized;
  }

  function toggleTheme() {
    return setTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
  }

  // Apply the saved preference before the page body is painted. Fall back to the OS preference.
  const saved = readSavedTheme();
  paint(saved || (media && media.matches ? 'dark' : 'light'));
  document.addEventListener('DOMContentLoaded', () => paint(currentTheme()), { once: true });

  if (media) {
    const onSystemThemeChange = (event) => {
      if (!readSavedTheme()) paint(event.matches ? 'dark' : 'light');
    };
    if (typeof media.addEventListener === 'function') media.addEventListener('change', onSystemThemeChange);
    else if (typeof media.addListener === 'function') media.addListener(onSystemThemeChange);
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-toggle]');
    if (button) {
      event.preventDefault();
      toggleTheme();
    }
  });

  window.JGPTTheme = Object.freeze({
    get: currentTheme,
    set: (theme) => setTheme(theme, true),
    toggle: toggleTheme,
  });
})();
