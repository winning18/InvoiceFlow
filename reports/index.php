<?php
/**
 * InvoiceFlow - Reports & Analytics
 * File: InvoiceFlow/reports/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

if (isSinglePlanAccount((int) $_SESSION['account_id'])) {
    setFlash('warning', 'Reports & analytics are a Business plan feature. Upgrade in Settings to unlock them.');
    redirect('/dashboard/index.php');
}

$pageTitle = 'Reports';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div>
    <h4 class="mb-0 fw-bold">Reports &amp; Analytics</h4>
    <p class="text-muted small mb-0" id="dateRangeLabel">Loading…</p>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <div class="btn-group btn-group-sm" role="group">
      <button class="btn btn-outline-secondary preset-btn" data-preset="month">This Month</button>
      <button class="btn btn-outline-secondary preset-btn" data-preset="quarter">Quarter</button>
      <button class="btn btn-outline-secondary preset-btn active" data-preset="year">This Year</button>
      <button class="btn btn-outline-secondary preset-btn" data-preset="custom">Custom</button>
    </div>
    <div id="customRange" class="d-none d-flex gap-1 align-items-center">
      <input type="date" id="dateFrom" class="form-control form-control-sm" style="width:140px;">
      <span class="text-muted small">to</span>
      <input type="date" id="dateTo" class="form-control form-control-sm" style="width:140px;">
      <button class="btn btn-primary btn-sm" id="applyCustom">Apply</button>
    </div>
    <button class="btn btn-sm btn-light border rounded-3" id="exportCsvBtn">
      <i class="bi bi-download me-1"></i>CSV
    </button>
    <button class="btn btn-sm btn-light border rounded-3" onclick="printReports()">
      <i class="bi bi-printer me-1"></i>Print
    </button>
  </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['id'=>'kpi-revenue',     'label'=>'Total Revenue',   'icon'=>'cash-stack',        'color'=>'success', 'sub'=>'Paid invoices'],
    ['id'=>'kpi-outstanding', 'label'=>'Outstanding',     'icon'=>'hourglass-split',   'color'=>'warning', 'sub'=>'Awaiting payment'],
    ['id'=>'kpi-overdue',     'label'=>'Overdue',         'icon'=>'exclamation-circle','color'=>'danger',  'sub'=>'Past due date'],
    ['id'=>'kpi-avg',         'label'=>'Avg Invoice',     'icon'=>'receipt',           'color'=>'primary', 'sub'=>'Sent invoices'],
    ['id'=>'kpi-sent',        'label'=>'Invoices Sent',   'icon'=>'send',              'color'=>'info',    'sub'=>'Excluding drafts'],
    ['id'=>'kpi-rate',        'label'=>'Collection Rate', 'icon'=>'percent',           'color'=>'purple',  'sub'=>'Revenue ÷ Billed'],
  ] as $k): ?>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body px-3 py-3">
        <div class="rounded-3 p-2 bg-<?= $k['color'] ?> bg-opacity-10 d-inline-flex mb-2">
          <i class="bi bi-<?= $k['icon'] ?> text-<?= $k['color'] ?> fs-6"></i>
        </div>
        <div class="fw-bold fs-6 lh-1 mb-1" id="<?= $k['id'] ?>">—</div>
        <div class="small fw-semibold text-dark"><?= $k['label'] ?></div>
        <div class="text-muted" style="font-size:11px;"><?= $k['sub'] ?></div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Revenue Chart + Status Donut -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-line me-2 text-primary"></i>Revenue vs Billed</h6>
        <div class="d-flex gap-3 align-items-center">
          <span class="d-flex align-items-center gap-1" style="font-size:11px;">
            <span style="width:10px;height:10px;background:#059669;border-radius:50%;display:inline-block;"></span> Collected
          </span>
          <span class="d-flex align-items-center gap-1" style="font-size:11px;">
            <span style="width:10px;height:10px;background:rgba(55,48,163,0.3);border:1px solid #3730A3;border-radius:50%;display:inline-block;"></span> Billed
          </span>
        </div>
      </div>
      <div class="card-body position-relative" style="min-height:260px;">
        <div id="chartSkeleton" class="d-flex align-items-end gap-1 w-100 h-100 px-2 pb-2 pt-3 position-absolute top-0 start-0">
          <?php for($i=0;$i<12;$i++): $h=rand(25,85); ?>
          <div class="skeleton flex-grow-1" style="height:<?= $h ?>%;border-radius:4px 4px 0 0;"></div>
          <?php endfor; ?>
        </div>
        <canvas id="revenueChart" class="d-none"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart me-2 text-primary"></i>Invoice Status</h6>
      </div>
      <div class="card-body d-flex flex-column align-items-center justify-content-center">
        <div style="max-width:180px;width:100%;"><canvas id="statusChart"></canvas></div>
        <div class="mt-3 w-100" id="statusLegend"></div>
      </div>
    </div>
  </div>
</div>

<!-- Top Customers + Top Products -->
<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0 d-flex justify-content-between">
        <h6 class="fw-bold mb-0"><i class="bi bi-trophy me-2 text-primary"></i>Top Customers</h6>
        <span class="text-muted small">by revenue</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
              <tr>
                <th class="ps-3">#</th><th>Customer</th>
                <th class="text-end">Inv</th>
                <th class="text-end">Billed</th>
                <th class="text-end pe-3">Paid</th>
              </tr>
            </thead>
            <tbody id="customersBody">
              <tr><td colspan="5" class="text-center py-4 text-muted small">Loading…</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0 d-flex justify-content-between">
        <h6 class="fw-bold mb-0"><i class="bi bi-box-seam me-2 text-primary"></i>Top Products / Services</h6>
        <span class="text-muted small">by revenue</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
              <tr>
                <th class="ps-3">#</th><th>Product</th>
                <th class="text-end">Qty</th>
                <th class="text-end pe-3">Revenue</th>
              </tr>
            </thead>
            <tbody id="productsBody">
              <tr><td colspan="4" class="text-center py-4 text-muted small">Loading…</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Payment Methods + Recent Payments -->
<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-credit-card me-2 text-primary"></i>Payment Methods</h6>
      </div>
      <div class="card-body" id="methodsBody">
        <div class="text-center text-muted small py-3">Loading…</div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Recent Payments</h6>
      </div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush" id="recentBody">
          <li class="list-group-item text-center text-muted small py-4">Loading…</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<style>
.text-purple{color:#7c3aed!important}.bg-purple{background-color:rgba(124, 58, 237, var(--bs-bg-opacity, 1))!important}
@keyframes shimmer{0%{background-position:-200% 0}100%{background-position:200% 0}}
.skeleton{background:linear-gradient(90deg,var(--color-surface-raised) 25%,var(--color-border) 50%,var(--color-surface-raised) 75%);background-size:200% 100%;animation:shimmer 1.5s ease-in-out infinite;}

@media print {
  .topbar,.sidebar,.btn,.btn-group,#customRange{display:none!important}
  .card{box-shadow:none!important;border:1px solid #dee2e6!important}

  /* Ensure charts are visible in print */
  #revenueChart,
  #statusChart {
    display:block !important;
    visibility:visible !important;
    height:240px !important;
    width:100% !important;
  }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const CSRF     = '<?= csrfToken() ?>';
