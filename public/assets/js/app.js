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
  const current = sidebarNav.querySelector('[aria-current="page"], [aria-current="location"]');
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
  if (event.key === 'Escape' && !document.querySelector('dialog[open], :popover-open') &&
      mobileLayout.matches && document.body.classList.contains('nav-open')) {
    menuButton?.click();
    menuButton?.focus();
  }
});
document.querySelector('[data-show-password]')?.addEventListener('change', (e) => {
  e.target.form.elements.password.type = e.target.checked ? 'text' : 'password';
});
document.addEventListener('click', event => {
  const trigger = event.target.closest('[data-confirm]');
  if (!trigger) return;
  const dialog = document.createElement('dialog');
  if (!dialog.showModal) {
    if (!confirm(trigger.dataset.confirm)) event.preventDefault();
    return;
  }
  event.preventDefault();
  dialog.className = 'confirm-dialog';
  const heading = document.createElement('h2');
  heading.textContent = root.dataset.confirmTitle || 'Үйлдлийг батлах';
  heading.id = 'confirm-dialog-title';
  dialog.setAttribute('aria-labelledby', heading.id);
  const message = document.createElement('p');
  message.textContent = trigger.dataset.confirm;
  const actions = document.createElement('form');
  actions.method = 'dialog';
  actions.className = 'dialog-actions';
  const cancel = document.createElement('button');
  cancel.value = 'cancel';
  cancel.className = 'button-secondary';
  cancel.textContent = root.dataset.cancel || 'Цуцлах';
  cancel.autofocus = true;
  const proceed = document.createElement('button');
  proceed.value = 'confirm';
  proceed.className = 'btn-danger';
  proceed.textContent = root.dataset.confirmButton || 'Батлах';
  actions.append(cancel, proceed);
  dialog.append(heading, message, actions);
  document.body.append(dialog);
  dialog.addEventListener('close', () => {
    const approved = dialog.returnValue === 'confirm';
    dialog.remove();
    if (approved && trigger.form) trigger.form.requestSubmit(trigger);
    else if (approved && trigger.href) location.assign(trigger.href);
    else trigger.focus();
  }, { once: true });
  dialog.showModal();
});
document.addEventListener('submit', (e) => {
  if (!e.defaultPrevented && e.target.method !== 'dialog') {
    if (e.target.getAttribute('aria-busy') === 'true') {
      e.preventDefault();
      return;
    }
    e.target.setAttribute('aria-busy', 'true');
    e.submitter?.classList.add('is-loading');
  }
});
window.addEventListener('pageshow', event => {
  if (event.persisted) {
    document.querySelectorAll('form[aria-busy]').forEach(form => form.removeAttribute('aria-busy'));
    document.querySelectorAll('.is-loading').forEach(button => button.classList.remove('is-loading'));
  }
});
document.addEventListener('invalid', event => {
  const field = event.target;
  if (!field.setCustomValidity || field.validity.customError) return;
  const message = field.validity.valueMissing ? root.dataset.validationRequired || 'Энэ талбарыг бөглөнө үү.'
    : field.validity.typeMismatch && field.type === 'email' ? root.dataset.validationEmail || 'Зөв и-мэйл хаяг оруулна уу.'
      : root.dataset.validationInvalid || 'Оруулсан утгаа шалгана уу.';
  field.setCustomValidity(message);
}, true);
document.addEventListener('input', event => {
  if (event.target.setCustomValidity) event.target.setCustomValidity('');
});
document.addEventListener('change', event => {
  if (event.target.setCustomValidity) event.target.setCustomValidity('');
});
document.addEventListener('keydown', (event) => {
  if (event.defaultPrevented || event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
  const input = event.target;
  if (!(input instanceof HTMLInputElement) || input.type !== 'search' || input.hasAttribute('data-select-search')) return;
  const form = input.form;
  if (!form || form.method !== 'get') return;
  const searchButton = form.querySelector('button[type="submit"]:enabled');
  if (!searchButton) return;
  event.preventDefault();
  if (form.getAttribute('aria-busy') !== 'true') form.requestSubmit(searchButton);
});
setTimeout(() => document.querySelector('.toastmsg')?.remove(), 5000);
function enhanceSelects(container = document) {
  for (const select of container.querySelectorAll('select')) {
    if (select.options.length < 12 || select.dataset.searchable || select.multiple) continue;
    const label = select.closest('label');
    if (!label) continue;
    select.dataset.searchable = 'true';
    const wrapper = document.createElement('div');
    wrapper.className = 'select-search-wrapper';
    const input = document.createElement('input');
    input.type = 'search';
    input.setAttribute('data-select-search', '');
    input.placeholder = root.dataset.selectSearch || 'Сонголтоос хайх...';
    input.setAttribute('aria-label', input.placeholder + ' ' + label.firstChild.textContent);
    label.before(wrapper);
    wrapper.append(input, label);
    const options = [...select.options];
    const originalHidden = options.map(option => option.hidden);
    input.addEventListener('input', event => {
      event.stopPropagation();
      const term = input.value.trim().toLocaleLowerCase();
      options.forEach((option,index) => {
        option.hidden = originalHidden[index] || (!option.selected && !option.textContent.toLocaleLowerCase().includes(term));
      });
    });
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        select.focus();
      }
    });
  }
}
enhanceSelects();
const editContainer = document.querySelector('.entity-editor[open], #teacher-editor');
const editParams = new URLSearchParams(location.search);
if (editContainer && (editParams.has('edit') || (editContainer.id === 'teacher-editor' && editParams.has('add')))) {
  const editorForm = editContainer.querySelector('form');
  const dialog = document.createElement('dialog');
  if (editorForm && dialog.showModal) {
    dialog.className = 'edit-dialog';
    const title = document.createElement('h2');
    title.id = 'edit-dialog-title';
    title.textContent = editContainer.querySelector('summary,h2').textContent.trim();
    dialog.setAttribute('aria-labelledby', title.id);
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'button-secondary edit-dialog-close';
    close.textContent = root.dataset.cancel || 'Цуцлах';
    close.addEventListener('click', () => dialog.close());
    dialog.append(title, editorForm, close);
    document.body.append(dialog);
    dialog.addEventListener('close', () => {
      editContainer.append(editorForm);
      if (editContainer.tagName === 'DETAILS') editContainer.open = false;
      dialog.remove();
    }, { once: true });
    dialog.showModal();
  }
}
const mobileTables = matchMedia('(max-width: 680px)');
function syncTableFocus() {
  document.querySelectorAll('thead .table-sort, thead .local-sort').forEach(control => {
    control.tabIndex = mobileTables.matches ? -1 : 0;
  });
}
mobileTables.addEventListener('change', syncTableFocus);
function enhanceTables(container = document) {
  for (const table of container.querySelectorAll('.scroll > table, .teacher-table-scroll > table')) {
    const headings = [...table.querySelectorAll('thead th')];
    const body = table.tBodies[0];
    if (!body) continue;
    for (const row of body.rows) {
      [...row.cells].forEach((cell,index) => {
        if (!cell.dataset.label && cell.colSpan === 1) cell.dataset.label = headings[index]?.textContent.trim() || '';
      });
    }
    if (table.dataset.enhanced) continue;
    table.dataset.enhanced = 'true';
    if (table.hasAttribute('data-local-table')) headings.forEach((heading,index) => {
      const sort = document.createElement('button');
      sort.type = 'button';
      sort.className = 'local-sort';
      sort.textContent = heading.textContent + ' ↕';
      heading.replaceChildren(sort);
      sort.addEventListener('click', () => {
        const direction = heading.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
        headings.forEach(item => item.removeAttribute('aria-sort'));
        heading.setAttribute('aria-sort', direction === 1 ? 'ascending' : 'descending');
        const records = [...body.rows].filter(row => row.cells.length === headings.length);
        records.sort((a,b) => direction * a.cells[index].textContent.trim().localeCompare(
          b.cells[index].textContent.trim(), document.documentElement.lang || 'mn', { numeric: true }));
        body.append(...records);
      });
    });
    const sortControls = [...table.querySelectorAll('thead .table-sort, thead .local-sort')];
    if (sortControls.length) {
      const mobileSort = document.createElement('div');
      mobileSort.className = 'mobile-table-sort';
      const label = document.createElement('label');
      label.textContent = root.dataset.sortLabel || 'Эрэмбэлэх';
      const select = document.createElement('select');
      sortControls.forEach((control,index) => {
        const option = document.createElement('option');
        option.value = String(index);
        option.textContent = control.textContent.trim();
        select.append(option);
      });
      label.append(select);
      const apply = document.createElement('button');
      apply.type = 'button';
      apply.className = 'button-secondary';
      apply.textContent = root.dataset.applyLabel || 'Хэрэглэх';
      apply.addEventListener('click', () => sortControls[Number(select.value)].click());
      mobileSort.append(label, apply);
      table.parentElement.before(mobileSort);
    }
  }
  syncTableFocus();
}
enhanceTables();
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
    attendanceResults.removeAttribute('aria-busy');
    if (event.isComposing) return;
    timer = setTimeout(async () => {
      const request = new AbortController();
      pending = request;
      attendanceResults.setAttribute('aria-busy','true');
      const url = new URL(window.location.href);
      url.search = new URLSearchParams(new FormData(attendanceSearch)).toString();
      try {
        const response = await fetch(url, { signal: request.signal });
        if (!response.ok) return;
        const html = await response.text();
        if (request.signal.aborted) return;
        const results = new DOMParser().parseFromString(html, 'text/html').getElementById(attendanceResults.id);
        if (results) {
          attendanceResults.replaceChildren(...results.childNodes);
          enhanceSelects(attendanceResults);
          enhanceTables(attendanceResults);
        }
      } catch {
        // The search button remains available if the live request fails.
      } finally {
        if (pending === request) attendanceResults.removeAttribute('aria-busy');
      }
    }, 200);
  });
}
for (const menu of document.querySelectorAll('.teacher-menu, .action-menu')) {
  const trigger = document.querySelector('[popovertarget="' + menu.id + '"]');
  if (!trigger) continue;
  menu.addEventListener('toggle', event => {
    if (event.newState !== 'open') return;
    const anchor = trigger.getBoundingClientRect();
    const box = menu.getBoundingClientRect();
    const x = Math.max(8, Math.min(innerWidth - box.width - 8, anchor.right - box.width));
    const y = anchor.bottom + box.height + 8 <= innerHeight
      ? anchor.bottom + 4 : Math.max(8, anchor.top - box.height - 4);
    menu.style.left = x + 'px';
    menu.style.top = y + 'px';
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
      if (field.hasAttribute('data-select-search')) {
        field.dispatchEvent(new Event('input',{bubbles:true}));
      }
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
  const colors = ['#16803d', '#b91c1c', '#b45309', '#7c3aed', '#2563eb', '#64748b'];
  new Chart(canvas, {
    type: canvas.dataset.kind,
    data: {
      labels: Object.keys(data),
      datasets: [
        {
          data: Object.values(data),
          backgroundColor: canvas.dataset.kind === 'doughnut' ? colors : '#2563eb',
          borderColor: canvas.dataset.kind === 'line' ? '#2563eb' : undefined,
          borderRadius: canvas.dataset.kind === 'bar' ? 6 : 0,
          tension: 0.25,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      ...(canvas.dataset.kind !== 'doughnut' && {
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
        const snapshot = node => selector === '[data-dashboard-periods]'
          ? JSON.stringify([...node.querySelectorAll('tbody')].map(body => [...body.rows].map(row => row.textContent.trim()).sort()))
          : node.innerHTML;
        if (current && latest && snapshot(current) !== snapshot(latest) && !current.contains(document.activeElement)) {
          current.replaceChildren(...latest.childNodes);
          enhanceSelects(current);
          enhanceTables(current);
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
