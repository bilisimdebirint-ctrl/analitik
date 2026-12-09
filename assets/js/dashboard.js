const API = 'api/dashboard.php';
let chart;
let csrfToken = null;

async function ensureAuthenticated() {
  try {
    const response = await fetch('api/auth.php', {credentials:'same-origin'});
    if (response.status === 401) {
      location.replace('login.html');
      return false;
    }
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const data = await response.json();
    csrfToken = data.csrf_token;
    return true;
  } catch (error) {
    console.error('Kimlik doğrulama hatası:', error);
    location.replace('login.html');
    return false;
  }
}

async function loadDashboard() {
  const range = document.getElementById('range').value;
  try {
    const response = await fetch(`${API}?range=${encodeURIComponent(range)}`, {credentials:'same-origin'});
    if (response.status === 401) { location.replace('login.html'); return; }
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const data = await response.json();

    document.getElementById('visitors').textContent = data.kpis.visitors;
    document.getElementById('sessions').textContent = data.kpis.sessions;
    document.getElementById('pageViews').textContent = data.kpis.page_views;
    document.getElementById('riskCount').textContent = data.kpis.suspicious;

    renderChart(data.series || []);
    renderMap(data.locations || []);
    renderEvents(data.events || []);
  } catch (error) {
    console.error('Dashboard veri hatası:', error);
  }
}

function renderChart(series) {
  const canvas = document.getElementById('trafficChart');
  if (chart) chart.destroy();
  chart = new Chart(canvas, {
    type: 'line',
    data: {
      labels: series.map(row => row.label),
      datasets: [{label:'Ziyaretçi',data:series.map(row=>row.visitors),borderColor:'#5b8cff',backgroundColor:'rgba(91,140,255,.15)',tension:.35,fill:true}]
    },
    options: { responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{x:{ticks:{color:'#94a3b8'}},y:{ticks:{color:'#94a3b8'},beginAtZero:true}}}
  });
}

const map = L.map('map').setView([39.0,35.0],5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'&copy; OpenStreetMap'}).addTo(map);

function renderMap(locations) {
  map.eachLayer(layer => { if (layer instanceof L.CircleMarker) map.removeLayer(layer); });
  locations.forEach(location => {
    if (!location.latitude || !location.longitude) return;
    L.circleMarker([location.latitude, location.longitude],{radius:Math.min(12,4+Number(location.count)),color:'#5b8cff',fillOpacity:.72})
      .bindTooltip(`${location.city || 'Yaklaşık konum'} · ${location.count} oturum`).addTo(map);
  });
}

function renderEvents(events) {
  const body = document.getElementById('events');
  body.innerHTML = events.map(event => {
    const risk = event.risk_score >= 70 ? 'risk-high' : event.risk_score >= 35 ? 'risk-medium' : 'risk-low';
    return `<tr><td>${escapeHtml(event.created_at)}</td><td>${escapeHtml(event.path)}</td><td>${escapeHtml(event.source)}</td><td>${escapeHtml(event.city || 'Bilinmiyor')}</td><td class="${risk}">${Number(event.risk_score)}</td></tr>`;
  }).join('');
}

async function logout() {
  await fetch('api/logout.php', {method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':csrfToken || ''}});
  location.replace('login.html');
}

function escapeHtml(value) { const div=document.createElement('div'); div.textContent=value ?? ''; return div.innerHTML; }
document.getElementById('range').addEventListener('change',loadDashboard);
document.querySelectorAll('.nav-item').forEach(button => button.addEventListener('click',()=>{document.querySelectorAll('.nav-item').forEach(item=>item.classList.remove('active'));button.classList.add('active');document.getElementById('pageTitle').textContent=button.textContent;}));

(async () => {
  if (!(await ensureAuthenticated())) return;
  document.getElementById('logoutButton')?.addEventListener('click',logout);
  await loadDashboard();
  setInterval(loadDashboard,15000);
})();