const DATA_URL = '<?= APP_URL ?>/reports/data.php';
let preset = 'year', dateFrom = '', dateTo = '';
let revenueChart = null, statusChart = null, lastData = null;

const fmt    = n => '$' + parseFloat(n||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const fmtPct = n => parseFloat(n||0).toFixed(1) + '%';
const esc    = s => String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
const methodLabels = {cash:'Cash',bank_transfer:'Bank Transfer',credit_card:'Credit Card',paypal:'PayPal',cheque:'Cheque',crypto:'Crypto',other:'Other'};
// Chart.js draws to <canvas>, which CSS cannot theme — colors are read
// from the current CSS token values, so this matches whichever theme
// rendered the page (see assets/css/style.css's --color-status-* and
// includes/functions.php's getStatusMeta() for the same palette on the
// PHP side — status badges elsewhere use that, not this).
const rootStyle = getComputedStyle(document.documentElement);
const tok = name => rootStyle.getPropertyValue(name).trim();
const statusColors = {
  draft:     tok('--color-status-draft'),
  sent:      tok('--color-status-sent'),
  partial:   tok('--color-status-partial'),
  overdue:   tok('--color-status-overdue'),
  paid:      tok('--color-status-paid'),
  cancelled: tok('--color-status-draft'),
  voided:    tok('--color-status-draft'),
};
// Lifecycle order, not alphabetical — see includes/functions.php's
// getStatusLifecycleOrder() for the PHP-side equivalent.
const STATUS_ORDER = ['draft','sent','partial','overdue','paid','cancelled','voided'];
const byStatusOrder = (a, b) => STATUS_ORDER.indexOf(a.status) - STATUS_ORDER.indexOf(b.status);

function loadReport() {
  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('preset', preset);

  if (preset === 'custom') {
    fd.append('date_from', dateFrom);
    fd.append('date_to', dateTo);
  }

  fetch(DATA_URL, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (!d.success) {
        console.error('Reports error:', d.message);
        return;
      }
      lastData = d;
      document.getElementById('dateRangeLabel').textContent =
        'Showing: ' + d.date_from + ' → ' + d.date_to;
      renderKPIs(d.kpi);
      renderCharts(d.monthly, d.status);
      renderCustomers(d.customers);
      renderProducts(d.products);
      renderMethods(d.methods);
      renderRecent(d.recent);
    });
}

