import { request } from './api.js';

const byId = id => document.getElementById(id);
const statuses = { new: 'Новая', confirmed: 'Подтверждена', cancelled: 'Отменена' };
const slots = { morning: 'Утро', afternoon: 'Вторая половина дня', full_day: 'Весь день' };
const fieldLabels = { workspace_id: 'Рабочее место', employee_id: 'Сотрудник', booking_date: 'Дата', time_slot: 'Время' };
let user = null;
let listRequest = 0;
let searchTimer;

function notice(id, text = '', error = false) {
  const node = byId(id);
  node.textContent = text;
  node.classList.toggle('error-message', error);
  node.hidden = !text;
}

function showLogin(text = '', error = false) {
  localStorage.removeItem('token');
  user = null;
  listRequest++;
  clearTimeout(searchTimer);
  byId('office').hidden = true;
  byId('session').hidden = true;
  byId('login-panel').hidden = false;
  byId('booking-rows').replaceChildren();
  byId('booking-table').hidden = true;
  byId('count').textContent = '0';
  byId('booking-form').reset();
  byId('submit-booking').disabled = true;
  byId('search').value = byId('status').value = '';
  notice('form-note');
  notice('list-note');
  notice('login-note', text, error);
}

function handleError(error, target) {
  if (error.status === 401 && user) {
    showLogin('Сессия закончилась. Войдите снова.', true);
    return;
  }
  const fields = Object.entries(error.fields ?? {}).map(([key, value]) =>
    (fieldLabels[key] ?? key) + ' — ' + value);
  notice(target, [error.message, ...fields].join('. '), true);
}

async function loadOptions() {
  const current = user;
  const manager = current.role === 'manager';
  const [workspaces, employees] = await Promise.all([
    request('/workspaces'), manager ? request('/employees') : Promise.resolve([])
  ]);
  if (user !== current) return;
  byId('workspace').replaceChildren(...workspaces.map(w => new Option(w.title + ' · ' + w.location, w.id)));
  byId('employee').replaceChildren(...employees.map(e => new Option(e.name, e.id)));
  if (manager) byId('employee').value = String(current.employee_id);
  byId('submit-booking').disabled = workspaces.length === 0;
}

async function openOffice(account) {
  user = account;
  byId('login-panel').hidden = true;
  byId('office').hidden = false;
  byId('session').hidden = false;
  byId('session-user').textContent = account.name + ' · ' + (account.role === 'manager' ? 'Офис-менеджер' : 'Сотрудник');
  byId('employee-field').hidden = account.role !== 'manager';
  byId('employee').disabled = account.role !== 'manager';
  await Promise.all([loadOptions().catch(error => handleError(error, 'form-note')), loadList()]);
}

function action(label, fn, danger = false) {
  const button = document.createElement('button');
  button.type = 'button';
  button.textContent = label;
  if (danger) button.className = 'danger';
  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      await fn();
      await loadList();
    } catch (error) {
      handleError(error, 'list-note');
    } finally {
      button.disabled = false;
    }
  });
  return button;
}

function render(rows) {
  const body = byId('booking-rows');
  body.replaceChildren();
  for (const item of rows) {
    const row = body.insertRow();
    const date = item.booking_date.split('-').reverse().join('.');
    for (const value of [item.id, item.workspace + ' · ' + item.location, item.employee,
      date + ' · ' + slots[item.time_slot], statuses[item.status]]) {
      row.insertCell().textContent = value;
    }
    const actions = row.insertCell();
    const manager = user.role === 'manager';
    if (manager || user.employee_id === item.employee_id) {
      if (item.status === 'new') actions.append(action('Подтвердить',
        () => request('/bookings/' + item.id, { method: 'PATCH', body: { status: 'confirmed' } })));
      if (item.status !== 'cancelled') actions.append(action('Отменить',
        () => request('/bookings/' + item.id, { method: 'PATCH', body: { status: 'cancelled' } })));
    }
    if (manager) actions.append(action('Удалить',
      () => request('/bookings/' + item.id, { method: 'DELETE' }), true));
  }
  byId('count').textContent = rows.length;
  byId('booking-table').hidden = rows.length === 0;
}

async function loadList() {
  if (!user) return;
  const requestId = ++listRequest;
  notice('list-note', 'Загрузка…');
  const params = new URLSearchParams({ sort: byId('sort').value });
  if (byId('status').value) params.set('status', byId('status').value);
  if (byId('search').value.trim()) params.set('q', byId('search').value.trim());
  try {
    const rows = await request('/bookings?' + params);
    if (requestId !== listRequest) return;
    render(rows);
    notice('list-note', rows.length ? '' : 'Брони не найдены');
  } catch (error) {
    if (requestId === listRequest) handleError(error, 'list-note');
  }
}

byId('login-form').addEventListener('submit', async event => {
  event.preventDefault();
  const button = event.submitter;
  button.disabled = true;
  notice('login-note');
  try {
    const session = await request('/auth/login', { method: 'POST',
      body: { email: byId('email').value, password: byId('password').value } });
    localStorage.setItem('token', session.token);
    event.target.reset();
    await openOffice(session.user);
  } catch (error) {
    handleError(error, 'login-note');
  } finally {
    button.disabled = false;
  }
});

byId('logout').addEventListener('click', async () => {
  const button = byId('logout');
  button.disabled = true;
  try {
    await request('/auth/logout', { method: 'POST' });
    showLogin('Вы вышли из системы');
  } catch (error) {
    handleError(error, 'list-note');
  } finally {
    button.disabled = false;
  }
});

byId('booking-form').addEventListener('submit', async event => {
  event.preventDefault();
  const button = event.submitter;
  button.disabled = true;
  notice('form-note');
  const body = Object.fromEntries(new FormData(event.target));
  body.workspace_id = Number(body.workspace_id);
  if ('employee_id' in body) body.employee_id = Number(body.employee_id);
  try {
    const record = await request('/bookings', { method: 'POST', body });
    if (!user) return;
    byId('search').value = byId('status').value = '';
    byId('sort').value = 'newest';
    notice('form-note', 'Бронь №' + record.id + ' создана');
    await loadList();
  } catch (error) {
    handleError(error, 'form-note');
  } finally {
    button.disabled = !user;
  }
});

byId('search').addEventListener('input', () => {
  listRequest++;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(loadList, 300);
});
for (const id of ['status', 'sort']) byId(id).addEventListener('change', loadList);
byId('refresh').addEventListener('click', () => {
  loadList();
  if (byId('submit-booking').disabled && user) loadOptions().catch(error => handleError(error, 'form-note'));
});

if (localStorage.getItem('token')) {
  request('/auth/me').then(openOffice).catch(error => {
    if (error.status === 401) showLogin('Сессия закончилась. Войдите снова.', true);
    else handleError(error, 'login-note');
  });
}
