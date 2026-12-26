import React, { useEffect, useMemo, useRef, useState } from 'react'
import { api } from './api'

const NAV = [
  { id: 'dashboard', label: 'Tableau de bord', icon: 'grid', perm: 'view' },
  { id: 'devices', label: 'Parc / Etat', icon: 'devices', perm: 'view' },
  { id: 'compteurs', label: 'Compteurs', icon: 'counter', perm: 'view' },
  { id: 'pointeuses', label: 'Pointeuses', icon: 'finger', perm: 'view' },
  { id: 'devices_manage', label: 'Appareils (IP / Port)', icon: 'settings', perm: 'view' },
  { id: 'registry', label: 'Suivi Installations', icon: 'shield', perm: 'view' },
  { id: 'files', label: 'Fichiers / Sorties', icon: 'folder', perm: 'view' },
  { id: 'logs', label: 'Journaux', icon: 'log', perm: 'logs' },
  { id: 'admin', label: 'Utilisateurs & Roles', icon: 'shield', perm: 'manage_users' },
  { id: 'settings', label: 'Parametres', icon: 'settings', perm: 'settings' },
]

function Icon({ name, size = 18 }) {
  const p = { width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round' }
  const icons = {
    grid: <svg {...p}><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>,
    devices: <svg {...p}><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/><path d="M7 9h4M7 12h8"/></svg>,
    counter: <svg {...p}><path d="M3 12h4l2 7 4-14 2 7h6"/></svg>,
    finger: <svg {...p}><path d="M12 11v-1a2 2 0 1 1 4 0v1"/><path d="M8 11V7a2 2 0 1 1 4 0v4"/><path d="M16 11V9a2 2 0 1 1 4 0v5a7 7 0 1 1-14 0v-3a2 2 0 1 1 4 0"/></svg>,
    log: <svg {...p}><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>,
    folder: <svg {...p}><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>,
    settings: <svg {...p}><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1 1 0 0 0 .2 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1 1 0 0 0-1.8.2 1 1 0 0 0-.2.6V21a2 2 0 0 1-4 0v-.1a1 1 0 0 0-1.8-.2 1 1 0 0 0-1.8.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1 1 0 0 0 .2-1.8 1 1 0 0 0-.6-.2H3a2 2 0 0 1 0-4h.1a1 1 0 0 0 .2-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1 1 0 0 0 1.8-.2 1 1 0 0 0 .2-.6V3a2 2 0 0 1 4 0v.1a1 1 0 0 0 1.8.2 1 1 0 0 0 1.8-.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1 1 0 0 0-.2 1.8 1 1 0 0 0 .6.2H21a2 2 0 0 1 0 4h-.1a1 1 0 0 0-.6.2z"/></svg>,
    play: <svg {...p} width={size} height={size}><polygon points="5,3 19,12 5,21" fill="currentColor" stroke="none"/></svg>,
    refresh: <svg {...p} width={size} height={size}><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>,
    clock: <svg {...p}><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>,
    alert: <svg {...p}><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4M12 17h.01"/></svg>,
    shield: <svg {...p}><path d="M12 2 20 6v6c0 5-3.5 7.5-8 10-4.5-2.5-8-5-8-10V6l8-4Z"/><path d="m9 12 2 2 4-5"/></svg>,
    logout: <svg {...p}><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>,
    user: <svg {...p}><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></svg>,
    plus: <svg {...p}><path d="M12 5v14M5 12h14"/></svg>,
    trash: <svg {...p}><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>,
    check: <svg {...p}><path d="m20 6-11 11-5-5"/></svg>,
  }
  return icons[name] || null
}

function fmt(v, fallback = '-') { if (v === null || v === undefined || v === '') return fallback; return String(v) }
function fmtDate(v) { if (!v) return '-'; return String(v).replace('T', ' ').slice(0, 19) }
function todayIso() { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` }
function latestDate(...values) { const list = values.filter(Boolean).map(String).sort(); return list.length ? list[list.length - 1] : null }
function Pill({ status }) {
  const s = (status || '').toLowerCase()
  if (s === 'ok') return <span className="pill pill-ok">En ligne</span>
  if (s === 'ko') return <span className="pill pill-ko">Hors ligne</span>
  return <span className="pill pill-na">Inconnu</span>
}
function Spinner({ lg }) { return <span className={`spinner ${lg ? 'lg' : ''}`} aria-hidden="true" /> }
function can(user, perm) { return !!user?.permissions?.includes(perm) }

export default function App() {
  const [authLoading, setAuthLoading] = useState(true)
  const [authUser, setAuthUser] = useState(null)
  const [needsSetup, setNeedsSetup] = useState(false)
  const [page, setPage] = useState('dashboard')
  const [status, setStatus] = useState(null)
  const [loading, setLoading] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [running, setRunning] = useState('')
  const [extractStart, setExtractStart] = useState('')
  const [extractEnd, setExtractEnd] = useState('')
  const [logs, setLogs] = useState([])
  const [alerts, setAlerts] = useState([])
  const [logsLoading, setLogsLoading] = useState(false)
  const [settings, setSettings] = useState(null)
  const [dbStats, setDbStats] = useState(null)
  const [settingsLoading, setSettingsLoading] = useState(false)
  const [registry, setRegistry] = useState(null)
  const [deviceManager, setDeviceManager] = useState(null)
  const [saving, setSaving] = useState(false)
  const [testingMail, setTestingMail] = useState(false)
  const [backups, setBackups] = useState([])
const [outputs, setOutputs] = useState(null)

  const navItems = useMemo(() => NAV.filter(n => can(authUser, n.perm)), [authUser])

  async function bootstrap() {
    try {
      setAuthLoading(true)
      const a = await api.authStatus()
      setNeedsSetup(!!a.needs_setup)
      setAuthUser(a.user || null)
    } catch (e) {
      setError(e.message)
    } finally { setAuthLoading(false) }
  }

  async function loadStatus(silent = false) {
    if (!authUser) return
    try {
      silent ? setRefreshing(true) : setLoading(true)
      const d = await api.status()
      setStatus(d)
      setError('')
    } catch (e) {
      if (e.status === 401) { setAuthUser(null); return }
      setError(`Impossible de charger les donnees: ${e.message}`)
    } finally { setLoading(false); setRefreshing(false) }
  }
  async function loadLogs() {
    try { setLogsLoading(true); const d = await api.logs(300); setLogs(d.lines || []); setAlerts(d.alerts || []) }
    catch (e) { if (e.status === 401) setAuthUser(null); else setError(e.message) } finally { setLogsLoading(false) }
  }
  async function loadSettings() {
    try {
      setSettingsLoading(true)
      const [d, b] = await Promise.all([api.settingsGet(), api.backupList()])
      setSettings(normalizeSettings(d.config)); setDbStats(d.database || null); setBackups(b.backups || [])
    }
    catch (e) { if (e.status === 401) setAuthUser(null); else setError(e.message) } finally { setSettingsLoading(false) }
  }
  async function runBackup() {
    setRunning('backup'); setNotice(''); setError('')
    try {
      const d = await api.backupNow()
      setNotice(`Sauvegarde creee: ${d.file} (${Math.round((d.size || 0) / 1024)} Ko).`)
      setBackups(d.backups || [])
    } catch (e) { setError(`Echec de la sauvegarde: ${e.message}`) } finally { setRunning('') }
  }
  async function loadRegistry() {
    try { const d = await api.registryList(); setRegistry(d) }
    catch (e) { if (e.status === 401) setAuthUser(null); else setError(e.message) }
  }
  async function loadDeviceManager() {
    try { const d = await api.devicesManageList(); setDeviceManager(d) }
    catch (e) { if (e.status === 401) setAuthUser(null); else setError(e.message) }
  }
  async function loadOutputs() {
    try { const d = await api.outputList(); setOutputs(d) }
    catch (e) { if (e.status === 401) setAuthUser(null); else setError(e.message) }
  }
  async function runPrune() {
    setRunning('prune'); setNotice(''); setError('')
    try {
      const d = await api.pruneNow()
      const del = d.deleted || {}
      setNotice(`Nettoyage termine (${d.keep_days} jours): ${del.runs || 0} runs, ${del.alerts || 0} alertes, ${del.output || 0} dossiers supprimes.`)
      if (page === 'logs') await loadLogs()
    } catch (e) { setError(`Echec du nettoyage: ${e.message}`) } finally { setRunning('') }
  }
  async function ackAlert(id) {
    try { await api.ackAlert(id); await loadLogs() }
    catch (e) { setError(`Echec de l'acquittement: ${e.message}`) }
  }

  const pollingRef = useRef(false)
  useEffect(() => { bootstrap() }, [])
  useEffect(() => {
    const onExpired = () => { setAuthUser(null); setStatus(null); setSettings(null); setNotice(''); setError('Session expiree, veuillez vous reconnecter.') }
    window.addEventListener('monitor:auth-expired', onExpired)
    return () => window.removeEventListener('monitor:auth-expired', onExpired)
  }, [])
  useEffect(() => { if (authUser) loadStatus() }, [authUser])
  useEffect(() => { if (authUser && page === 'logs') loadLogs() }, [page, authUser])
  useEffect(() => { if (authUser && page === 'settings' && !settings) loadSettings() }, [page, authUser])
  useEffect(() => { if (authUser && page === 'registry') loadRegistry() }, [page, authUser])
  useEffect(() => { if (authUser && page === 'devices_manage') loadDeviceManager() }, [page, authUser])
  useEffect(() => { if (authUser && page === 'files') loadOutputs() }, [page, authUser])
  useEffect(() => {
    if (!authUser) return
    const t = setInterval(() => {
      if (pollingRef.current) return
      pollingRef.current = true
      loadStatus(true).finally(() => { pollingRef.current = false })
    }, 60000)
    return () => clearInterval(t)
  }, [authUser])
  useEffect(() => { if (navItems.length && !navItems.find(n => n.id === page)) setPage(navItems[0].id) }, [navItems, page])

  async function handleLogin(payload) { const r = await api.login(payload); setAuthUser(r.user); setNotice('') ; setError('') }
  async function handleSetup(payload) { const r = await api.setup(payload); setAuthUser(r.user); setNeedsSetup(false); setNotice('Compte administrateur cree.') }
  async function handleLogout() { try { await api.logout() } catch {} setAuthUser(null); setStatus(null); setSettings(null); setPage('dashboard'); setNotice('') }

  async function runNow(target, options = {}) {
    setRunning(target); setNotice(''); setError('')
    try {
      const d = await api.run(target, options)
      const period = d.start_date ? ` (${d.start_date} -> ${d.end_date || d.start_date})` : ''
      setNotice(`Execution ${target}${period} terminee (code ${d.exit_code}).`)
      await loadStatus(true)
      if (page === 'logs') await loadLogs()
    } catch (e) { setError(`Echec de l'execution: ${e.message}`) }
    finally { setRunning('') }
  }
  async function checkHealth(target = 'compteur') {
    setRunning(target === 'pointeuse' ? 'pointeuse-health' : 'health'); setNotice(''); setError('')
    try {
      const d = await (target === 'pointeuse' ? api.pointeuseHealth() : api.compteurHealth())
      const s = d.result || {}
      setNotice(`${target === 'pointeuse' ? 'Controle horaire pointeuses' : 'Controle horaire compteurs'} termine: ${fmt(s.ok_count ?? 0)} OK / ${fmt(s.ko_count ?? 0)} KO.`)
      await loadStatus(true); if (page === 'logs') await loadLogs()
    } catch (e) { setError(`Echec du controle horaire: ${e.message}`) } finally { setRunning('') }
  }
  async function runNetworkCheck() {
    setRunning('network'); setNotice(''); setError('')
    try {
      const d = await api.networkCheck()
      setNotice(`Diagnostic reseau: ${d.network?.conclusion || 'termine'}`)
      await loadStatus(true)
    } catch (e) { setError(`Echec du diagnostic reseau: ${e.message}`) } finally { setRunning('') }
  }

  const mergedDevices = useMemo(() => buildMergedDevices(status), [status])
  const compteurRows = useMemo(() => mergedDevices.filter(d => d.type === 'Compteur'), [mergedDevices])
  const pointeuseRows = useMemo(() => mergedDevices.filter(d => d.type === 'Pointeuse'), [mergedDevices])
  const activePage = navItems.find(n => n.id === page) || navItems[0]

  if (authLoading) return <div className="auth-shell"><div className="loading-block"><Spinner lg /> Chargement...</div></div>
  if (!authUser) return <AuthScreen needsSetup={needsSetup} onLogin={handleLogin} onSetup={handleSetup} />

  return (
    <div className="app">
      <aside className="sidebar">
        <div className="brand">
          <div className="brand-mark">MC</div>
          <div>
            <div className="brand-title">Monitoring</div>
            <div className="brand-sub">Compteurs & pointeuses</div>
          </div>
        </div>
        <nav className="nav">
          {navItems.map(item => (
            <button key={item.id} className={`nav-item ${page === item.id ? 'active' : ''}`} onClick={() => setPage(item.id)}>
              <span className="nav-icon"><Icon name={item.icon} /></span>
              <span>{item.label}</span>
            </button>
          ))}
        </nav>
        <div className="sidebar-foot">
          <div className="side-pill"><span className="dot live" /> Systeme actif</div>
          <div>Verification horaire auto</div>
          <div className="muted">Fuseau: {status?.clock?.label || 'Maroc AUTO'} ({status?.clock?.offset || '+00:00'})</div>
        </div>
      </aside>

      <main className="main">
        <header className="topbar">
          <div>
            <div className="page-eyebrow">Plateforme de supervision</div>
            <h1 className="page-title">{activePage?.label || 'Tableau de bord'}</h1>
            <p className="page-sub">Surveillance reseau, extractions automatiques et alertes email dans une interface unifiee.</p>
          </div>
          <div className="topbar-right">
            <div className="status-chip">
              <span className={`dot ${refreshing || running ? 'live' : ''}`} />
              <div>
                <span className="status-chip-label">{running ? 'Action en cours' : (refreshing ? 'Actualisation' : 'Derniere synchro')}</span>
                <strong>{fmtDate(status?.now)}</strong>
              </div>
            </div>
            <span className={`pill ${status?.clock?.ok === false ? 'pill-ko' : 'pill-ok'}`} title="Heure systeme Maroc AUTO verifiee">
              {status?.clock?.label || 'Maroc AUTO'} {status?.clock?.offset || '+00:00'} {status?.clock?.ok === false ? '!' : '✓'}
            </span>
            <button className="btn btn-secondary" onClick={() => loadStatus(true)} disabled={loading || refreshing || !!running}>
              {refreshing ? <Spinner /> : <Icon name="refresh" size={16} />} Actualiser
            </button>
            <div className="user-chip">
              <div className="avatar">{(authUser.name || authUser.username || 'U').slice(0, 1).toUpperCase()}</div>
              <div className="user-meta">
                <div className="user-name">{authUser.name || authUser.username}</div>
                <div className="user-role">{authUser.role_name || authUser.role}</div>
              </div>
              <button className="icon-btn" onClick={handleLogout} title="Se deconnecter"><Icon name="logout" size={16} /></button>
            </div>
          </div>
        </header>

        {error ? <div className="notice err">{error}</div> : null}
        {notice ? <div className="notice ok">{notice}</div> : null}

        <div className="content" key={page}>
          {loading && !status && page !== 'admin' ? (
            <div className="loading-block"><Spinner lg /> Chargement des donnees...</div>
          ) : (
            <>
              {page === 'dashboard' && <Dashboard status={status} rows={mergedDevices} canRun={can(authUser,'run')} canHealth={can(authUser,'health')} onRun={runNow} onHealth={() => checkHealth('compteur')} onNetwork={runNetworkCheck} running={running} />}
              {page === 'devices' && <Devices rows={mergedDevices} canRun={can(authUser,'run')} canHealth={can(authUser,'health')} onRunAll={() => runNow('all')} onHealth={() => checkHealth('compteur')} onPointeuse={() => runNow('pointeuse')} running={running} />}
              {page === 'compteurs' && <Compteurs status={status} rows={compteurRows} canRun={can(authUser,'run')} canHealth={can(authUser,'health')} onRun={opts => runNow('compteur', opts)} onHealth={() => checkHealth('compteur')} running={running} startDate={extractStart} endDate={extractEnd} setStartDate={setExtractStart} setEndDate={setExtractEnd} />}
              {page === 'pointeuses' && <Pointeuses status={status} rows={pointeuseRows} canRun={can(authUser,'run')} canHealth={can(authUser,'health')} onRun={() => runNow('pointeuse')} onHealth={() => checkHealth('pointeuse')} running={running} />}
              {page === 'devices_manage' && <DeviceManager data={deviceManager} onReload={loadDeviceManager} canEdit={can(authUser,'run')} onNotice={setNotice} onError={setError} />}
              {page === 'registry' && <Registry registry={registry} onReload={loadRegistry} canEdit={can(authUser,'run')} onNotice={setNotice} onError={setError} />}
              {page === 'files' && <Files outputs={outputs} onReload={loadOutputs} />}
              {page === 'logs' && <Logs lines={logs} alerts={alerts} loading={logsLoading} onRefresh={loadLogs} onAck={ackAlert} />}
              {page === 'admin' && <AdminPage currentUser={authUser} canRoles={can(authUser,'manage_roles')} onNotice={setNotice} onError={setError} />}
              {page === 'settings' && <Settings settings={settings} setSettings={setSettings} loading={settingsLoading} onReload={loadSettings} saving={saving} setSaving={setSaving} testingMail={testingMail} setTestingMail={setTestingMail} setNotice={setNotice} setError={setError} dbStats={dbStats} onBackup={runBackup} onPrune={runPrune} backups={backups} running={running} />}
            </>
          )}
        </div>
      </main>
    </div>
  )
}
function networkPath(ip) {
  const s = String(ip || '').trim()
  if (/^127\./.test(s) || /^10\./.test(s) || /^192\.168\./.test(s) || /^172\.(1[6-9]|2\d|3[01])\./.test(s) || /^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./.test(s)) return 'vpn'
  if (s) return 'public'
  return ''
}
function pickLastCheck(...items) {
  let best = null
  let bestTs = -1
  for (const it of items) {
    if (!it || !it.status) continue
    const t = Date.parse(it.last_check_at || it.checked_at || (it.status === 'ok' ? it.last_ok_at : it.last_ko_at) || it.last_ok_at || it.last_ko_at || '') || 0
    if (t >= bestTs) { bestTs = t; best = it }
  }
  return best
}
function droppedToday(r) {
  if (r.status !== 'ko' || !r.lastOn || !r.lastOff) return null
  const today = new Date()
  const dayStr = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  const onDay = String(r.lastOn).slice(0, 10)
  const offDay = String(r.lastOff).slice(0, 10)
  if (offDay !== dayStr(today) || onDay >= offDay) return null
  const y = new Date(); y.setDate(y.getDate() - 1)
  return onDay === dayStr(y) ? 'OK hier → KO aujourd’hui' : `OK le ${onDay} → KO aujourd’hui`
}
function buildMergedDevices(status) {
  const compteurState = status?.compteur?.devices || {}
  const pointeuseState = status?.pointeuse?.devices || {}
  const configuredCompteurs = status?.compteur?.configured || []
  const configuredPointeuses = status?.pointeuse?.configured || []
  const rows = []
  const seenCompteur = new Set()
  const healthDevs = status?.compteur?.health?.devices || {}

  for (const cfg of configuredCompteurs) {
    const code = String(cfg.code || '')
    const name = String(cfg.name || code)
    const ips = Array.isArray(cfg.ips) && cfg.ips.length ? cfg.ips : String(cfg.ip || '').split('/').map(s => s.trim()).filter(Boolean)
    for (const ip of ips) {
      const key = `${code}|${ip}`
      seenCompteur.add(key)
      const r = compteurState[key] || {}
      const h = healthDevs[key] || {}
      const last = pickLastCheck(h, r) || {}
      const host = (last.ip || ip).split(':')[0]
      rows.push({
        key: `compteur-${key}`,
        type: 'Compteur',
        code,
        name,
        ipPort: ip,
        path: networkPath(host),
        machineNo: '-',
        status: last.status || h.status || r.status || null,
        lastOn: latestDate(h.last_ok_at, r.last_ok_at),
        lastOff: latestDate(h.last_ko_at, r.last_ko_at),
        lastCheck: latestDate(h.last_check_at, h.checked_at, r.last_check_at, r.checked_at, h.last_ok_at, h.last_ko_at, r.last_ok_at, r.last_ko_at),
        source: last === h && h.status ? 'Controle horaire' : (last === r && r.status ? 'Extraction' : (h.status ? 'Controle horaire' : (r.status ? 'Extraction' : 'Configure'))),
        lastError: (last.last_error ?? h.last_error ?? r.last_error) || '',
      })
    }
  }
  for (const [key, r] of Object.entries(compteurState)) {
    if (seenCompteur.has(String(key))) continue
    const [code, ...ipParts] = String(key).split('|')
    const ip = ipParts.join('|')
    const h = healthDevs[key] || {}
    const last = pickLastCheck(h, r) || {}
    rows.push({ key: `compteur-${key}`, type: 'Compteur', code: code || '-', name: r.boutique_name || r.name || code || '-', ipPort: ip || '-', path: networkPath((last.ip || ip).split(':')[0]), machineNo: '-', status: last.status || h.status || r.status || null, lastOn: latestDate(h.last_ok_at, r.last_ok_at), lastOff: latestDate(h.last_ko_at, r.last_ko_at), lastCheck: latestDate(h.last_check_at, h.checked_at, r.last_check_at, r.checked_at, h.last_ok_at, h.last_ko_at, r.last_ok_at, r.last_ko_at), source: last === h && h.status ? 'Controle horaire' : 'Extraction', lastError: (last.last_error ?? h.last_error ?? r.last_error) || '' })
  }

  const seenP = new Set()
  const seenPAddr = new Set()
  const pointeuseByAddr = {}
  for (const [k, v] of Object.entries(pointeuseState)) {
    const addr = String(k).split('|')[0]
    if (!pointeuseByAddr[addr]) pointeuseByAddr[addr] = v
  }
  for (const dev of configuredPointeuses) {
    const ip = String(dev.ip || '')
    const port = String(dev.port || 4370)
    const machineNo = String(dev.machineNo || '')
    const addr = `${ip}:${port}`
    const key = `${addr}|${machineNo}`
    seenP.add(key)
    seenPAddr.add(addr)
    const r = pointeuseState[key] || pointeuseByAddr[addr] || {}
    const mNo = machineNo || String(key.split('|')[1] || '') || '-'
    rows.push({ key: `pointeuse-${key}`, type: 'Pointeuse', code: mNo, name: dev.name || r.name || '-', ipPort: addr, path: networkPath(ip), machineNo: mNo, status: r.status || null, lastOn: r.last_ok_at || null, lastOff: r.last_ko_at || null, lastCheck: latestDate(r.last_check_at, r.checked_at, r.last_ok_at, r.last_ko_at), source: r.last_check_at ? 'Verification pointeuse' : 'Configure', lastError: r.last_error || '', dropped: null })
  }
  for (const [key, r] of Object.entries(pointeuseState)) {
    if (seenP.has(String(key))) continue
    const [ipPort, machineNo] = String(key).split('|')
    if (seenPAddr.has(String(ipPort))) continue
    rows.push({ key: `pointeuse-${key}`, type: 'Pointeuse', code: machineNo || '-', name: r.name || '-', ipPort: ipPort || '-', path: networkPath((ipPort || '').split(':')[0]), machineNo: machineNo || '-', status: r.status || null, lastOn: r.last_ok_at || null, lastOff: r.last_ko_at || null, lastCheck: latestDate(r.last_check_at, r.checked_at, r.last_ok_at, r.last_ko_at), source: 'Verification pointeuse', lastError: r.last_error || '' })
  }

  for (const row of rows) if (row.type === 'Pointeuse') row.dropped = droppedToday(row)

  return rows.sort((a, b) => {
    const as = a.status === 'ko' ? 0 : a.status === 'ok' ? 2 : 1
    const bs = b.status === 'ko' ? 0 : b.status === 'ok' ? 2 : 1
    return as - bs || a.type.localeCompare(b.type) || a.name.localeCompare(b.name) || a.code.localeCompare(b.code)
  })
}