function renderKPIs(k) {
  document.getElementById('kpi-revenue').textContent     = fmt(k.total_revenue);
  document.getElementById('kpi-outstanding').textContent = fmt(k.total_outstanding);
  document.getElementById('kpi-overdue').textContent     = fmt(k.total_overdue);
  document.getElementById('kpi-avg').textContent         = fmt(k.avg_invoice);
  document.getElementById('kpi-sent').textContent        = k.invoices_sent;
  document.getElementById('kpi-rate').textContent        = fmtPct(k.collection_rate);
}

function renderCharts(monthly, status) {
  document.getElementById('chartSkeleton').classList.add('d-none');
  document.getElementById('revenueChart').classList.remove('d-none');

  if (revenueChart) revenueChart.destroy();
  revenueChart = new Chart(document.getElementById('revenueChart'), {
    type:'bar',
    data:{
      labels: monthly.map(r=>r.label),
      datasets:[
        {label:'Collected',data:monthly.map(r=>parseFloat(r.revenue)),backgroundColor:'rgba(5,150,105,0.85)',borderRadius:5,borderSkipped:false},
        {label:'Billed',data:monthly.map(r=>parseFloat(r.billed)),backgroundColor:'rgba(55,48,163,0.12)',borderColor:'rgba(55,48,163,0.4)',borderWidth:1,borderRadius:5,borderSkipped:false}
      ]
    },
    options:{
      responsive:true,
      plugins:{
        legend:{display:false},
        tooltip:{callbacks:{label:ctx=>' '+fmt(ctx.raw)}}
      },
      scales:{
        y:{
          beginAtZero:true,
          ticks:{color:tok('--color-text-secondary'),callback:v=>'$'+(v>=1000?(v/1000).toFixed(0)+'k':v)},
          grid:{color:tok('--color-border')}
        },
        x:{ticks:{color:tok('--color-text-secondary')},grid:{display:false}}
      }
    }
  });

  const fs = status.filter(s=>s.cnt>0).sort(byStatusOrder);
  if (statusChart) statusChart.destroy();
  if (!fs.length) {
    document.getElementById('statusLegend').innerHTML =
      '<p class="text-muted small text-center">No data</p>';
    return;
  }

  statusChart = new Chart(document.getElementById('statusChart'), {
    type:'doughnut',
    data:{
      labels:fs.map(s=>s.status),
      datasets:[{
        data:fs.map(s=>parseInt(s.cnt)),
        backgroundColor:fs.map(s=>statusColors[s.status]||'#64748B'),
        borderWidth:2,
        hoverOffset:6
      }]
    },
    options:{
      responsive:true,
      cutout:'68%',
      plugins:{
        legend:{display:false},
        tooltip:{callbacks:{label:ctx=>' '+ctx.label+': '+ctx.raw}}
      }
    }
  });

  document.getElementById('statusLegend').innerHTML = fs.map(s=>`
    <div class="d-flex justify-content-between align-items-center mb-1">
      <span class="d-flex align-items-center gap-2 small">
        <span class="rounded-circle d-inline-block flex-shrink-0"
              style="width:10px;height:10px;background:${statusColors[s.status]||'#64748B'};"></span>
        ${s.status.charAt(0).toUpperCase()+s.status.slice(1)}
      </span>
      <span class="fw-semibold small">${s.cnt}</span>
    </div>`).join('');
}

function renderCustomers(data) {
  const tb = document.getElementById('customersBody');
  if (!data || !data.length) {
    tb.innerHTML =
      '<tr><td colspan="5" class="text-center py-4 text-muted">' +
      '<i class="bi bi-people fs-3 opacity-25 d-block mb-1"></i>No data</td></tr>';
    return;
  }
  tb.innerHTML = data.map((c,i)=>`<tr>
    <td class="ps-3 text-muted">${i+1}</td>
    <td><div class="fw-semibold">${esc(c.customer)}</div>
        ${c.company?`<div class="text-muted" style="font-size:11px;">${esc(c.company)}</div>`:''}
    </td>
    <td class="text-end">${c.invoice_count}</td>
    <td class="text-end">${fmt(c.total_billed)}</td>
    <td class="text-end pe-3 fw-semibold text-success">${fmt(c.total_paid)}</td>
  </tr>`).join('');
}

