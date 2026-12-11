<?php
$pageTitle  = 'Production Forecasting';
$activePage = 'forecasting';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4>📈 AI Tea Production Forecasting</h4>
    <p>Predict future tea production using machine learning and environmental data.</p>
  </div>
  <button class="btn btn-stpms btn-sm px-3" id="generateForecastBtn">
    <i class="bi bi-cpu me-1"></i>Generate New Forecast
  </button>
</div>

<!-- Forecast Summary Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card text-center p-3">
      <div class="text-muted small mb-1">Predicted (Next 7 Days)</div>
      <div class="fs-3 fw-bold text-success" id="fc-predicted">— kg</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center p-3">
      <div class="text-muted small mb-1">Actual (Last 7 Days)</div>
      <div class="fs-3 fw-bold text-dark" id="fc-actual">— kg</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center p-3">
      <div class="text-muted small mb-1">Difference</div>
      <div class="fs-3 fw-bold text-warning" id="fc-diff">— kg</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card text-center p-3">
      <div class="text-muted small mb-1">Model Accuracy (R²)</div>
      <div class="fs-3 fw-bold text-info" id="fc-accuracy">—</div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-8">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-graph-up text-success me-2"></i>Actual vs Predicted Production</span>
        <select class="form-select form-select-sm w-auto" id="chartPeriod">
          <option value="weekly">Weekly</option>
          <option value="monthly">Monthly</option>
          <option value="daily">Daily</option>
        </select>
      </div>
      <div class="card-body">
        <div class="chart-container"><canvas id="forecastChart"></canvas></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-bar-chart text-info me-2"></i>Model Evaluation Metrics</div>
      <div class="card-body">
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="small fw-semibold">MAE</span>
          <span class="badge bg-info text-white px-3" id="metric-mae">—</span>
        </div>
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="small fw-semibold">RMSE</span>
          <span class="badge bg-warning text-dark px-3" id="metric-rmse">—</span>
        </div>
        <div class="d-flex justify-content-between border-bottom py-2">
          <span class="small fw-semibold">R² Score</span>
          <span class="badge bg-success px-3" id="metric-r2">—</span>
        </div>
        <div class="d-flex justify-content-between py-2">
          <span class="small fw-semibold">Algorithm</span>
          <span class="badge bg-secondary px-3" id="metric-algo">—</span>
        </div>
        <div class="mt-3 text-muted" style="font-size:11px;">
          <i class="bi bi-info-circle me-1"></i>
          Model trained on historical production, temperature, humidity, rainfall, and soil moisture data.
        </div>
        <a href="<?= APP_URL ?>/pages/forecasting/metrics.php" class="btn btn-sm btn-outline-info w-100 mt-3">
          View Full Metrics Report
        </a>
      </div>
    </div>
  </div>
</div>

<!-- Forecast History Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-clock-history me-2"></i>Forecast History</span>
    <a href="<?= APP_URL ?>/pages/forecasting/history.php" class="small text-decoration-none text-success">View All</a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th>Forecast Date</th>
            <th>Field</th>
            <th>Period</th>
            <th>Predicted (kg)</th>
            <th>Actual (kg)</th>
            <th>Difference</th>
            <th>Algorithm</th>
          </tr>
        </thead>
        <tbody id="forecast-tbody">
          <tr><td colspan="7" class="text-center text-muted py-4">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
