const root = document.documentElement;
function theme() {
  const dark =
    root.dataset.theme === 'dark' ||
    (root.dataset.theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
  root.dataset.bsTheme = dark ? 'dark' : 'light';
}
theme();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', theme);
const menuButton = document.querySelector('[data-menu]');
const mobileLayout = matchMedia('(max-width: 900px)');
const sidebar = document.getElementById('sidebar');
const sidebarNav = sidebar?.querySelector('.sidebar-nav');
const sidebarKey = `attendance.sidebar.${sidebar?.dataset.sidebarUser}`;
function readMenuPreference(key) {
  try {
    return localStorage.getItem(`${sidebarKey}.${key}`);
  } catch {
    return null;
  }
}
function saveMenuPreference(key, value) {
  try {
    localStorage.setItem(`${sidebarKey}.${key}`, value);
  } catch {
    // The current menu still works when browser storage is disabled.
  }
}
function scrollKey() {
  const layout = mobileLayout.matches ? 'mobile' : document.body.classList.contains('nav-collapsed') ? 'compact' : 'wide';
  return `${sidebarKey}.scroll.${layout}`;
}
function rememberSidebarScroll() {
  if (!sidebarNav?.getClientRects().length) return;
  try {
    sessionStorage.setItem(scrollKey(), String(sidebarNav.scrollTop));
  } catch {
    // Navigation still works when browser storage is disabled.
  }
}
function restoreSidebarScroll() {
  if (!sidebarNav?.getClientRects().length) return;
  try {
    sidebarNav.scrollTop = Number(sessionStorage.getItem(scrollKey())) || 0;
  } catch {
    // Keep the browser's current position when storage is disabled.
  }
  const current = sidebarNav.querySelector('[aria-current="page"]');
  if (!current?.getClientRects().length) return;
  const viewport = sidebarNav.getBoundingClientRect();
  const item = current.getBoundingClientRect();
  if (item.top < viewport.top) sidebarNav.scrollTop += item.top - viewport.top;
  if (item.bottom > viewport.bottom) sidebarNav.scrollTop += item.bottom - viewport.bottom;
}
function restoreMenu() {
  document.body.classList.toggle('nav-collapsed', readMenuPreference('compact') === 'true');
  document.body.classList.toggle('nav-open', readMenuPreference('mobileOpen') === 'true');
  for (const group of sidebar.querySelectorAll('[data-menu-group]')) {
    const key = group.dataset.menuGroup;
    group.open = group.hasAttribute('data-active-group') || readMenuPreference(key) === 'true';
    if (group.open) saveMenuPreference(key, 'true');
  }
  reflectMenu();
  restoreSidebarScroll();
}
if (sidebar) {
  restoreMenu();
  sidebarNav.addEventListener('toggle', (event) => {
    const group = event.target;
    if (group.dataset.menuGroup) saveMenuPreference(group.dataset.menuGroup, String(group.open));
  }, true);
  window.addEventListener('pagehide', () => {
    rememberSidebarScroll();
    for (const group of sidebar.querySelectorAll('[data-menu-group]')) {
      saveMenuPreference(group.dataset.menuGroup, String(group.open));
    }
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) restoreMenu();
  });
  mobileLayout.addEventListener('change', restoreMenu);
}
function reflectMenu() {
  const visible = mobileLayout.matches
    ? document.body.classList.contains('nav-open')
    : !document.body.classList.contains('nav-collapsed');
  menuButton?.setAttribute('aria-expanded', String(visible));
}
menuButton?.addEventListener('click', () => {
  rememberSidebarScroll();
  document.body.classList.toggle(mobileLayout.matches ? 'nav-open' : 'nav-collapsed');
  if (mobileLayout.matches) {
    saveMenuPreference('mobileOpen', String(document.body.classList.contains('nav-open')));
  } else {
    saveMenuPreference('compact', String(document.body.classList.contains('nav-collapsed')));
  }
  restoreSidebarScroll();
  reflectMenu();
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && mobileLayout.matches && document.body.classList.contains('nav-open')) {
    menuButton?.click();
    menuButton?.focus();
  }
});
document.querySelector('[data-show-password]')?.addEventListener('change', (e) => {
  e.target.form.elements.password.type = e.target.checked ? 'text' : 'password';
});
document.addEventListener('click', (e) => {
  const button = e.target.closest('[data-confirm]');
  if (button && !confirm(button.dataset.confirm)) e.preventDefault();
});
document.addEventListener('submit', (e) => {
  if (!e.defaultPrevented) e.target.setAttribute('aria-busy', 'true');
});
document.addEventListener('keydown', (event) => {
  if (event.defaultPrevented || event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
  const input = event.target;
  if (!(input instanceof HTMLInputElement) || input.type !== 'search') return;
  const form = input.form;
  if (!form || form.method !== 'get') return;
  const searchButton = form.querySelector('button[type="submit"]:enabled');
  if (!searchButton) return;
  event.preventDefault();
  if (form.getAttribute('aria-busy') !== 'true') form.requestSubmit(searchButton);
});
setTimeout(() => document.querySelector('.toastmsg')?.remove(), 5000);
for (const dateField of document.querySelectorAll('form.tools input[type="date"]')) {
  const range = dateField.form.elements.namedItem('range');
  if (range) dateField.addEventListener('change', () => { range.value = 'custom'; });
}
const attendanceSearch = document.querySelector('[data-attendance-search]');
const attendanceResults = document.getElementById('attendance-search-results');
if (attendanceSearch && attendanceResults) {
  const input = attendanceSearch.elements.assignment_search;
  let timer;
  let pending;
  input.addEventListener('input', (event) => {
    clearTimeout(timer);
    pending?.abort();
    if (event.isComposing) return;
    timer = setTimeout(async () => {
      const request = new AbortController();
      pending = request;
      const url = new URL(window.location.href);
      url.search = new URLSearchParams(new FormData(attendanceSearch)).toString();
      try {
        const response = await fetch(url, { signal: request.signal });
        if (!response.ok) return;
        const html = await response.text();
        if (request.signal.aborted) return;
        const results = new DOMParser().parseFromString(html, 'text/html').getElementById(attendanceResults.id);
        if (results) attendanceResults.replaceChildren(...results.childNodes);
      } catch {
        // The search button remains available if the live request fails.
      }
    }, 200);
  });
}
const attendanceRoster = document.querySelector('[data-quick-attendance]');
if (attendanceRoster) {
  const feedback = document.querySelector('[data-attendance-feedback]');
  let saving = false;
  for (const radio of attendanceRoster.querySelectorAll('.status-picker input')) {
    radio.dataset.saved = String(radio.checked);
  }
  attendanceRoster.addEventListener('submit', event => {
    if (saving) event.preventDefault();
  });
  attendanceRoster.addEventListener('change', async event => {
    const radio = event.target;
    const picker = radio.closest('.status-picker');
    if (!picker || saving) return;
    const fields = attendanceRoster.elements;
    if (fields.reason && !fields.reason.value.trim()) {
      feedback.textContent = attendanceRoster.dataset.reasonRequired;
      fields.reason.reportValidity();
      fields.reason.focus();
      return;
    }
    const id = picker.dataset.attendanceId;
    const data = new FormData();
    for (const key of ['csrf', 'lesson_id', 'version', 'reason']) {
      if (fields[key]) data.set(key, fields[key].value);
    }
    data.set('action', 'quick_attendance');
    data.set('attendance_id', id);
    data.set('chosen_status', radio.value);
    data.set('row_comment', fields.namedItem('comment[' + id + ']').value);
    saving = true;
    const controls = [...attendanceRoster.querySelectorAll('button, .status-picker input')];
    controls.forEach(control => control.disabled = true);
    try {
      const response = await fetch(location.href, { method: 'POST', body: data });
      if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('Save failed');
      }
      const result = await response.json();
      if (!response.ok) {
        feedback.textContent = result.message;
        picker.querySelectorAll('input').forEach(input => input.checked = input.dataset.saved === 'true');
        return;
      }
      fields.version.value = result.version;
      picker.querySelectorAll('input').forEach(input => input.dataset.saved = String(input.checked));
      feedback.textContent = result.message;
    } catch {
      picker.querySelectorAll('input').forEach(input => input.checked = input.dataset.saved === 'true');
      feedback.textContent = attendanceRoster.dataset.saveError;
    } finally {
      saving = false;
      controls.forEach(control => control.disabled = false);
    }
  });
}
const historyForm = document.querySelector('.history-filters');
const historyResults = document.getElementById('history-results');
if (historyForm && historyResults) {
  let debounce;
  let pending;
  function searchUrl() {
    const url = new URL(location.href);
    url.search = new URLSearchParams(new FormData(historyForm)).toString();
    url.hash = 'lesson-history';
    return url;
  }
  async function updateHistory(url, scroll = false) {
    clearTimeout(debounce);
    pending?.abort();
    const request = new AbortController();
    pending = request;
    historyResults.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, { signal: request.signal });
      const html = await response.text();
      if (request.signal.aborted) return;
      const results = new DOMParser().parseFromString(html, 'text/html').getElementById(historyResults.id);
      if (!response.ok || !results) {
        location.assign(response.url);
        return;
      }
      historyResults.replaceChildren(...results.childNodes);
      history.replaceState(history.state, '', url);
      if (scroll) historyResults.scrollIntoView({ block: 'start' });
    } catch (error) {
      if (!request.signal.aborted) location.assign(url);
    } finally {
      if (pending === request) historyResults.removeAttribute('aria-busy');
    }
  }
  historyForm.addEventListener('input', (event) => {
    clearTimeout(debounce);
    pending?.abort();
    if (event.isComposing || !historyForm.checkValidity()) return;
    debounce = setTimeout(() => updateHistory(searchUrl()), 300);
  });
  historyForm.addEventListener('submit', (event) => {
    event.preventDefault();
    updateHistory(searchUrl());
  });
  historyForm.querySelector('.history-clear').addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    for (const field of historyForm.querySelectorAll('input:not([type="hidden"]),select')) {
      field.value = field.tagName === 'SELECT' ? '0' : '';
    }
    updateHistory(event.currentTarget.href);
    historyForm.elements.history_search.focus();
  });
  historyResults.addEventListener('click', (event) => {
    const link = event.target.closest('.tools a');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    updateHistory(link.href + '#lesson-history', true);
  });
}
for (const canvas of document.querySelectorAll('[data-chart]')) {
  const data = JSON.parse(canvas.dataset.chart);
  const colors = ['#2563eb', '#dd574b', '#df9d24', '#42a190', '#8c74c6', '#8995a9'];
  new Chart(canvas, {
    type: canvas.dataset.kind,
    data: {
      labels: Object.keys(data),
      datasets: [
        {
          data: Object.values(data),
          backgroundColor: canvas.dataset.kind === 'doughnut' ? colors : colors[0],
          borderColor: canvas.dataset.kind === 'line' ? colors[0] : undefined,
          tension: 0.25,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      ...(canvas.closest('.dashboard') && canvas.dataset.kind !== 'doughnut' && {
        scales: {
          x: { ticks: { color: () => getComputedStyle(canvas).color } },
          y: { ticks: { color: () => getComputedStyle(canvas).color } },
        },
      }),
    },
  });
}
if (document.querySelector('.dashboard')) {
  let refreshing = false;
  async function refreshDashboard() {
    if (refreshing || document.hidden || document.activeElement?.closest('.dashboard form, .dashboard .cards')) return;
    refreshing = true;
    try {
      const response = await fetch(location.href, { cache: 'no-store' });
      if (!response.ok || response.redirected) return;
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      for (const selector of ['.dashboard .cards', '[data-dashboard-periods]']) {
        const current = document.querySelector(selector);
        const latest = page.querySelector(selector);
        if (current && latest && current.innerHTML !== latest.innerHTML && !current.contains(document.activeElement)) {
          current.replaceChildren(...latest.childNodes);
        }
      }
      const canvases = page.querySelectorAll('.dashboard [data-chart]');
      document.querySelectorAll('.dashboard [data-chart]').forEach((canvas, index) => {
        const latest = canvases[index];
        const graph = Chart.getChart(canvas);
        if (!latest || !graph || latest.dataset.chart === canvas.dataset.chart) return;
        const data = JSON.parse(latest.dataset.chart);
        canvas.dataset.chart = latest.dataset.chart;
        canvas.setAttribute('aria-label', latest.getAttribute('aria-label'));
        graph.data.labels = Object.keys(data);
        graph.data.datasets[0].data = Object.values(data);
        graph.update();
        if (canvas.dataset.kind === 'doughnut') {
          const chips = canvas.closest('.dashboard-chart')?.querySelectorAll('.chip');
          const newChips = latest.closest('.dashboard-chart')?.querySelectorAll('.chip');
          chips?.forEach((chip, i) => { if (newChips?.[i]) chip.textContent = newChips[i].textContent; });
        }
      });
    } catch {
      // Keep the currently displayed statistics on transient connection errors.
    } finally {
      refreshing = false;
    }
  }
  document.addEventListener('visibilitychange', refreshDashboard);
  setInterval(refreshDashboard, 30000);
}
