const BASE = import.meta.env.VITE_API_BASE || ''
let csrfToken = ''

async function request(action, opts = {}, retry = true) {
  const method = opts.method || 'GET'
  const url = `${BASE}/api.php?action=${encodeURIComponent(action)}${opts.query || ''}`
  const headers = { 'Content-Type': 'application/json', ...(opts.headers || {}) }
  if (method !== 'GET') headers['X-CSRF-Token'] = csrfToken
  const res = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers,
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  })
  const text = await res.text()
  let data
  try { data = JSON.parse(text) } catch { data = { ok: false, error: 'Invalid JSON', raw: text } }
  if (data.csrf_token) csrfToken = data.csrf_token
  if (res.status === 403 && data.error && String(data.error).includes('Jeton de securite invalide') && retry) {
    const fresh = await fetch(`${BASE}/api.php?action=auth_status`, { credentials: 'same-origin' }).then(r => r.json()).catch(() => null)
    if (fresh?.csrf_token) {
      csrfToken = fresh.csrf_token
      return request(action, opts, false)
    }
  }
  if (res.status === 401 && !['auth_login', 'auth_setup', 'auth_status'].includes(action)) {
    window.dispatchEvent(new CustomEvent('monitor:auth-expired'))
  }
  if (!res.ok || data.ok === false) {
    const err = new Error(data.error || `HTTP ${res.status}`)
    err.status = res.status
    err.data = data
    throw err
  }
  return data
}

export const api = {
  authStatus: () => request('auth_status'),
  login: (payload) => request('auth_login', { method: 'POST', body: payload }),
  setup: (payload) => request('auth_setup', { method: 'POST', body: payload }),
  logout: () => request('auth_logout', { method: 'POST', body: {} }),
  me: () => request('auth_me'),
  status: () => request('status'),
  logs: (n=200) => request('logs', { query: `&n=${encodeURIComponent(n)}` }),
  alerts: (n=100) => request('alerts', { query: `&n=${encodeURIComponent(n)}` }),
  dbStats: () => request('db_stats'),
  settingsGet: () => request('settings_get'),
  settingsSave: (payload) => request('settings_save', { method: 'POST', body: payload }),
  testMail: (payload) => request('test_mail', { method: 'POST', body: payload || {} }),
  compteurHealth: () => request('compteur_health', { method: 'POST', body: {} }),
  pointeuseHealth: () => request('pointeuse_health', { method: 'POST', body: {} }),
  run: (target='all', options={}) => request('run', {
    method: 'POST',
    body: {
      target,
      start_date: options.startDate || '',
      end_date: options.endDate || '',
    },
  }),
  usersList: () => request('users_list'),
  usersSave: (payload) => request('users_save', { method: 'POST', body: payload }),
  usersDelete: (id) => request('users_delete', { method: 'POST', body: { id } }),
  rolesList: () => request('roles_list'),
  rolesSave: (payload) => request('roles_save', { method: 'POST', body: payload }),
  rolesDelete: (id) => request('roles_delete', { method: 'POST', body: { id } }),
  registryList: () => request('registry_list'),
  registrySave: (payload) => request('registry_save', { method: 'POST', body: payload }),
  registryDelete: (type, id) => request('registry_delete', { method: 'POST', body: { type, id } }),
  networkCheck: () => request('network_check', { method: 'POST', body: {} }),
  backupNow: () => request('backup_now', { method: 'POST', body: {} }),
  backupList: () => request('backup_list'),
  pruneNow: () => request('prune_now', { method: 'POST', body: {} }),
  ackAlert: (id) => request('alerts_ack', { method: 'POST', body: { id } }),
  exportCsv: (kind) => `${BASE}/api.php?action=export_csv&kind=${encodeURIComponent(kind)}`,
  devicesManageList: () => request('devices_manage_list'),
  devicesManageSave: (payload) => request('devices_manage_save', { method: 'POST', body: payload }),
  devicesManageDelete: (payload) => request('devices_manage_delete', { method: 'POST', body: payload }),
  storeEmailsList: () => request('store_emails_list'),
  storeEmailsSave: (payload) => request('store_emails_save', { method: 'POST', body: payload }),
  pointeuseTimeSyncStatus: () => request('pointeuse_time_sync_status'),
  pointeuseTimeSyncRun: (payload = {}) => request('pointeuse_time_sync_run', { method: 'POST', body: payload }),
  outputList: () => request('output_list'),
  outputFileUrl: (folder, file, preview = false) => `${BASE}/api.php?action=output_file&folder=${encodeURIComponent(folder)}&file=${encodeURIComponent(file)}${preview ? '&preview=1' : ''}`,
}