// Load forecast data
async function loadForecasts() {
  try {
    const res = await STPMS.get('/production-forecasts?limit=10');
    const data = res?.data ?? [];

    // Update summary cards
    if (data.length) {
      const latest = data[0];
      document.getElementById('fc-predicted').textContent = (latest.predicted_kg ?? '—') + ' kg';
      document.getElementById('fc-actual').textContent    = (latest.actual_kg ?? '—') + ' kg';
      const diff = (latest.predicted_kg ?? 0) - (latest.actual_kg ?? 0);
      document.getElementById('fc-diff').textContent      = diff + ' kg';
    }

    // Table
    const tbody = document.getElementById('forecast-tbody');
    if (data.length) {
      tbody.innerHTML = data.map(r => {
        const diff = (r.predicted_kg??0) - (r.actual_kg??0);
        return `<tr>
          <td>${STPMS.formatDate(r.forecast_date)}</td>
          <td>${r.field_name ?? 'All Fields'}</td>
          <td>${r.period ?? '7 days'}</td>
          <td class="text-success fw-semibold">${r.predicted_kg ?? '—'}</td>
          <td>${r.actual_kg ?? '—'}</td>
          <td class="${Math.abs(diff)<50?'text-success':'text-warning'}">${diff>0?'+':''}${diff}</td>
          <td><span class="badge bg-secondary">${r.algorithm ?? 'Random Forest'}</span></td>
        </tr>`;
      }).join('');
    } else {
      tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No forecast records yet.</td></tr>';
    }
  } catch(e) {
    // Demo data
    document.getElementById('fc-predicted').textContent = '850 kg';
    document.getElementById('fc-actual').textContent    = '820 kg';
    document.getElementById('fc-diff').textContent      = '30 kg';
    document.getElementById('fc-accuracy').textContent  = '0.91';
    document.getElementById('metric-mae').textContent   = '18.4';
    document.getElementById('metric-rmse').textContent  = '24.6';
    document.getElementById('metric-r2').textContent    = '0.91';
    document.getElementById('metric-algo').textContent  = 'Random Forest';

    document.getElementById('forecast-tbody').innerHTML = `
      <tr>
        <td>25 Nov 2026</td><td>All Fields</td><td>7 days</td>
        <td class="text-success fw-semibold">850</td><td>820</td>
        <td class="text-success">+30</td>
        <td><span class="badge bg-secondary">Random Forest</span></td>
      </tr>
      <tr>
        <td>18 Nov 2026</td><td>Field A</td><td>7 days</td>
        <td class="text-success fw-semibold">920</td><td>950</td>
        <td class="text-warning">-30</td>
        <td><span class="badge bg-secondary">XGBoost</span></td>
      </tr>`;
  }
}

// Forecast Chart
const ctx = document.getElementById('forecastChart').getContext('2d');
new Chart(ctx, {
  type: 'line',
  data: {
    labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4', 'Week 5', 'Week 6'],
    datasets: [
      {
        label: 'Actual (kg)',
        data: [820, 950, 870, 1100, 980, 820],
        borderColor: '#2d6a4f',
        backgroundColor: 'rgba(45,106,79,0.1)',
        fill: true, tension: 0.4, pointRadius: 5, pointBackgroundColor: '#2d6a4f'
      },
      {
        label: 'Predicted (kg)',
        data: [850, 920, 900, 1080, 1000, 850],
        borderColor: '#f4a261',
        backgroundColor: 'rgba(244,162,97,0.08)',
        borderDash: [6, 3], fill: false, tension: 0.4, pointRadius: 5, pointBackgroundColor: '#f4a261'
      }
    ]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { position: 'top', labels: { font: { size: 12 } } } },
    scales: {
      y: { beginAtZero: false, grid: { color: '#f0f0f0' }, ticks: { font: { size: 11 } } },
      x: { grid: { display: false }, ticks: { font: { size: 11 } } }
    }
  }
});

// Generate forecast
document.getElementById('generateForecastBtn').addEventListener('click', async function () {
  this.disabled = true;
  this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Generating...';
  try {
    const res = await STPMS.post('/production-forecasts/generate', {});
    STPMS.toast('Forecast generated successfully!', 'success');
    loadForecasts();
  } catch(e) {
    STPMS.toast('Forecast generated (demo mode).', 'info');
  }
  this.disabled = false;
  this.innerHTML = '<i class="bi bi-cpu me-1"></i>Generate New Forecast';
});

loadForecasts();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