function AuthScreen({ needsSetup, onLogin, onSetup }) {
  const [username, setUsername] = useState('')
  const [name, setName] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [show, setShow] = useState(false)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  async function submit(e) {
    e.preventDefault(); setErr('')
    if (needsSetup && password !== confirm) { setErr('Les mots de passe ne correspondent pas.'); return }
    setBusy(true)
    try {
      if (needsSetup) await onSetup({ username, name, password })
      else await onLogin({ username, password })
    } catch (e2) { setErr(e2.message) } finally { setBusy(false) }
  }
  return (
    <div className="auth-shell">
      <div className="auth-bg a" /><div className="auth-bg b" />
      <div className="auth-card">
        <div className="auth-side">
          <div>
            <div className="brand" style={{padding:0,border:'none',margin:0}}>
              <div className="brand-mark">MC</div>
              <div><div className="brand-title" style={{color:'#fff'}}>Monitoring</div><div className="brand-sub" style={{color:'rgba(255,255,255,.75)'}}>Compteurs & pointeuses</div></div>
            </div>
            <h1>Supervision claire.<br/>Actions rapides.</h1>
            <p>Surveillez vos compteurs et pointeuses, lancez les extractions, controlez l'etat du parc et recevez les alertes email depuis une seule interface.</p>
            <div className="auth-points">
              <div className="auth-point"><span className="auth-point-icon"><Icon name="counter" size={14} /></span><span>Extraction compteurs et verification horaire automatique.</span></div>
              <div className="auth-point"><span className="auth-point-icon"><Icon name="finger" size={14} /></span><span>Controle de connexion pointeuses et historique d'etat.</span></div>
              <div className="auth-point"><span className="auth-point-icon"><Icon name="shield" size={14} /></span><span>Acces securise avec roles et permissions.</span></div>
            </div>
          </div>
          <div className="small" style={{opacity:.75}}>Theme violet professionnel • Donnees locales • Docker</div>
        </div>
        <div className="auth-form-wrap">
          <div className="page-eyebrow">{needsSetup ? 'Premiere installation' : 'Espace securise'}</div>
          <h2>{needsSetup ? 'Creer le compte admin' : 'Connexion'}</h2>
          <p className="sub">{needsSetup ? 'Aucun utilisateur detecte. Creez le premier administrateur pour securiser l\'application.' : 'Connectez-vous pour acceder au tableau de bord de monitoring.'}</p>
          {err ? <div className="notice err" style={{marginBottom:14}}>{err}</div> : null}
          <form className="auth-form" onSubmit={submit}>
            {needsSetup && (
              <label className="field"><span className="field-label">Nom complet</span><input className="input" value={name} onChange={e=>setName(e.target.value)} placeholder="Ex: Administrateur IT" /></label>
            )}
            <label className="field"><span className="field-label">Nom d'utilisateur</span><input className="input" value={username} onChange={e=>setUsername(e.target.value)} autoComplete="username" placeholder="admin" required /></label>
            <label className="field">
              <span className="field-label">Mot de passe</span>
              <div style={{position:'relative'}}>
                <input className="input" type={show?'text':'password'} value={password} onChange={e=>setPassword(e.target.value)} autoComplete={needsSetup?'new-password':'current-password'} placeholder={needsSetup?'Minimum 8 caracteres':'Votre mot de passe'} required />
                <button type="button" className="btn-ghost" style={{position:'absolute',right:6,top:6,padding:'6px 8px'}} onClick={()=>setShow(v=>!v)}>{show?'Masquer':'Afficher'}</button>
              </div>
            </label>
            {needsSetup && (
              <label className="field"><span className="field-label">Confirmer le mot de passe</span><input className="input" type={show?'text':'password'} value={confirm} onChange={e=>setConfirm(e.target.value)} autoComplete="new-password" placeholder="Repetez le mot de passe" required /></label>
            )}
            <button className="btn btn-primary" disabled={busy}>{busy ? <Spinner /> : <Icon name="shield" size={16} />} {needsSetup ? 'Creer l\'administrateur' : 'Se connecter'}</button>
          </form>
          <div className="auth-meta">{needsSetup ? 'Le mot de passe est stocke de maniere securisee (hash). Aucun compte par defaut n\'est embarque.' : 'Besoin d\'acces ? Contactez un administrateur pour la creation de compte et l\'attribution du role.'}</div>
        </div>
      </div>
    </div>
  )
}
function Sparkline({ values }) {
  if (!values || values.length < 2) return <div className="small muted">Historique insuffisant.</div>
  const w = 320, h = 60, pad = 4
  const max = Math.max(1, ...values)
  const step = (w - pad * 2) / (values.length - 1)
  const pts = values.map((v, i) => `${pad + i * step},${h - pad - (v / max) * (h - pad * 2)}`).join(' ')
  const area = `${pad},${h - pad} ${pts} ${w - pad},${h - pad}`
  return (
    <svg viewBox={`0 0 ${w} ${h}`} className="sparkline" preserveAspectRatio="none" role="img" aria-label="Tendance des controles">
      <polygon points={area} fill="rgba(124,58,237,0.12)" />
      <polyline points={pts} fill="none" stroke="#7C3AED" strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
    </svg>
  )
}