function renderProducts(data) {
  const tb = document.getElementById('productsBody');
  if (!data || !data.length) {
    tb.innerHTML =
      '<tr><td colspan="4" class="text-center py-4 text-muted">' +
      '<i class="bi bi-box-seam fs-3 opacity-25 d-block mb-1"></i>No data</td></tr>';
    return;
  }
  const mx = Math.max(...data.map(p=>parseFloat(p.revenue)||0),1);
  tb.innerHTML = data.map((p,i)=>`<tr>
    <td class="ps-3 text-muted">${i+1}</td>
    <td>
      <div class="fw-semibold">${esc(p.product)}</div>
      <div class="progress mt-1" style="height:4px;border-radius:99px;">
        <div class="progress-bar bg-primary"
             style="width:${Math.round(p.revenue/mx*100)}%;border-radius:99px;"></div>
      </div>
    </td>
    <td class="text-end">${parseFloat(p.qty).toFixed(1)}</td>
    <td class="text-end pe-3 fw-semibold">${fmt(p.revenue)}</td>
  </tr>`).join('');
}

function renderMethods(data) {
  const el = document.getElementById('methodsBody');
  if (!data || !data.length) {
    el.innerHTML =
      '<p class="text-muted small text-center py-3">No payments in this period</p>';
    return;
  }
  const mx = Math.max(...data.map(m=>parseFloat(m.total)||0),1);
  el.innerHTML = data.map(m=>`
    <div class="mb-3">
      <div class="d-flex justify-content-between small mb-1">
        <span class="fw-semibold">${methodLabels[m.method]||m.method}</span>
        <span class="text-muted">${m.cnt} payment${m.cnt>1?'s':''} · ${fmt(m.total)}</span>
      </div>
      <div class="progress" style="height:6px;border-radius:99px;">
        <div class="progress-bar bg-primary"
             style="width:${Math.round(m.total/mx*100)}%;border-radius:99px;"></div>
      </div>
    </div>`).join('');
}

function renderRecent(data) {
  const el = document.getElementById('recentBody');
  if (!data || !data.length) {
    el.innerHTML =
      '<li class="list-group-item text-center text-muted small py-4">' +
      '<i class="bi bi-receipt fs-3 opacity-25 d-block mb-1"></i>No payments in this period</li>';
    return;
  }
  el.innerHTML = data.map(p=>`
    <li class="list-group-item px-3 py-2 border-0 border-bottom">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="small fw-semibold">${esc(p.customer_name)}</div>
          <div class="text-muted" style="font-size:11px;">
            ${esc(p.invoice_number)} · ${p.payment_date} · ${methodLabels[p.method]||p.method}
          </div>
        </div>
        <span class="fw-bold text-success small">${fmt(p.amount)}</span>
      </div>
    </li>`).join('');
}

document.getElementById('exportCsvBtn').addEventListener('click', () => {
  if (!lastData) return;
  let csv = 'Top Customers\nCustomer,Company,Invoices,Billed,Paid\n';
  (lastData.customers||[]).forEach(c => {
    csv += `"${c.customer}","${c.company||''}",${c.invoice_count},${c.total_billed},${c.total_paid}\n`;
  });
  csv += '\nTop Products\nProduct,Qty,Revenue\n';
  (lastData.products||[]).forEach(p => {
    csv += `"${p.product}",${p.qty},${p.revenue}\n`;
  });
  csv += '\nMonthly Revenue\nMonth,Revenue,Billed\n';
  (lastData.monthly||[]).forEach(m => {
    csv += `"${m.label}",${m.revenue},${m.billed}\n`;
  });
  const blob = new Blob([csv],{type:'text/csv'});
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'report-' + (lastData.date_from||'') + '.csv';
  a.click();
});

document.querySelectorAll('.preset-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.preset-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    preset = btn.dataset.preset;
    document.getElementById('customRange').classList.toggle('d-none', preset !== 'custom');
    if (preset !== 'custom') loadReport();
  });
});

document.getElementById('applyCustom').addEventListener('click', () => {
  dateFrom = document.getElementById('dateFrom').value;
  dateTo   = document.getElementById('dateTo').value;
  if (dateFrom && dateTo) loadReport();
});

loadReport();

// Print support with redraw before Chrome captures canvas
function redrawChartsForPrint(done) {
  if (revenueChart) {
    revenueChart.resize();
    revenueChart.update();
  }
  if (statusChart) {
    statusChart.resize();
    statusChart.update();
  }
  if (typeof done === 'function') done();
}

function printReports() {
  redrawChartsForPrint(() => {
    setTimeout(() => {
      window.print();
    }, 300);
  });
}

window.addEventListener('beforeprint', () => {
  redrawChartsForPrint();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>