function UptimeTrend({ status }) {
  const c = [...(status?.compteur?.health?.runs || [])].reverse()
  const p = [...(status?.pointeuse?.health?.runs || [])].reverse()
  const n = Math.max(c.length, p.length)
  const values = []
  let ok = 0, total = 0
  for (let i = 0; i < n; i++) {
    const cr = c[i] || {}
    const pr = p[i] || {}
    const o = Number(cr.ok || 0) + Number(pr.ok || 0)
    const t = Number(cr.total || cr.ok || 0) + Number(pr.total || pr.ok || 0)
    if (t > 0) { values.push(o); ok += o; total += t }
  }
  const pct = total ? Math.round((ok / total) * 1000) / 10 : null
  return (
    <Panel title="Disponibilite & tendance" desc={`Taux de disponibilite sur les ${values.length} derniers controles horaires (compteurs + pointeuses).`}>
      <div className="db-stats">
        <div className="db-stat"><span className="small muted">Disponibilite</span><strong>{pct === null ? '-' : `${pct} %`}</strong><span className="small muted">{values.length} controles</span></div>
        <div className="db-stat"><span className="small muted">Derniers resultats</span><strong>{values.length ? `${values[values.length - 1]} OK` : '-'}</strong><span className="small muted">sur {total ? Math.round(total / Math.max(1, values.length)) : 0} appareils</span></div>
      </div>
      <Sparkline values={values} />
    </Panel>
  )
}

function TunnelGrouping({ rows, networkState }) {
  const groups = useMemo(() => {
    const g = { vpn: { label: 'VPN site-a-site / LAN HQ', ko: [], ok: 0 }, public: { label: 'IP publique / port forwarding', ko: [], ok: 0 } }
    for (const r of rows || []) {
      const bucket = g[r.path] || g.public
      if (r.status === 'ko') bucket.ko.push(r)
      else if (r.status === 'ok') bucket.ok++
    }
    return g
  }, [rows])
  return (
    <Panel title="Etat par tunnel / site" desc="Regroupement des appareils hors ligne par chemin reseau, pour distinguer un tunnel HQ down d'un appareil individuel.">
      <div className="settings-grid">
        {Object.entries(groups).map(([key, g]) => (
          <div key={key} className="db-stat" style={{ alignItems: 'flex-start', textAlign: 'left' }}>
            <span className="small muted">{g.label}</span>
            <strong>{g.ko.length} KO / {g.ok} OK</strong>
            {key === 'vpn' && networkState === 'vpn_off' ? <span className="small" style={{ color: 'var(--danger)' }}>Tunnel HQ non joignable — alertes suspendues</span> : null}
            {g.ko.length ? <div className="small muted" style={{ marginTop: 6, lineHeight: 1.7 }}>{g.ko.slice(0, 8).map(r => `${r.name || r.code} (${r.ipPort})`).join(' · ')}{g.ko.length > 8 ? ` +${g.ko.length - 8}` : ''}</div> : <span className="small muted">Aucun appareil hors ligne</span>}
          </div>
        ))}
      </div>
    </Panel>
  )
}

function Dashboard({ status, rows, canRun, canHealth, onRun, onHealth, onNetwork, running }) {
  const c = status?.compteur?.last_summary || {}
  const p = status?.pointeuse?.last_summary || {}
  const h = status?.compteur?.health?.last_summary || {}
  const totalOk = Number(c.ok_count || 0) + Number(p.ok_count || 0)
  const totalKo = Number(c.ko_count || 0) + Number(p.ko_count || 0)
  const total = Number(c.total || 0) + Number(p.total || 0)
  const lastCompteur = latestDate(c.run_at, status?.compteur?.health?.last_run_at)
  const alert = totalKo > 0
  return (
    <div className="stack">
      <div className="stats-grid">
        <StatCard label="Compteurs en ligne" value={fmt(c.ok_count ?? 0)} sub={`/ ${fmt(c.total ?? 0)}`} meta={`Derniere extraction: ${fmtDate(c.run_at)}`} icon="counter" tone="green" />
        <StatCard label="Pointeuses en ligne" value={fmt(p.ok_count ?? 0)} sub={`/ ${fmt(p.total ?? 0)}`} meta={`Derniere verification: ${fmtDate(p.run_at)}`} icon="finger" tone="lavender" />
        <StatCard label="Appareils hors ligne" value={fmt(totalKo)} meta={alert ? 'Intervention recommandee' : 'Tout est operationnel'} icon="alert" tone={alert ? 'red' : 'green'} />
        <StatCard label="Surveillance horaire" value={fmt(h.ok_count ?? 0)} sub={`/ ${fmt(h.total ?? 0)}`} meta={`Dernier controle: ${fmtDate(h.run_at)}`} icon="clock" tone="lavender" />
      </div>

      <div className="panel">
        <div className="panel-head">
          <div>
            <h2 className="panel-title">Actions rapides</h2>
            <p className="panel-desc">Lancez les extractions ou les controles a la demande. Les executions planifiees continuent automatiquement.</p>
          </div>
        </div>
        <div className="panel-body toolbar">
          {canRun && <button className="btn btn-primary" onClick={() => onRun('all')} disabled={!!running}>{running === 'all' ? <Spinner /> : <Icon name="play" size={16} />} Tout lancer</button>}
          {canRun && <button className="btn btn-secondary" onClick={() => onRun('compteur')} disabled={!!running}>{running === 'compteur' ? <Spinner /> : <Icon name="counter" size={16} />} Extraction compteurs</button>}
          {canRun && <button className="btn btn-secondary" onClick={() => onRun('pointeuse')} disabled={!!running}>{running === 'pointeuse' ? <Spinner /> : <Icon name="finger" size={16} />} Verification pointeuses</button>}
          {canHealth && <button className="btn btn-secondary" onClick={onHealth} disabled={!!running}>{running === 'health' ? <Spinner /> : <Icon name="clock" size={16} />} Controler compteurs (horaire)</button>}
          <button className="btn btn-secondary" onClick={onNetwork} disabled={!!running}>{running === 'network' ? <Spinner /> : <Icon name="grid" size={16} />} Diagnostic reseau / VPN</button>
          {!canRun && !canHealth && <span className="muted">Vous n'avez pas la permission de lancer des actions.</span>}
        </div>
      </div>

      <Panel title="Chemins reseau (HQ / VPN / IP publique)" desc="Les boutiques avec Grandstream passent par le VPN site-a-site (ou OpenVPN vers le LAN HQ); les autres utilisent une IP publique avec port forwarding."
        action={<button className="btn btn-secondary btn-sm" onClick={onNetwork} disabled={!!running}>{running === 'network' ? <Spinner /> : 'Tester maintenant'}</button>}>
        {(() => {
          const n = status?.monitor?.network
          const cron = status?.monitor?.cron
          if (!n) return <div className="small muted">Aucun diagnostic reseau. Cliquez sur « Tester maintenant ».</div>
          return (
            <div className="stack">
              <div className={`notice ${n.state === 'vpn_off' || n.state === 'unknown' ? 'err' : 'ok'}`}>{n.conclusion}</div>
              <div className="db-stats">
                <div className="db-stat"><span className="small muted">VPN site-a-site / LAN HQ (IP privees)</span><strong>{n.vpn?.ok ?? 0} / {n.vpn?.checked ?? 0} joignables</strong><span className="small muted">{n.totals?.vpn ?? 0} configurees</span></div>
                <div className="db-stat"><span className="small muted">IP publique / port forwarding</span><strong>{n.public?.ok ?? 0} / {n.public?.checked ?? 0} joignables</strong><span className="small muted">{n.totals?.public ?? 0} configurees</span></div>
                <div className="db-stat"><span className="small muted">Planificateur cron</span><strong>{cron?.ok ? 'Actif' : 'Inactif / en retard'}</strong><span className="small muted">Dernier battement: {fmtDate(cron?.last_at)}</span></div>
              </div>
              <div className="small muted">Dernier diagnostic: {fmtDate(n.checked_at)}</div>
            </div>
          )
        })()}
      </Panel>

      <TunnelGrouping rows={rows} networkState={status?.monitor?.network?.state} />
      <UptimeTrend status={status} />

      <div className="settings-grid">
        <Panel title="Derniere extraction compteurs" desc="Resume de la derniere collecte automatique ou manuelle." action={<a className="btn btn-ghost btn-sm" href={api.exportCsv('runs')}>Exporter CSV</a>}>
          <RunsTable runs={(status?.compteur?.runs || []).slice(0, 5)} cols={['run_at', 'period', 'ok_count', 'ko_count', 'total']} />
        </Panel>
        <Panel title="Derniere verification pointeuses" desc="Resultat des derniers controles de connectivite." action={<a className="btn btn-ghost btn-sm" href={api.exportCsv('runs')}>Exporter CSV</a>}>
          <RunsTable runs={(status?.pointeuse?.runs || []).slice(0, 5)} cols={['run_at', 'ok_count', 'ko_count', 'total']} />
        </Panel>
      </div>

      <div className={`notice ${alert ? 'err' : 'ok'}`}>
        {alert
          ? `${totalKo} appareil(s) hors ligne detecte(s) sur ${total}. Verifiez la page Parc / Etat pour le detail.`
          : `Tous les appareils suivis sont en ligne (${totalOk}/${total}). Derniere activite compteur: ${fmtDate(lastCompteur)}.`}
      </div>
    </div>
  )
}

function Devices({ rows, canRun, canHealth, onRunAll, onHealth, onPointeuse, running }) {
  const [q, setQ] = useState('')
  const [type, setType] = useState('all')
  const [state, setState] = useState('all')
  const filtered = useMemo(() => rows.filter(r => {
    if (type !== 'all' && r.type.toLowerCase() !== type) return false
    if (state !== 'all' && (r.status || 'na') !== state) return false
    const hay = `${r.code} ${r.name} ${r.ipPort} ${r.machineNo} ${r.type}`.toLowerCase()
    return !q || hay.includes(q.toLowerCase())
  }), [rows, q, type, state])
  const counts = useMemo(() => ({ ok: rows.filter(r=>r.status==='ok').length, ko: rows.filter(r=>r.status==='ko').length, na: rows.filter(r=>!r.status || (r.status!=='ok'&&r.status!=='ko')).length }), [rows])
  return (
    <div className="stack">
      <div className="panel">
        <div className="panel-head">
          <div>
            <h2 className="panel-title">Parc des appareils</h2>
            <p className="panel-desc">Vue unifiee des compteurs et pointeuses avec leur etat, adresse reseau et derniere disponibilite.</p>
          </div>
          <div className="toolbar">
            {canRun && <button className="btn btn-secondary btn-sm" onClick={onPointeuse} disabled={!!running}>{running === 'pointeuse' ? <Spinner /> : <Icon name="finger" size={16} />} Verifier pointeuses</button>}
            {canHealth && <button className="btn btn-secondary btn-sm" onClick={onHealth} disabled={!!running}>{running === 'health' ? <Spinner /> : <Icon name="clock" size={16} />} Controler compteurs</button>}
            {canRun && <button className="btn btn-primary btn-sm" onClick={onRunAll} disabled={!!running}>{running === 'all' ? <Spinner /> : <Icon name="play" size={16} />} Tout lancer</button>}
            <a className="btn btn-secondary btn-sm" href={api.exportCsv('devices')}>Exporter CSV</a>
          </div>
        </div>
        <div className="panel-body" style={{paddingBottom:0}}>
          <div className="filters" style={{justifyContent:'space-between'}}>
            <div className="toolbar">
              <input className="input" style={{minWidth:280}} placeholder="Rechercher code, nom, IP..." value={q} onChange={e=>setQ(e.target.value)} />
              <select className="input" style={{minWidth:170}} value={type} onChange={e=>setType(e.target.value)}>
                <option value="all">Tous les types</option>
                <option value="compteur">Compteurs</option>
                <option value="pointeuse">Pointeuses</option>
              </select>
            </div>
            <div className="toolbar">
              {[['all','Tous',rows.length],['ok','En ligne',counts.ok],['ko','Hors ligne',counts.ko],['na','Inconnu',counts.na]].map(([v,l,n]) => (
                <button key={v} className={`filter-chip ${state===v?'active':''} ${v==='ko'&&n>0?'danger':''}`} onClick={()=>setState(v)}>{l} <span className="count">{n}</span></button>
              ))}
            </div>
          </div>
        </div>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Type</th><th>Code</th><th>Nom / Boutique</th><th>Adresse reseau</th><th>Chemin</th><th>Statut</th><th>Derniere fois en ligne</th><th>Dernier controle</th><th>Source</th></tr></thead>
            <tbody>
              {filtered.length === 0 ? <tr><td colSpan="9"><div className="empty">Aucun appareil ne correspond au filtre.</div></td></tr> : filtered.map(r => (
                <tr key={r.key} className={r.status==='ko' ? 'row-ko' : ''}>
                  <td><span className={`perm-tag ${r.type === 'Compteur' ? '' : 'green'}`}>{r.type}</span></td>
                  <td className="mono">{fmt(r.code)}</td>
                  <td className="cell-name">{fmt(r.name)}</td>
                  <td className="cell-ip">{fmt(r.ipPort)}</td>
                  <td className="small muted">{r.path === 'vpn' ? 'VPN / HQ' : r.path === 'public' ? 'IP publique' : '-'}</td>
                  <td><Pill status={r.status} /></td>
                  <td className="muted">{fmtDate(r.lastOn)}</td>
                  <td className="muted">{fmtDate(r.lastCheck)}</td>
                  <td className="muted">{fmt(r.source)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="panel-head" style={{borderTop:'1px solid var(--line)',borderBottom:'none',paddingTop:12,paddingBottom:12}}>
          <div className="small muted">{filtered.length} affiche(s) sur {rows.length} appareil(s)</div>
          {(q || type!=='all' || state!=='all') && <button className="btn btn-ghost btn-sm" onClick={()=>{setQ('');setType('all');setState('all')}}>Reinitialiser les filtres</button>}
        </div>
      </div>
    </div>
  )
}

function StatCard({ label, value, meta, icon, tone, sub }) {
  return (
    <div className="stat-card">
      <div className={`stat-icon ${tone || ''}`}><Icon name={icon} size={20} /></div>
      <div style={{minWidth:0}}>
        <div className="stat-label">{label}</div>
        <div className="stat-value-row"><div className="stat-value">{value}</div>{sub ? <div className="stat-sub">{sub}</div> : null}</div>
        <div className="stat-meta">{meta}</div>
      </div>
    </div>
  )
}

function Panel({ title, desc, action, children }) {
  return (
    <div className="panel">
      <div className="panel-head">
        <div><h2 className="panel-title">{title}</h2>{desc ? <p className="panel-desc">{desc}</p> : null}</div>
        {action ? <div>{action}</div> : null}
      </div>
      <div className={children?.type === 'div' && children?.props?.className === 'table-wrap' ? '' : 'panel-body'}>{children}</div>
    </div>
  )
}

function RunsTable({ runs, cols }) {
  const labels = { run_at: 'Date', period: 'Periode', ok_count: 'OK', ko_count: 'KO', total: 'Total' }
  if (!runs || runs.length === 0) return <div className="empty">Aucune execution enregistree.</div>
  return (
    <div className="table-wrap">
      <table className="table compact">
        <thead><tr>{cols.map(c => <th key={c}>{labels[c] || c}</th>)}</tr></thead>
        <tbody>{runs.map((r, i) => (
          <tr key={i}>
            {cols.map(c => {
              if (c === 'run_at') return <td key={c} className="muted">{fmtDate(r[c])}</td>
              if (c === 'period') return <td key={c} className="muted">{r.mode === 'custom' && r.start_date ? `${r.start_date} → ${r.end_date || r.start_date}` : (r.date_reference ? `J-? → ${r.date_reference}` : '-')}</td>
              if (c === 'ko_count') return <td key={c} style={{ color: Number(r[c]) > 0 ? '#dc2626' : undefined, fontWeight: Number(r[c]) > 0 ? 700 : undefined }}>{fmt(r[c] ?? 0)}</td>
              if (c === 'ok_count') return <td key={c} style={{ color: '#16a34a', fontWeight: 700 }}>{fmt(r[c] ?? 0)}</td>
              return <td key={c}>{fmt(r[c])}</td>
            })}
          </tr>
        ))}</tbody>
      </table>
    </div>
  )
}
function Compteurs({ status, rows, canRun, canHealth, onRun, onHealth, running, startDate, endDate, setStartDate, setEndDate }) {
  const summary = status?.compteur?.last_summary || {}
  const health = status?.compteur?.health || {}
  const h = health.last_summary || {}
  const maxDate = todayIso()
  const invalidRange = !!startDate && !!endDate && startDate > endDate
  function runCustom() {
    if (invalidRange) return
    const start = startDate || endDate
    const end = endDate || startDate
    if (!start && !end) { onRun({}); return }
    onRun({ startDate: start, endDate: end })
  }
  return (
    <div className="stack">
      <div className="stats-grid">
        <StatCard label="Derniere extraction" value={fmtDate(summary.run_at)} meta={summary.mode === 'custom' && summary.start_date ? `Periode: ${summary.start_date} → ${summary.end_date}` : `J-${fmt(summary.days_back ?? '?')} → ${fmt(summary.date_reference ?? '-')}`} icon="clock" tone="lavender" />
        <StatCard label="Compteurs OK" value={fmt(summary.ok_count ?? 0)} meta="Derniere extraction / rapport" icon="counter" tone="green" />
        <StatCard label="Compteurs KO" value={fmt(summary.ko_count ?? 0)} meta={Number(summary.ko_count) > 0 ? 'Action requise' : 'Aucune anomalie'} icon="alert" tone={Number(summary.ko_count) > 0 ? 'red' : 'green'} />
        <StatCard label="Controle horaire" value={fmt(h.ok_count ?? 0)} sub={`/ ${fmt(h.total ?? 0)}`} meta={`Dernier controle: ${fmtDate(h.run_at)}`} icon="clock" tone="lavender" />
      </div>

      <div className="panel">
        <div className="panel-head">
          <div>
            <h2 className="panel-title">Extraire une date ou une periode</h2>
            <p className="panel-desc">Choisissez une seule date ou une plage. Laissez vide pour utiliser la fenetre automatique configuree.</p>
          </div>
        </div>
        <div className="panel-body">
          <div className="filters">
            <label className="field"><span className="field-label">Date debut</span><input className="input" type="date" max={endDate || maxDate} value={startDate} onChange={e => setStartDate(e.target.value)} /></label>
            <label className="field"><span className="field-label">Date fin</span><input className="input" type="date" min={startDate || undefined} max={maxDate} value={endDate} onChange={e => setEndDate(e.target.value)} /></label>
            {canRun && <button className="btn btn-primary" onClick={runCustom} disabled={!!running || invalidRange}>{running === 'compteur' ? <Spinner /> : <Icon name="play" size={16} />} Extraire la selection</button>}
            {canRun && <button className="btn btn-secondary" onClick={() => { setStartDate(''); setEndDate(''); onRun({}) }} disabled={!!running}>Extraction auto</button>}
            {canHealth && <button className="btn btn-secondary" onClick={onHealth} disabled={!!running}>{running === 'health' ? <Spinner /> : <Icon name="clock" size={16} />} Controler maintenant</button>}
          </div>
          {invalidRange ? <div className="notice err" style={{marginTop:12}}>La date debut doit etre avant ou egale a la date fin.</div> : null}
          <div className="small muted" style={{marginTop:10}}>Astuce: pour une seule journee, remplissez seulement une date.</div>
        </div>
      </div>

      <Panel title="Etat des compteurs" desc="Statut reseau et derniere collecte par boutique / IP.">
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Code</th><th>Boutique</th><th>Adresse IP</th><th>Statut</th><th>Derniere fois en ligne</th><th>Dernier controle</th><th>Derniere erreur</th></tr></thead>
            <tbody>
              {rows.length === 0 ? <tr><td colSpan="7"><div className="empty">Aucun compteur configure.</div></td></tr> : rows.map(r => (
                <tr key={r.key}>
                  <td className="mono">{fmt(r.code)}</td>
                  <td className="cell-name">{fmt(r.name)}</td>
                  <td className="cell-ip">{fmt(r.ipPort)}</td>
                  <td><Pill status={r.status} /></td>
                  <td className="muted">{fmtDate(r.lastOn)}</td>
                  <td className="muted">{fmtDate(r.lastCheck)}</td>
                  <td style={{ color: r.lastError ? '#dc2626' : undefined, maxWidth: 320, overflow: 'hidden', textOverflow: 'ellipsis' }} title={r.lastError || ''}>{fmt(r.lastError)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>

      <Panel title="Historique des extractions" desc="Dernieres executions (automatiques et manuelles).">
        <RunsTable runs={status?.compteur?.runs || []} cols={['run_at','period','ok_count','ko_count','total']} />
      </Panel>
    </div>
  )
}

function Pointeuses({ status, rows, canRun, canHealth, onRun, onHealth, running }) {
  const summary = status?.pointeuse?.last_summary || {}
  return (
    <div className="stack">
      <div className="stats-grid">
        <StatCard label="Derniere verification" value={fmtDate(summary.run_at || status?.pointeuse?.last_run_at)} meta="Controle de connectivite horaire" icon="clock" tone="lavender" />
        <StatCard label="Pointeuses OK" value={fmt(summary.ok_count ?? 0)} meta="Joignables sur le reseau" icon="finger" tone="green" />
        <StatCard label="Pointeuses KO" value={fmt(summary.ko_count ?? 0)} meta={Number(summary.ko_count) > 0 ? 'Action requise - email envoye' : 'Aucune anomalie'} icon="alert" tone={Number(summary.ko_count) > 0 ? 'red' : 'green'} />
        <StatCard label="Total configure" value={fmt(summary.total ?? rows.length)} meta="Appareils de pointage uniques" icon="devices" tone="lavender" />
      </div>

      <Panel title="Etat des pointeuses" desc="Verification de connexion TCP (IP:port) toutes les heures; email automatique si une pointeuse est hors ligne."
        action={<div className="toolbar">{canRun && <button className="btn btn-primary btn-sm" onClick={onRun} disabled={!!running}>{running === 'pointeuse' ? <Spinner /> : <Icon name="play" size={16} />} Verification + extraction</button>}{canHealth && <button className="btn btn-secondary btn-sm" onClick={onHealth} disabled={!!running}>{running === 'pointeuse-health' ? <Spinner /> : <Icon name="clock" size={16} />} Controler maintenant</button>}</div>}>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Nom</th><th>IP : Port</th><th>N° machine</th><th>Statut</th><th>Dernier OK</th><th>Dernier KO</th><th>Dernier controle</th><th>Derniere erreur</th></tr></thead>
            <tbody>
              {rows.length === 0 ? <tr><td colSpan="8"><div className="empty">Aucune pointeuse configuree.</div></td></tr> : rows.map(r => (
                <tr key={r.key}>
                  <td className="cell-name">{fmt(r.name)}</td>
                  <td className="cell-ip">{fmt(r.ipPort)}</td>
                  <td className="mono">{fmt(r.machineNo)}</td>
                  <td><Pill status={r.status} />{r.dropped ? <div className="small" style={{ color: '#b45309', marginTop: 4, fontWeight: 600 }}>{r.dropped}</div> : null}</td>
                  <td className="muted">{fmtDate(r.lastOn)}</td>
                  <td className="muted">{fmtDate(r.lastOff)}</td>
                  <td className="muted">{fmtDate(r.lastCheck)}</td>
                  <td style={{ color: r.lastError ? '#dc2626' : undefined, maxWidth: 320, overflow: 'hidden', textOverflow: 'ellipsis' }} title={r.lastError || ''}>{fmt(r.lastError)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>
    </div>
  )
}

function Files({ outputs, onReload }) {
  const [selected, setSelected] = useState('latest')
  const [openMonths, setOpenMonths] = useState({})
  const [preview, setPreview] = useState(null)
  const [previewError, setPreviewError] = useState('')

  const latest = outputs?.latest || null
  const months = outputs?.months || []
  const root = outputs?.root || ''
  const allFolders = [latest, ...months.flatMap(m => m.days)].filter(Boolean)
  const current = allFolders.find(f => f.folder === selected) || latest || allFolders[0] || null

  useEffect(() => {
    if (!openMonths.__init && months.length) {
      setOpenMonths({ __init: true, [months[0].name]: true })
    }
  }, [months.length])

  async function openPreview(file) {
    setPreviewError(''); setPreview(null)
    try {
      const res = await fetch(api.outputFileUrl(current.folder, file.name, true), { credentials: 'same-origin' })
      const data = await res.json()
      if (!res.ok || data.ok === false) throw new Error(data.error || `HTTP ${res.status}`)
      setPreview({ name: file.name, content: data.content || '' })
    } catch (e) { setPreviewError(e.message) }
  }

  return (
    <div className="stack">
      <Panel title="Fichiers d'extraction compteurs" desc="Une seule extraction conserve par jour (la derniere), rangee dans un dossier par mois et annee (ex. Decembre 2026 / 2026-12-22) avec compteurs.txt et compteurs_KO.txt. Le dossier latest contient le fichier consomme par l'ERP."
        action={<button className="btn btn-secondary btn-sm" onClick={onReload}><Icon name="refresh" size={16} /> Rafraichir</button>}>
        <div className="toolbar" style={{ marginBottom: 12 }}>
          <span className="pill pill-ok">Compteurs uniquement</span>
          <span className="small muted mono" style={{ marginLeft: 'auto' }}>{root}</span>
        </div>
        <div className="explorer">
          <div className="explorer-side">
            <div className="small muted" style={{ marginBottom: 8, fontWeight: 700 }}>DOSSIERS</div>
            {latest ? (
              <button className={`explorer-item ${current?.folder === 'latest' ? 'active' : ''}`} onClick={() => { setSelected('latest'); setPreview(null) }}>
                <Icon name="folder" size={15} />
                <span>{latest.label}</span>
              </button>
            ) : null}
            {months.length === 0 ? <div className="small muted" style={{ marginTop: 8 }}>Aucun mois archive.</div> : months.map(m => (
              <div key={m.name}>
                <button className="explorer-item" onClick={() => setOpenMonths(p => ({ ...p, [m.name]: !p[m.name] }))}>
                  <Icon name="folder" size={15} />
                  <span>{m.label}</span>
                  <span className="small muted" style={{ marginLeft: 'auto' }}>{m.days.length}</span>
                </button>
                {openMonths[m.name] ? m.days.map(d => (
                  <button key={d.folder} className={`explorer-item explorer-sub ${current?.folder === d.folder ? 'active' : ''}`} onClick={() => { setSelected(d.folder); setPreview(null) }}>
                    <Icon name="folder" size={14} />
                    <span className="mono">{d.folder.split('/').pop()}</span>
                  </button>
                )) : null}
              </div>
            ))}
          </div>
          <div className="explorer-main">
            {current ? (
              <>
                <div className="toolbar" style={{ justifyContent: 'space-between', marginBottom: 10 }}>
                  <div><strong className="mono">{current.folder}</strong><div className="small muted">Cree le {fmtDate(current.created_at)}</div></div>
                  <span className="small muted">{current.files.length} fichier(s)</span>
                </div>
                <table className="table">
                  <thead><tr><th>Fichier</th><th>Taille</th><th>Modifie</th><th>Actions</th></tr></thead>
                  <tbody>
                    {current.files.map(f => (
                      <tr key={f.name}>
                        <td className="mono">{f.name}</td>
                        <td className="small muted">{Math.round((f.size || 0) / 1024 * 10) / 10} Ko</td>
                        <td className="small muted">{fmtDate(f.modified_at)}</td>
                        <td className="toolbar">
                          <button className="btn btn-ghost btn-sm" onClick={() => openPreview(f)}>Voir</button>
                          <a className="btn btn-secondary btn-sm" href={api.outputFileUrl(current.folder, f.name)}>Telecharger</a>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                {previewError ? <div className="notice err" style={{ marginTop: 10 }}>{previewError}</div> : null}
                {preview ? (
                  <div style={{ marginTop: 12 }}>
                    <div className="small muted" style={{ marginBottom: 6 }}>Apercu: <span className="mono">{preview.name}</span></div>
                    <pre className="file-preview">{preview.content}</pre>
                  </div>
                ) : null}
              </>
            ) : <div className="muted">Selectionnez un dossier.</div>}
          </div>
        </div>
      </Panel>
    </div>
  )
}

function Logs({ lines, alerts, loading, onRefresh, onAck }) {
  return (
    <div className="logs-stack">
      <Panel title="Alertes email enregistrees" desc="Historique des alertes, retours en ligne et resumes envoyes, conserve dans SQLite."
        action={<div className="toolbar"><button className="btn btn-secondary btn-sm" onClick={onRefresh} disabled={loading}>{loading ? <Spinner /> : <Icon name="refresh" size={16} />} Rafraichir</button><a className="btn btn-secondary btn-sm" href={api.exportCsv('alerts')}>Exporter CSV</a></div>}>
        <div className="history-list">
          {(!alerts || alerts.length === 0) ? <span className="muted">Aucune alerte enregistree.</span> : alerts.map(a => (
            <div key={a.id} className="history-item">
              <div className="history-top">
                <span className={`pill ${a.mail_ok ? 'pill-ok' : 'pill-bad'}`}>{a.mail_ok ? 'Email envoye' : 'Email non envoye'}</span>
                <span className="pill pill-na">{a.run_type}</span>
                <span className="muted">{a.sent_at}</span>
              </div>
              <div className="toolbar" style={{ justifyContent: 'space-between' }}>
                <strong>{a.title}</strong>
                {a.acknowledged_at
                  ? <span className="pill pill-ok">Acquitte par {a.acknowledged_by || '-'} · {fmtDate(a.acknowledged_at)}</span>
                  : (onAck ? <button className="btn btn-ghost btn-sm" onClick={() => onAck(a.id)}>Acquitter</button> : null)}
              </div>
              <div className="muted small">Destinataires: {(a.recipients || []).join(', ') || '-'}</div>
              {a.mail_error ? <div className="small" style={{color:'#b91c1c'}}>{a.mail_error}</div> : null}
            </div>
          ))}
        </div>
      </Panel>
      <Panel title="Journaux d'execution" desc="Derniers evenements enregistres par le systeme (extractions, controles, alertes).">
        <div className="log-viewer">
          {(!lines || lines.length === 0) ? <span className="muted">Aucun journal disponible.</span> : lines.map((line, i) => {
            let cls = 'log-line'
            if (line.includes('[KO]') || line.includes('[FATAL]') || line.includes('ERROR')) cls += ' ko'
            else if (line.includes('[OK]')) cls += ' ok'
            else if (line.includes('[WARN]')) cls += ' warn'
            return <div key={i} className={cls}>{line}</div>
          })}
        </div>
      </Panel>
    </div>
  )
}
function AdminPage({ currentUser, canRoles, onNotice, onError }) {
  const [loading, setLoading] = useState(true)
  const [users, setUsers] = useState([])
  const [roles, setRoles] = useState([])
  const [perms, setPerms] = useState([])
  const [saving, setSaving] = useState(false)
  const [draft, setDraft] = useState({ id:'', username:'', name:'', role:'viewer', active:true, password:'' })
  const [roleDraft, setRoleDraft] = useState({ id:'', name:'', description:'', permissions:[] })

  async function load() {
    try { setLoading(true); const d = await api.usersList(); const r = await api.rolesList(); setUsers(d.users||[]); setRoles(r.roles||d.roles||[]); setPerms(r.permissions||[]) }
    catch (e) { onError(e.message) } finally { setLoading(false) }
  }
  useEffect(() => { load() }, [])

  function editUser(u) { setDraft({ id:u.id, username:u.username, name:u.name, role:u.role, active:!!u.active, password:'' }) }
  function newUser() { setDraft({ id:'', username:'', name:'', role:(roles.find(r=>r.id==='viewer')?.id || roles[0]?.id || 'viewer'), active:true, password:'' }) }
  async function saveUser(e) {
    e.preventDefault(); setSaving(true); onError(''); onNotice('')
    try { await api.usersSave(draft); onNotice(draft.id ? 'Utilisateur mis a jour.' : 'Utilisateur cree.'); newUser(); await load() }
    catch (e2) { onError(e2.message) } finally { setSaving(false) }
  }
  async function removeUser(id) {
    if (!confirm('Supprimer cet utilisateur ?')) return
    try { await api.usersDelete(id); onNotice('Utilisateur supprime.'); await load() } catch (e) { onError(e.message) }
  }

  function editRole(r) { if (r.system) return; setRoleDraft({ id:r.id, name:r.name, description:r.description||'', permissions:r.permissions||[] }) }
  function newRole() { setRoleDraft({ id:'', name:'', description:'', permissions:['view'] }) }
  function togglePerm(p) { setRoleDraft(d => ({ ...d, permissions: d.permissions.includes(p) ? d.permissions.filter(x=>x!==p) : [...d.permissions, p] })) }
  async function saveRole(e) {
    e.preventDefault(); if (!canRoles) return; setSaving(true); onError(''); onNotice('')
    try { await api.rolesSave(roleDraft); onNotice(roleDraft.id ? 'Role mis a jour.' : 'Role cree.'); newRole(); await load() }
    catch (e2) { onError(e2.message) } finally { setSaving(false) }
  }
  async function removeRole(id) {
    if (!confirm('Supprimer ce role ? Les utilisateurs concernes passeront en Lecteur.')) return
    try { await api.rolesDelete(id); onNotice('Role supprime.'); await load() } catch (e) { onError(e.message) }
  }

  if (loading) return <div className="loading-block"><Spinner lg /> Chargement...</div>
  return (
    <div className="stack">
      <div className="settings-grid">
        <div className="panel">
          <div className="panel-head"><div><h2 className="panel-title">{draft.id ? 'Modifier utilisateur' : 'Nouvel utilisateur'}</h2><p className="panel-desc">Creez des comptes et assignez un role.</p></div><button className="btn btn-secondary btn-sm" onClick={newUser}><Icon name="plus" size={16}/> Nouveau</button></div>
          <div className="panel-body">
            <form className="form-grid" onSubmit={saveUser}>
              <Field label="Nom d'utilisateur"><input className="input" value={draft.username} onChange={e=>setDraft({...draft,username:e.target.value})} required placeholder="ex: operateur1" /></Field>
              <Field label="Nom complet"><input className="input" value={draft.name} onChange={e=>setDraft({...draft,name:e.target.value})} placeholder="Nom affiche" /></Field>
              <Field label="Role">
                <select className="input" value={draft.role} onChange={e=>setDraft({...draft,role:e.target.value})}>
                  {roles.map(r => <option key={r.id} value={r.id}>{r.name}</option>)}
                </select>
              </Field>
              <Field label={draft.id ? 'Nouveau mot de passe (optionnel)' : 'Mot de passe'} hint={draft.id ? 'Laisser vide pour conserver le mot de passe actuel.' : 'Minimum 8 caracteres.'}>
                <input className="input" type="password" value={draft.password} onChange={e=>setDraft({...draft,password:e.target.value})} placeholder={draft.id?'********':''} required={!draft.id} />
              </Field>
              <div className="field full">
                <label className="check"><input type="checkbox" checked={!!draft.active} onChange={e=>setDraft({...draft,active:e.target.checked})} /><span>Compte actif</span></label>
              </div>
              <div className="field full toolbar">
                <button className="btn btn-primary" disabled={saving}>{saving ? <Spinner/> : <Icon name="check" size={16}/>} Enregistrer</button>
                {draft.id ? <span className="muted small">Modification de: <strong>{draft.username}</strong></span> : null}
              </div>
            </form>
          </div>
        </div>

        <div className="panel">
          <div className="panel-head"><div><h2 className="panel-title">Roles & permissions</h2><p className="panel-desc">Les roles systeme sont fixes. {canRoles ? 'Vous pouvez creer des roles personnalises.' : 'Seul un admin peut modifier les roles.'}</p></div>{canRoles && <button className="btn btn-secondary btn-sm" onClick={newRole}><Icon name="plus" size={16}/> Nouveau role</button>}</div>
          <div className="panel-body">
            <div className="role-grid">
              {roles.map(r => (
                <div className="role-card" key={r.id}>
                  <div style={{display:'flex',justifyContent:'space-between',gap:8,alignItems:'flex-start'}}>
                    <h4>{r.name}</h4>
                    {r.system ? <span className="perm-tag muted">Systeme</span> : (canRoles && <div className="inline-actions">
                      <button className="btn-ghost btn-sm" onClick={()=>editRole(r)}>Modifier</button>
                      <button className="btn-ghost btn-sm" onClick={()=>removeRole(r.id)} style={{color:'#dc2626'}}>Suppr.</button>
                    </div>)}
                  </div>
                  <p>{r.description || 'Role personnalise'}</p>
                  <div className="perm-list">
                    {(r.permissions||[]).includes('*') ? <span className="perm-tag">Acces complet</span> : (r.permissions||[]).map(p => <span key={p} className="perm-tag green">{permLabel(p)}</span>)}
                    {(!r.permissions || r.permissions.length===0) && <span className="perm-tag muted">Aucune permission</span>}
                  </div>
                </div>
              ))}
            </div>

            {canRoles && (
              <form onSubmit={saveRole} style={{marginTop:18,borderTop:'1px solid var(--line)',paddingTop:18}}>
                <div className="section-label" style={{marginBottom:10,fontWeight:800,color:'var(--primary)'}}>{roleDraft.id ? 'Modifier le role personnalise' : 'Creer un role personnalise'}</div>
                <div className="form-grid">
                  <Field label="Nom du role"><input className="input" value={roleDraft.name} onChange={e=>setRoleDraft({...roleDraft,name:e.target.value})} placeholder="Ex: Superviseur" required /></Field>
                  <Field label="Description"><input className="input" value={roleDraft.description} onChange={e=>setRoleDraft({...roleDraft,description:e.target.value})} placeholder="Description courte" /></Field>
                  <div className="field full">
                    <span className="field-label">Permissions</span>
                    <div className="check-grid" style={{gridTemplateColumns:'repeat(2,minmax(0,1fr))'}}>
                      {perms.map(p => <label className="check" key={p}><input type="checkbox" checked={roleDraft.permissions.includes(p)} onChange={()=>togglePerm(p)} /><span><strong>{permLabel(p)}</strong><div className="small muted">{p}</div></span></label>)}
                    </div>
                  </div>
                  <div className="field full"><button className="btn btn-primary" disabled={saving}>{saving ? <Spinner/> : <Icon name="check" size={16}/>} Enregistrer le role</button></div>
                </div>
              </form>
            )}
          </div>
        </div>
      </div>

      <div className="panel">
        <div className="panel-head"><div><h2 className="panel-title">Utilisateurs</h2><p className="panel-desc">Gerez les comptes ayant acces a la plateforme.</p></div></div>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Utilisateur</th><th>Nom</th><th>Role</th><th>Statut</th><th>Derniere connexion</th><th>Actions</th></tr></thead>
            <tbody>
              {users.map(u => (
                <tr key={u.id}>
                  <td className="mono">{u.username}</td>
                  <td style={{fontWeight:600}}>{u.name || '-'}</td>
                  <td><span className="perm-tag">{u.role_name || u.role}</span></td>
                  <td>{u.active ? <span className="pill pill-ok">Actif</span> : <span className="pill pill-na">Inactif</span>}</td>
                  <td className="muted">{fmtDate(u.last_login)}</td>
                  <td>
                    <div className="inline-actions">
                      <button className="btn btn-secondary btn-sm" onClick={()=>editUser(u)}>Modifier</button>
                      <button className="btn btn-secondary btn-sm" onClick={()=>removeUser(u.id)} disabled={u.id===currentUser.id} style={{color: u.id===currentUser.id ? undefined : '#dc2626'}}>Supprimer</button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}

function permLabel(p) {
  return ({view:'Voir le dashboard', run:'Lancer extractions', health:'Controle horaire', logs:'Voir journaux', settings:'Modifier parametres', manage_users:'Gerer utilisateurs', manage_roles:'Gerer roles'})[p] || p
}
function normalizeSettings(cfg) {
  const c = cfg || {}
  const smtp = c.smtp || {}
  return {
    timezone: c.timezone || 'auto',
    smtp: {
      host: smtp.host || '',
      port: smtp.port ?? 587,
      encryption: smtp.encryption || 'tls',
      username: smtp.username || '',
      password: '',
      password_set: !!smtp.password_set,
      from_email: smtp.from_email || '',
      from_name: smtp.from_name || 'Monitoring Compteurs/Pointeuses',
      to: Array.isArray(smtp.to) ? smtp.to.join('\n') : (smtp.to || ''),
      timeout: smtp.timeout ?? 20,
    },
    alerts: {
      notify_recovery: c.alerts?.notify_recovery ?? true,
      repeat_offline_minutes: c.alerts?.repeat_offline_minutes ?? 60,
      suppress_when_network_down: c.alerts?.suppress_when_network_down ?? true,
      retention_days: c.alerts?.retention_days ?? 30,
    },
    compteur: { enabled: c.compteur?.enabled ?? true, days_back: c.compteur?.days_back ?? 7 },
    hourly_check: {
      enabled: c.hourly_check?.enabled ?? true,
      send_alerts: c.hourly_check?.send_alerts ?? true,
      send_hourly_summary: c.hourly_check?.send_hourly_summary ?? false,
    },
    hourly_pointeuse_check: {
      enabled: c.hourly_pointeuse_check?.enabled ?? true,
      send_alerts: c.hourly_pointeuse_check?.send_alerts ?? true,
      send_hourly_summary: c.hourly_pointeuse_check?.send_hourly_summary ?? false,
    },
    pointeuse: {
      enabled: c.pointeuse?.enabled ?? true,
      extract_on_check: c.pointeuse?.extract_on_check ?? true,
      days_back: c.pointeuse?.days_back ?? 7,
      connect_timeout: c.pointeuse?.connect_timeout ?? 5,
    },
  }
}
function isSmtpReady(s) {
  const m = s?.smtp || {}
  return !!(m.host && m.from_email && String(m.to || '').trim() && (m.password_set || m.password))
}

function Settings({ settings, setSettings, loading, onReload, saving, setSaving, testingMail, setTestingMail, setNotice, setError, dbStats, onBackup, onPrune, backups, running }) {
  if (loading && !settings) return <div className="panel"><div className="loading-block"><Spinner lg /> Chargement de la configuration...</div></div>
  if (!settings) return <div className="panel"><div className="panel-body">Configuration indisponible. <button className="btn btn-secondary btn-sm" onClick={onReload} style={{marginLeft:8}}>Reessayer</button></div></div>
  const s = settings
  const set = (path, value) => {
    setSettings(prev => {
      const next = structuredClone(prev)
      let cur = next
      for (let i = 0; i < path.length - 1; i++) cur = cur[path[i]]
      cur[path[path.length - 1]] = value
      return next
    })
  }
  const payload = () => ({ timezone: s.timezone, smtp: { ...s.smtp, to: s.smtp.to }, alerts: { ...s.alerts }, compteur: { ...s.compteur }, hourly_check: { ...s.hourly_check }, hourly_pointeuse_check: { ...s.hourly_pointeuse_check }, pointeuse: { ...s.pointeuse } })

  async function save() {
    setSaving(true); setError(''); setNotice('')
    try { const res = await api.settingsSave(payload()); setSettings(normalizeSettings(res.config)); setNotice('Configuration enregistree.') }
    catch (e) { setError(e.message) } finally { setSaving(false) }
  }
  async function testMail() {
    setTestingMail(true); setError(''); setNotice('')
    try {
      const saveRes = await api.settingsSave(payload())
      setSettings(normalizeSettings(saveRes.config))
      const res = await api.testMail({})
      if (res.ok) setNotice('Configuration enregistree et email de test envoye.')
      else setError(`Echec du test SMTP: ${res.result?.error || 'erreur inconnue'}`)
    } catch (e) { setError(e.message) } finally { setTestingMail(false) }
  }

  const smtpReady = isSmtpReady(s)
  return (
    <div className="settings-layout">
      <div className="panel">
        <div className="panel-head">
          <div><h2 className="panel-title">Base de donnees</h2><p className="panel-desc">Stockage SQLite reel pour les utilisateurs, extractions, alertes et historique.</p></div>
          <div className="toolbar">{dbStats ? <span className="pill pill-ok">SQLite actif</span> : <span className="pill pill-na">Indisponible</span>}
            <button className="btn btn-secondary btn-sm" onClick={onBackup} disabled={!!running}>{running === 'backup' ? <Spinner /> : 'Sauvegarder maintenant'}</button>
            <button className="btn btn-ghost btn-sm" onClick={onPrune} disabled={!!running}>{running === 'prune' ? <Spinner /> : 'Nettoyer anciennes donnees'}</button>
          </div>
        </div>
        <div className="panel-body">
          {dbStats ? (
            <>
              <div className="small muted" style={{marginBottom:10}}>Fichier: {dbStats.file}</div>
              <div className="db-stats">
                {Object.entries(dbStats.tables || {}).map(([k,v]) => <div key={k} className="db-stat"><span>{k}</span><strong>{v}</strong></div>)}
              </div>
              {backups.length > 0 && <div className="small muted" style={{marginTop:10}}>Derniere sauvegarde: {fmtDate(backups[0].created_at)} ({fmt(backups[0].file)}) — {backups.length} archive(s) conservees (quotidienne 03:05, 14 jours).</div>}
            </>
          ) : <div className="muted">Aucune statistique disponible.</div>}
        </div>
      </div>

      <div className="panel">
        <div className="panel-head">
          <div><h2 className="panel-title">Parametres generaux</h2><p className="panel-desc">Regles d'extraction, horaires et comportement de surveillance.</p></div>
        </div>
        <div className="panel-body">
          <div className="form-grid">
            <Field label="Fuseau horaire" hint="Maroc AUTO : suit automatiquement l'heure systeme (GMT+0 / GMT+1)."><input className="input" value="auto — Maroc AUTO" readOnly /></Field>
            <Field label="Delai entre rappels KO (minutes)" hint="Evite le spam d'alertes pour un device toujours hors ligne."><input className="input" type="number" min="1" value={s.alerts.repeat_offline_minutes} onChange={e => set(['alerts', 'repeat_offline_minutes'], Number(e.target.value))} /></Field>
            <Field label="Retention des donnees (jours)" hint="Purge automatique quotidienne des runs, alertes et sorties (03:05)."><input className="input" type="number" min="1" value={s.alerts.retention_days} onChange={e => set(['alerts', 'retention_days'], Number(e.target.value))} /></Field>
            <Field label="Suspendre les alertes si reseau/VPN down" hint="Evite les faux KO quand le tunnel HQ ou le port forwarding est coupé."><select className="input" value={s.alerts.suppress_when_network_down ? '1' : '0'} onChange={e => set(['alerts', 'suppress_when_network_down'], e.target.value === '1')}><option value="1">Oui (recommande)</option><option value="0">Non</option></select></Field>
            <Field label="Compteurs: fenetre d'extraction (jours)"><input className="input" type="number" min="1" value={s.compteur.days_back} onChange={e => set(['compteur', 'days_back'], Number(e.target.value))} /></Field>
            <Field label="Pointeuses: fenetre d'extraction (jours)"><input className="input" type="number" min="1" value={s.pointeuse.days_back} onChange={e => set(['pointeuse', 'days_back'], Number(e.target.value))} /></Field>
            <Field label="Pointeuses: timeout connexion (secondes)"><input className="input" type="number" min="1" value={s.pointeuse.connect_timeout} onChange={e => set(['pointeuse', 'connect_timeout'], Number(e.target.value))} /></Field>
          </div>
          <div style={{height:16}} />
          <div className="section-label" style={{fontWeight:800,color:'#4b3f66',marginBottom:10}}>Comportement</div>
          <div className="check-grid">
            <label className="check"><input type="checkbox" checked={!!s.alerts.notify_recovery} onChange={e => set(['alerts', 'notify_recovery'], e.target.checked)} /><span>Envoyer un email quand un device revient en ligne</span></label>
            <label className="check"><input type="checkbox" checked={!!s.compteur.enabled} onChange={e => set(['compteur', 'enabled'], e.target.checked)} /><span>Activer la surveillance des compteurs</span></label>
            <label className="check"><input type="checkbox" checked={!!s.hourly_check.enabled} onChange={e => set(['hourly_check', 'enabled'], e.target.checked)} /><span>Verifier que chaque compteur est en ligne toutes les heures</span></label>
            <label className="check"><input type="checkbox" checked={!!s.hourly_check.send_alerts} onChange={e => set(['hourly_check', 'send_alerts'], e.target.checked)} /><span>Envoyer un email hors ligne / retour en ligne</span></label>
            <label className="check"><input type="checkbox" checked={!!s.hourly_check.send_hourly_summary} onChange={e => set(['hourly_check', 'send_hourly_summary'], e.target.checked)} /><span>Envoyer un resume horaire complet par email</span></label>
            <label className="check"><input type="checkbox" checked={!!s.hourly_pointeuse_check.enabled} onChange={e => set(['hourly_pointeuse_check', 'enabled'], e.target.checked)} /><span>Verifier que chaque pointeuse est en ligne toutes les heures</span></label>
            <label className="check"><input type="checkbox" checked={!!s.hourly_pointeuse_check.send_alerts} onChange={e => set(['hourly_pointeuse_check', 'send_alerts'], e.target.checked)} /><span>Envoyer un email hors ligne / retour en ligne pour les pointeuses</span></label>
            <label className="check"><input type="checkbox" checked={!!s.pointeuse.enabled} onChange={e => set(['pointeuse', 'enabled'], e.target.checked)} /><span>Activer la surveillance des pointeuses</span></label>
            <label className="check"><input type="checkbox" checked={!!s.pointeuse.extract_on_check} onChange={e => set(['pointeuse', 'extract_on_check'], e.target.checked)} /><span>Tenter l'extraction des pointages lorsqu'une pointeuse est joignable</span></label>
          </div>
        </div>
      </div>

      <div className="panel">
        <div className="panel-head">
          <div><h2 className="panel-title">Alertes email (SMTP)</h2><p className="panel-desc">Derniere etape de configuration. Requis pour recevoir les alertes lorsqu'un compteur/pointeuse est hors ligne.</p></div>
          <div>{smtpReady ? <span className="pill pill-ok">Configure</span> : <span className="pill pill-na">A configurer</span>}</div>
        </div>
        <div className="panel-body">
          <div className="form-grid">
            <Field label="Serveur SMTP"><input className="input" value={s.smtp.host} onChange={e => set(['smtp','host'], e.target.value)} placeholder="smtp.office365.com" /></Field>
            <Field label="Port"><input className="input" type="number" value={s.smtp.port} onChange={e => set(['smtp','port'], Number(e.target.value))} /></Field>
            <Field label="Chiffrement">
              <select className="input" value={s.smtp.encryption} onChange={e => set(['smtp','encryption'], e.target.value)}>
                <option value="tls">TLS / STARTTLS (587)</option>
                <option value="ssl">SSL (465)</option>
                <option value="none">Aucun (25)</option>
              </select>
            </Field>
            <Field label="Timeout (secondes)"><input className="input" type="number" min="5" value={s.smtp.timeout} onChange={e => set(['smtp','timeout'], Number(e.target.value))} /></Field>
            <Field label="Nom d'utilisateur"><input className="input" value={s.smtp.username} onChange={e => set(['smtp','username'], e.target.value)} autoComplete="off" placeholder="utilisateur@domaine.com" /></Field>
            <Field label="Mot de passe" hint={s.smtp.password_set ? 'Mot de passe deja enregistre. Laisser vide pour conserver.' : 'Saisir le mot de passe SMTP.'}><input className="input" type="password" value={s.smtp.password} onChange={e => set(['smtp','password'], e.target.value)} autoComplete="new-password" placeholder={s.smtp.password_set ? '******** (conserve)' : 'Mot de passe'} /></Field>
            <Field label="Adresse expediteur (From)"><input className="input" value={s.smtp.from_email} onChange={e => set(['smtp','from_email'], e.target.value)} placeholder="monitoring@domaine.com" /></Field>
            <Field label="Nom expediteur"><input className="input" value={s.smtp.from_name} onChange={e => set(['smtp','from_name'], e.target.value)} /></Field>
            <Field label="Destinataires" hint="Un email par ligne, ou separes par virgule." full><textarea className="input" value={s.smtp.to} onChange={e => set(['smtp','to'], e.target.value)} placeholder={"admin@domaine.com\nit@domaine.com"} /></Field>
          </div>
          <div className="callout" style={{marginTop:16}}>
            <strong>Astuce:</strong> apres enregistrement, utilisez le test SMTP pour confirmer la livraison avant de compter sur les alertes automatiques.
          </div>
        </div>
        <div className="panel-head" style={{borderTop:'1px solid var(--line)', borderBottom:'none'}}>
          <div className="muted small">La configuration est sauvegardee dans <code>config.local.php</code>.</div>
          <div className="toolbar">
            <button className="btn btn-primary" onClick={save} disabled={saving || testingMail}>{saving ? <Spinner /> : <Icon name="check" size={16}/>} Enregistrer</button>
            <button className="btn btn-secondary" onClick={testMail} disabled={saving || testingMail}>{testingMail ? <Spinner /> : <Icon name="refresh" size={16}/>} Enregistrer et tester</button>
          </div>
        </div>
      </div>
    </div>
  )
}

function Field({ label, hint, children, full }) {
  return (
    <label className={`field ${full ? 'full' : ''}`}>
      <span className="field-label">{label}</span>
      {children}
      {hint ? <span className="field-hint">{hint}</span> : null}
    </label>
  )
}
function DeviceManager({ data, onReload, canEdit, onNotice, onError }) {
  const [tab, setTab] = useState('compteur')
  const [draft, setDraft] = useState({ type:'compteur', code:'', name:'', ip:'', port:80, machineNo:'' })
  const [busy, setBusy] = useState(false)
  const [probe, setProbe] = useState(null)
  const [emailMap, setEmailMap] = useState(null)
  const [emailDraft, setEmailDraft] = useState({})
  const [savingEmails, setSavingEmails] = useState(false)
  const [timeSync, setTimeSync] = useState(null)
  const [syncBusy, setSyncBusy] = useState('')

  const rows = tab === 'compteur' ? (data?.compteurs || []) : (data?.pointeuses || [])
  const tsDevices = timeSync?.devices || {}
  function tsKey(x) { return `${x.ip || ''}:${x.port || 4370}|${x.machineNo || ''}` }
  function tsInfo(x) { return tsDevices[tsKey(x)] || null }

  async function loadStoreEmails() {
    try {
      const d = await api.storeEmailsList()
      setEmailMap(d)
      const next = {}
      for (const x of (d.devices || [])) next[x.id] = x.email || ''
      setEmailDraft(next)
    } catch (err) { onError(err.message) }
  }
  async function loadTimeSync() {
    try { setTimeSync(await api.pointeuseTimeSyncStatus()) } catch (err) { onError(err.message) }
  }
  async function runTimeSync(id, force) {
    const key = id || 'all'
    setSyncBusy(key)
    try {
      const d = await api.pointeuseTimeSyncRun(id ? { id, force } : { force })
      onNotice(`Heure pointeuse : ${d.counts?.synced || 0} synchronisee(s), ${d.counts?.ok || 0} correcte(s), ${d.counts?.failed || 0} echec(s).`)
      await loadTimeSync(); await onReload()
    } catch (err) { onError(err.message) } finally { setSyncBusy('') }
  }
  useEffect(() => { if (tab === 'pointeuse') { loadStoreEmails(); loadTimeSync() } }, [tab])
  async function saveStoreEmails(e) {
    e.preventDefault()
    setSavingEmails(true)
    try {
      const overrides = {}
      for (const x of (emailMap?.devices || [])) overrides[x.id] = emailDraft[x.id] || ''
      const d = await api.storeEmailsSave({ device_overrides: overrides })
      onNotice(d.message || 'Emails boutiques enregistres.')
      await loadStoreEmails()
      await onReload()
    } catch (err) { onError(err.message) } finally { setSavingEmails(false) }
  }

  function switchTab(t) {
    setTab(t); setProbe(null)
    setDraft({ type:t, code:'', name:'', ip:'', port:t==='compteur'?80:4370, machineNo:'' })
  }
  function edit(row) {
    setProbe(null)
    setDraft({
      type:tab,
      code:tab==='compteur' ? row.code : '',
      id:tab==='pointeuse' ? row.id : '',
      name:row.name || '',
      ip:row.ip || '',
      port:row.port || (tab==='compteur'?80:4370),
      machineNo:row.machineNo || '',
    })
  }
  function reset() { setProbe(null); switchTab(tab) }

  async function save(e) {
    e.preventDefault()
    setBusy(true)
    try {
      const d = await api.devicesManageSave(draft)
      setProbe(d.probe || null)
      onNotice(d.message || 'Appareil enregistre.')
      reset()
      await onReload()
    } catch (err) { onError(err.message) } finally { setBusy(false) }
  }
  async function remove(row) {
    if (!window.confirm(`Supprimer ${row.name || row.code || row.id} (${row.ip}:${row.port}) ?`)) return
    setBusy(true)
    try {
      const payload = tab === 'compteur' ? { type:'compteur', code:row.code } : { type:'pointeuse', id:row.id }
      const d = await api.devicesManageDelete(payload)
      onNotice(d.message || 'Appareil supprime.')
      await onReload()
    } catch (err) { onError(err.message) } finally { setBusy(false) }
  }

  return (
    <div className="stack">
      <Panel title="Gestion des appareils (Ajouter / Modifier / Supprimer)" desc="Ajoutez ou modifiez un compteur ou une pointeuse : nom, IP et port. La verification UP/DOWN teste uniquement le port (TCP), sans faire d'extraction."
        action={<button className="btn btn-secondary btn-sm" onClick={onReload}><Icon name="refresh" size={16} /> Rafraichir</button>}>
        <div className="toolbar" style={{ marginBottom: 14 }}>
          <button className={`filter-chip ${tab==='compteur'?'active':''}`} onClick={()=>switchTab('compteur')}>Compteurs ({data?.compteurs?.length || 0})</button>
          <button className={`filter-chip ${tab==='pointeuse'?'active':''}`} onClick={()=>switchTab('pointeuse')}>Pointeuses ({data?.pointeuses?.length || 0})</button>
        </div>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>{tab==='compteur'?'Code':'ID'}</th><th>Nom / Boutique</th><th>IP</th><th>Port</th><th>Statut</th>{tab==='pointeuse' ? <th>Email boutique</th> : null}{tab==='pointeuse' ? <th>Heure pointeuse</th> : null}<th>Origine</th>{canEdit ? <th>Actions</th> : null}</tr></thead>
            <tbody>
              {rows.map(r => (
                <tr key={tab==='compteur' ? r.code : (r.id || r.ip + ':' + r.port)}>
                  <td className="mono">{tab==='compteur' ? r.code : (r.machineNo || r.id)}</td>
                  <td className="cell-name">{fmt(r.name)}</td>
                  <td className="cell-ip">{fmt(r.ip)}</td>
                  <td className="mono">{r.port}</td>
                  <td className="small">{(() => { if (r.status === 'ok') return <span className="pill pill-ok">En ligne</span>; if (r.status === 'ko') return <span className="pill pill-ko" title={fmt(r.last_error)}>Hors ligne{r.last_error ? ' (' + fmt(r.last_error) + ')' : ''}</span>; return <span className="pill pill-na">En attente de controle</span>; })()}</td>
                  {tab==='pointeuse' ? <td className="small">{r.excluded ? <span className="pill pill-na">Exclu (pas de mail boutique)</span> : (r.email ? <span className="pill pill-ok">{r.email}</span> : <span className="pill pill-na">Non relie</span>)}</td> : null}
                  {tab==='pointeuse' ? <td className="small">{(() => { if (r.status === 'ko') return <span className="pill pill-ko" title={fmt(r.last_error)}>Hors ligne{r.last_error ? ' (' + fmt(r.last_error) + ')' : ''}</span>; const t = tsInfo(r); if (!t || !t.device_time) return <span className="pill pill-na">{r.status === 'ok' ? 'En ligne (heure non lue)' : 'En attente de controle'}</span>; const d = t.drift_seconds; const ok = d !== null && Math.abs(d) <= (timeSync?.settings?.max_drift_seconds || 60); return <span className={`pill ${ok ? 'pill-ok' : 'pill-ko'}`} title={fmt(t.error)}>{fmt(t.device_time)} ({d === null ? '?' : (d > 0 ? '+' : '') + d + 's'})</span> })()}</td> : null}
                  <td className="small muted">{fmt(r.source || 'fichier')}</td>
                  {canEdit ? <td className="toolbar">
                    <button className="btn btn-ghost btn-sm" onClick={()=>edit(r)}>Modifier</button>
                    <button className="btn btn-ghost btn-sm" style={{color:'#dc2626'}} onClick={()=>remove(r)}>Supprimer</button>
                  </td> : null}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>

      {tab === 'pointeuse' && emailMap ? <Panel title="Notifications pointeuses : email par boutique" desc={`Quand une pointeuse passe hors ligne, un mail part a ${fmt(emailMap.admin_email, 'h.erziki@safari.ma')} et a l'email de la boutique. Quand elle revient en ligne, un message de confirmation ("Merci, la pointeuse fonctionne et est connectee") est envoye a la boutique et a l'administrateur. Seules les pointeuses sont concernees, pas les compteurs.`}
        action={<button className="btn btn-secondary btn-sm" onClick={loadStoreEmails}><Icon name="refresh" size={16} /> Rafraichir</button>}>
        {!emailMap.enabled ? <p className="small muted">Notifications par boutique desactivees dans les parametres.</p> : null}
        <form onSubmit={saveStoreEmails}>
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Pointeuse</th><th>IP:Port</th><th>Email boutique</th></tr></thead>
              <tbody>
                {(emailMap.devices || []).map(x => (
                  <tr key={x.id}>
                    <td className="cell-name">{fmt(x.name)} {x.excluded ? <span className="pill pill-na">Exclu</span> : null}</td>
                    <td className="mono small">{fmt(x.ip)}:{x.port}</td>
                    <td><input className="input" type="email" value={emailDraft[x.id] ?? ''} onChange={e=>setEmailDraft({...emailDraft,[x.id]:e.target.value})} placeholder="boutique@safari.ma" style={{minWidth:240}} disabled={!!x.excluded} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {canEdit ? <div className="toolbar" style={{marginTop:14}}>
            <button className="btn btn-primary" disabled={savingEmails}>{savingEmails ? <Spinner /> : <Icon name="check" size={16} />} Enregistrer les emails boutiques</button>
          </div> : null}
        </form>
      </Panel> : null}

      {tab === 'pointeuse' && timeSync ? <Panel title="Heure des pointeuses (detection + synchronisation)" desc={`L'heure de chaque pointeuse est lue via le protocole ZKTeco et comparee a l'heure du serveur (${fmt(timeSync.server_time)}). Si l'ecart depasse ${timeSync.settings?.max_drift_seconds || 60} secondes, l'heure est corrigee automatiquement lors du controle horaire. Verification manuelle ci-dessous.`}
        action={<button className="btn btn-secondary btn-sm" disabled={!!syncBusy} onClick={()=>runTimeSync(null, true)}>{syncBusy === 'all' ? <Spinner /> : <Icon name="refresh" size={16} />} Verifier & synchroniser toutes</button>}>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Pointeuse</th><th>IP:Port</th><th>Heure pointeuse</th><th>Ecart</th><th>Derniere action</th>{canEdit ? <th>Action</th> : null}</tr></thead>
            <tbody>
              {(data?.pointeuses || []).map(x => {
                const t = tsInfo(x)
                const d = t?.drift_seconds
                const ok = d !== null && d !== undefined && Math.abs(d) <= (timeSync.settings?.max_drift_seconds || 60)
                return <tr key={x.id || x.ip + ':' + x.port}>
                  <td className="cell-name">{fmt(x.name)}</td>
                  <td className="mono small">{fmt(x.ip)}:{x.port}</td>
                  <td className="mono small">{fmt(t?.device_time)}</td>
                  <td className="small">{d === null || d === undefined ? '-' : <span className={`pill ${ok ? 'pill-ok' : 'pill-ko'}`}>{(d > 0 ? '+' : '') + d + 's'}</span>}</td>
                  <td className="small muted">{fmt(t?.action || '-')} {t?.error ? `(${fmt(t.error)})` : ''}</td>
                  {canEdit ? <td><button className="btn btn-ghost btn-sm" disabled={!!syncBusy} onClick={()=>runTimeSync(x.id, true)}>{syncBusy === x.id ? <Spinner /> : 'Sync'}</button></td> : null}
                </tr>
              })}
            </tbody>
          </table>
        </div>
      </Panel> : null}

      {canEdit ? <Panel title={draft.code || draft.id ? 'Modifier un appareil' : 'Ajouter un appareil'} desc="Le bouton Enregistrer teste aussi l'ouverture du port (TCP) et affiche le resultat.">
        <form onSubmit={save} className="form-grid">
          <Field label="Type"><select className="input" value={tab} onChange={e=>switchTab(e.target.value)}><option value="compteur">Compteur</option><option value="pointeuse">Pointeuse</option></select></Field>
          {tab === 'compteur'
            ? <Field label="Code compteur" hint="Ex: CPBC1_001 (identifiant dans le fichier ERP)"><input className="input" value={draft.code} onChange={e=>setDraft({...draft,code:e.target.value})} placeholder="CPBC1_..." required /></Field>
            : <Field label="Numero machine" hint="MachineNo ZKTeco (optionnel)"><input className="input" value={draft.machineNo} onChange={e=>setDraft({...draft,machineNo:e.target.value})} placeholder="Ex: 1" /></Field>}
          <Field label="Nom / Boutique"><input className="input" value={draft.name} onChange={e=>setDraft({...draft,name:e.target.value})} placeholder="Nom du magasin" required /></Field>
          <Field label="Adresse IP"><input className="input" value={draft.ip} onChange={e=>setDraft({...draft,ip:e.target.value})} placeholder="192.168.1.10" required /></Field>
          <Field label="Port" hint="Compteur: 80 (ou port HTTP configure), Pointeuse: 4370"><input className="input" type="number" min="1" max="65535" value={draft.port} onChange={e=>setDraft({...draft,port:Number(e.target.value)})} required /></Field>
          <div className="field full toolbar">
            <button className="btn btn-primary" disabled={busy}>{busy ? <Spinner /> : <Icon name="check" size={16} />} Enregistrer</button>
            <button type="button" className="btn btn-secondary" onClick={reset}>Annuler</button>
            {probe ? <span className={`pill ${probe.ok ? 'pill-ok' : 'pill-ko'}`}>Port {probe.ok ? 'OUVERT' : 'FERME'} ({probe.ms} ms)</span> : null}
          </div>
        </form>
      </Panel> : null}
    </div>
  )
}

function Registry({ registry, onReload, canEdit, onNotice, onError }) {
  const [type, setType] = useState('pointeuse')
  const [q, setQ] = useState('')
  const [filter, setFilter] = useState('all')
  const [draft, setDraft] = useState({ id:'', type:'pointeuse', city:'', store:'', installed:true, receiving:true, problem:'', comment:'', planned_fix_date:'', ip:'', port:4370, machineNo:'', code:'' })
  const [busy, setBusy] = useState(false)
  const items = (registry?.registry?.[type === 'pointeuse' ? 'pointeuses' : 'compteurs'] || [])
  const filtered = useMemo(() => items.filter(x => {
    const hay = `${x.city} ${x.store} ${x.problem} ${x.comment} ${x.ip} ${x.machineNo} ${x.code}`.toLowerCase()
    if (q && !hay.includes(q.toLowerCase())) return false
    if (filter === 'installed' && !x.installed) return false
    if (filter === 'not_installed' && x.installed) return false
    if (filter === 'problem' && (!x.problem || x.problem === 'RAS')) return false
    if (filter === 'employee_off' && !(x.comment || '').toLowerCase().includes('employ')) return false
    return true
  }), [items, q, filter])

  function edit(x) { setDraft({ ...x, type, port: Number(x.port || 4370) }) }
  function reset() { setDraft({ id:'', type, city:'', store:'', installed:true, receiving:true, problem:'', comment:'', planned_fix_date:'', ip:'', port:4370, machineNo:'', code:'' }) }
  function switchType(t) { setType(t); setFilter('all'); setDraft({ id:'', type:t, city:'', store:'', installed:true, receiving:true, problem:'', comment:'', planned_fix_date:'', ip:'', port:4370, machineNo:'', code:'' }) }

  async function save(e) {
    e.preventDefault(); setBusy(true); onError(''); onNotice('')
    try {
      const r = await api.registrySave({ ...draft, type })
      if (r.message) onNotice(r.message)
      else onNotice(draft.id ? 'Suivi mis a jour.' : 'Nouvelle installation ajoutee.')
      reset(); await onReload()
    } catch (err) { onError(err.message) } finally { setBusy(false) }
  }
  async function remove(x) {
    if (!confirm(`Supprimer ${x.store} du suivi ${type} ?`)) return
    try { await api.registryDelete(type, x.id); onNotice('Entree supprimee.'); await onReload() }
    catch (err) { onError(err.message) }
  }

  return (
    <div className="stack">
      <div className="stats-grid">
        <StatCard label="Installees" value={items.filter(x=>x.installed).length} sub={`/ ${items.length}`} meta="Equipements declares installes" icon="check" tone="green" />
        <StatCard label="A installer / remplacer" value={items.filter(x=>!x.installed).length} meta="Equipements manquants ou a remplacer" icon="alert" tone="red" />
        <StatCard label="Avec probleme" value={items.filter(x=>x.problem && x.problem!=='RAS').length} meta="Problemes identifes dans le suivi" icon="alert" tone="lavender" />
        <StatCard label="Eteintes par employes" value={items.filter(x=>(x.comment||'').toLowerCase().includes('employ')).length} meta="Installees mais mises hors service" icon="finger" tone="lavender" />
      </div>

      <div className="panel">
        <div className="panel-head">
          <div><h2 className="panel-title">Suivi des installations</h2><p className="panel-desc">Source initiale: <code>pointeuses_zkteco_stores_suivi.xlsx</code>. Ajoutez ici les nouvelles installations, remplacements et commentaires.</p></div>
          <div className="toolbar">
            <button className={`filter-chip ${type==='pointeuse'?'active':''}`} onClick={()=>switchType('pointeuse')}>Pointeuses</button>
            <button className={`filter-chip ${type==='compteur'?'active':''}`} onClick={()=>switchType('compteur')}>Compteurs</button>
            <a className="btn btn-secondary btn-sm" href={api.exportCsv('registry')}>Exporter CSV</a>
          </div>
        </div>
        <div className="panel-body" style={{paddingBottom:0}}>
          <div className="filters" style={{justifyContent:'space-between'}}>
            <div className="toolbar">
              <input className="input" style={{minWidth:280}} placeholder="Rechercher boutique, ville, IP..." value={q} onChange={e=>setQ(e.target.value)} />
              <select className="input" style={{minWidth:180}} value={filter} onChange={e=>setFilter(e.target.value)}>
                <option value="all">Tous</option>
                <option value="installed">Installees</option>
                <option value="not_installed">Non installees / a remplacer</option>
                <option value="problem">Avec probleme</option>
                <option value="employee_off">Eteintes par employes</option>
              </select>
            </div>
            <div className="small muted">{filtered.length} affiche(s) sur {items.length}</div>
          </div>
        </div>
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Ville</th><th>Boutique</th><th>Installation</th><th>Reception</th><th>Probleme</th><th>Commentaire</th><th>Resolution</th><th>Reseau</th><th>Actions</th></tr></thead>
            <tbody>
              {filtered.length === 0 ? <tr><td colSpan="9"><div className="empty">Aucune ligne ne correspond au filtre.</div></td></tr> : filtered.map(x => (
                <tr key={x.id} className={!x.installed || (x.problem && x.problem!=='RAS') ? 'row-ko' : ''}>
                  <td>{fmt(x.city)}</td>
                  <td style={{fontWeight:600}}>{fmt(x.store)}</td>
                  <td>{x.installed ? <span className="pill pill-ok">Installee</span> : <span className="pill pill-ko">Non installee</span>}</td>
                  <td>{x.receiving ? <span className="pill pill-ok">Oui</span> : <span className="pill pill-na">Non</span>}</td>
                  <td>{fmt(x.problem, '-')}</td>
                  <td style={{maxWidth:320,whiteSpace:'normal'}}>{fmt(x.comment, '-')}</td>
                  <td className="muted">{fmt(x.planned_fix_date, '-')}</td>
                  <td className="mono">{x.ip ? `${x.ip}:${x.port || 4370}${x.machineNo ? ' | N°' + x.machineNo : ''}` : (x.code || '-')}</td>
                  <td>{canEdit ? <div className="inline-actions"><button className="btn btn-secondary btn-sm" onClick={()=>edit(x)}>Modifier</button><button className="btn btn-secondary btn-sm" style={{color:'#dc2626'}} onClick={()=>remove(x)}>Suppr.</button></div> : <span className="muted small">Lecture seule</span>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {canEdit ? (
        <div className="panel">
          <div className="panel-head"><div><h2 className="panel-title">{draft.id ? 'Modifier' : (type === 'pointeuse' ? 'Ajouter une pointeuse' : 'Ajouter un compteur')}</h2><p className="panel-desc">Pour une nouvelle boutique: renseignez la ville, le nom, l'etat d'installation et les commentaires. Les pointeuses installees avec IP sont aussi ajoutees a la surveillance.</p></div><button className="btn btn-secondary btn-sm" onClick={reset}><Icon name="plus" size={16}/> Nouveau</button></div>
          <div className="panel-body">
            <form className="form-grid" onSubmit={save}>
              <Field label="Ville"><input className="input" value={draft.city} onChange={e=>setDraft({...draft,city:e.target.value})} placeholder="Ex: CASABLANCA" /></Field>
              <Field label="Boutique / Magasin" hint="Nom affiche dans le suivi."><input className="input" value={draft.store} onChange={e=>setDraft({...draft,store:e.target.value})} placeholder="Ex: LACOSTE Morocco Mall" required /></Field>
              <Field label="Type"><select className="input" value={draft.type} onChange={e=>setDraft({...draft,type:e.target.value})}><option value="pointeuse">Pointeuse</option><option value="compteur">Compteur</option></select></Field>
              <Field label="Code compteur" hint="Uniquement pour les compteurs."><input className="input" value={draft.code||''} onChange={e=>setDraft({...draft,code:e.target.value})} placeholder="Ex: SCD019" /></Field>
              <Field label="IP"><input className="input" value={draft.ip||''} onChange={e=>setDraft({...draft,ip:e.target.value})} placeholder="192.168.1.50" /></Field>
              <Field label="Port"><input className="input" type="number" value={draft.port||4370} onChange={e=>setDraft({...draft,port:Number(e.target.value)})} /></Field>
              <Field label="N° machine"><input className="input" value={draft.machineNo||''} onChange={e=>setDraft({...draft,machineNo:e.target.value})} placeholder="Ex: 101" /></Field>
              <Field label="Date prevue de resolution"><input className="input" value={draft.planned_fix_date||''} onChange={e=>setDraft({...draft,planned_fix_date:e.target.value})} placeholder="2026-10-01" /></Field>
              <Field label="Probleme identifie"><input className="input" value={draft.problem||''} onChange={e=>setDraft({...draft,problem:e.target.value})} placeholder="Ex: Eteinte par les employes / a remplacer" /></Field>
              <Field label="Commentaire" hint="Ex: Installee mais eteinte par les employes."><textarea className="input" value={draft.comment||''} onChange={e=>setDraft({...draft,comment:e.target.value})} placeholder="Precision sur l'etat de l'equipement" /></Field>
              <div className="check-grid">
                <label className="check"><input type="checkbox" checked={!!draft.installed} onChange={e=>setDraft({...draft,installed:e.target.checked})} /><span>Equipement installe</span></label>
                <label className="check"><input type="checkbox" checked={!!draft.receiving} onChange={e=>setDraft({...draft,receiving:e.target.checked})} /><span>Donnees recues</span></label>
              </div>
              <div className="field full toolbar">
                <button className="btn btn-primary" disabled={busy}>{busy ? <Spinner/> : <Icon name="check" size={16}/>} Enregistrer</button>
                {draft.id ? <button type="button" className="btn btn-secondary" onClick={reset}>Annuler</button> : null}
              </div>
            </form>
          </div>
        </div>
      ) : <div className="notice info">Lecture seule: demande une permission de lancement pour modifier le suivi.</div>}
    </div>
  )
}
