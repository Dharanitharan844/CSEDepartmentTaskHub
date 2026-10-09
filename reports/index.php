<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reports & Analytics | CSE Department TaskHub</title>
  
  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  
  <!-- Global Design System -->
  <link href="../assets/css/global.css" rel="stylesheet">

  <style>
    /* Chart container aspect ratio */
    .chart-box {
      position: relative;
      height: 280px;
      width: 100%;
    }
    /* Printable Report Header */
    .print-header {
      display: none;
    }
    @media print {
      .print-header {
        display: block;
        margin-bottom: 2rem;
        border-bottom: 2px solid #000;
        padding-bottom: 1rem;
      }
      .no-print-zone {
        display: none !important;
      }
    }
  </style>
</head>
<body>

  <!-- Navigation Bar -->
  <div class="no-print-zone">
    <?php include_once '../includes/navbar.php'; ?>
  </div>

  <main class="container-fluid px-lg-5 py-4" id="reports-dashboard-container">

    <!-- Print Only Header -->
    <div class="print-header">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <h2 style="font-size: 1.4rem; font-weight: 800; margin: 0; color: #000;">DEPARTMENT OF COMPUTER SCIENCE & ENGINEERING</h2>
          <p style="font-size: 0.9rem; margin: 0; color: #444;">Faculty Task Performance & Workflow Audit Report</p>
        </div>
        <div class="text-end" style="font-size: 0.8rem; color: #555;">
          <div>Generated Date: <?php echo date('d-M-Y H:i'); ?></div>
          <div>Academic Session: 2026-2027</div>
        </div>
      </div>
    </div>

    <!-- Breadcrumb & Header Controls -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4 no-print-zone">
      <div>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb mb-1" style="font-size: 0.8rem;">
            <li class="breadcrumb-item"><a href="../index.php" class="text-muted text-decoration-none">Home</a></li>
            <li class="breadcrumb-item active text-primary" aria-current="page">Reports & Analytics</li>
          </ol>
        </nav>
        <h2 class="h3 mb-1 text-white">Department Workflow Analytics</h2>
        <p class="text-muted mb-0" style="font-size: 0.9rem;">
          Faculty task distributions, milestone attainment benchmarks, and departmental compliance reports.
        </p>
      </div>

      <!-- Action Buttons: CSV & PDF Export -->
      <div class="d-flex align-items-center gap-2">
        <button id="btn-export-csv" class="btn btn-hub-secondary">
          <i class="bi bi-file-earmark-spreadsheet-fill text-success"></i> Export CSV
        </button>
        <button id="btn-export-pdf" class="btn btn-hub-primary">
          <i class="bi bi-file-earmark-pdf-fill text-white"></i> Print / Save as PDF
        </button>
      </div>
    </div>

    <!-- 1. KPI Stats Cards Row -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(99, 102, 241, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">Total Assigned</span>
            <i class="bi bi-stack text-primary fs-5"></i>
          </div>
          <div class="stat-value text-white" id="kpi-total-tasks">--</div>
          <span class="text-muted" style="font-size: 0.75rem;">Department workflows</span>
        </div>
      </div>

      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(16, 185, 129, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">Completion Rate</span>
            <i class="bi bi-check2-circle text-success fs-5"></i>
          </div>
          <div class="stat-value text-success" id="kpi-completion-rate">--%</div>
          <span class="text-muted" style="font-size: 0.75rem;">Fulfillment benchmark</span>
        </div>
      </div>

      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(16, 185, 129, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">On-Time</span>
            <i class="bi bi-check-circle-fill text-success fs-5"></i>
          </div>
          <div class="stat-value text-success" id="kpi-completed-on-time">--</div>
          <span class="text-muted" style="font-size: 0.75rem;">Prior to deadline</span>
        </div>
      </div>

      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(251, 191, 36, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">Completed Late</span>
            <i class="bi bi-clock-history text-warning fs-5"></i>
          </div>
          <div class="stat-value text-warning" id="kpi-completed-late">--</div>
          <span class="text-muted" style="font-size: 0.75rem;">Post-deadline delivery</span>
        </div>
      </div>

      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(14, 165, 233, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">In Progress</span>
            <i class="bi bi-hourglass-split text-info fs-5"></i>
          </div>
          <div class="stat-value text-info" id="kpi-in-progress">--</div>
          <span class="text-muted" style="font-size: 0.75rem;">Active tasks</span>
        </div>
      </div>

      <div class="col-6 col-md-3 col-xl">
        <div class="glass-panel stat-card" style="--accent-glow: rgba(239, 68, 68, 0.2);">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="stat-label">Overdue</span>
            <i class="bi bi-exclamation-triangle text-danger fs-5"></i>
          </div>
          <div class="stat-value text-danger" id="kpi-overdue">--</div>
          <span class="text-muted" style="font-size: 0.75rem;">Action needed</span>
        </div>
      </div>
    </div>

    <!-- 2. Visual Charts Row -->
    <div class="row g-4 mb-4">
      <!-- Monthly Trends Chart -->
      <div class="col-12 col-lg-8">
        <div class="glass-panel p-4 h-100">
          <div class="d-flex align-items-center justify-content-between mb-3">
            <div>
              <h5 class="mb-0 text-white" style="font-size: 1.05rem;">Task Fulfillment Monthly Trends</h5>
              <span class="text-muted" style="font-size: 0.8rem;">Comparison of assigned tasks vs completed milestones</span>
            </div>
            <span class="badge bg-primary bg-opacity-25 text-primary border border-primary border-opacity-25" style="font-size: 0.75rem;">
              Live Metric
            </span>
          </div>
          <div class="chart-box">
            <canvas id="chart-monthly-trends"></canvas>
          </div>
        </div>
      </div>

      <!-- Category Breakdown Chart -->
      <div class="col-12 col-lg-4">
        <div class="glass-panel p-4 h-100">
          <div class="d-flex align-items-center justify-content-between mb-3">
            <div>
              <h5 class="mb-0 text-white" style="font-size: 1.05rem;">Department Domain Distribution</h5>
              <span class="text-muted" style="font-size: 0.8rem;">Classification by work committee</span>
            </div>
          </div>
          <div class="chart-box">
            <canvas id="chart-category-breakdown"></canvas>
          </div>
        </div>
      </div>
    </div>

    <!-- 3. Faculty Performance Table & Filters -->
    <div class="glass-panel p-4">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
        <div>
          <h5 class="mb-0 text-white" style="font-size: 1.1rem;">Faculty Performance & Task Allocation Matrix</h5>
          <span class="text-muted" id="faculty-count" style="font-size: 0.82rem;">Loading faculty records...</span>
        </div>

        <!-- Filters inside Table Card -->
        <div class="d-flex flex-wrap align-items-center gap-2 no-print-zone">
          <div class="input-group" style="width: 250px;">
            <span class="input-group-text bg-transparent border-end-0 text-muted" style="border-color: var(--glass-border);">
              <i class="bi bi-search"></i>
            </span>
            <input 
              type="text" 
              id="faculty-search-input" 
              class="form-control form-control-hub border-start-0" 
              placeholder="Filter by faculty name or domain..."
              style="padding: 0.45rem 0.75rem; font-size: 0.85rem;"
            >
          </div>

          <select id="faculty-status-filter" class="form-select-hub" style="width: 170px; padding: 0.45rem 0.75rem; font-size: 0.85rem;">
            <option value="all">All Performance Tiers</option>
            <option value="Outstanding">Outstanding (>95%)</option>
            <option value="Excellent">Excellent (90-95%)</option>
            <option value="Average">Average (70-89%)</option>
            <option value="Needs Attention">Needs Attention (&lt;70%)</option>
          </select>
        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <table class="table-hub">
          <thead>
            <tr>
              <th>Faculty Member</th>
              <th>Specialization Domain</th>
              <th class="text-center">Assigned</th>
              <th class="text-center">On-Time</th>
              <th class="text-center">Late</th>
              <th class="text-center">In Progress</th>
              <th class="text-center">Overdue</th>
              <th class="text-center">Pending</th>
              <th>Completion Progress & Tier</th>
            </tr>
          </thead>
          <tbody id="faculty-table-body">
            <!-- Populated via reports.js -->
          </tbody>
        </table>
      </div>

      <!-- Print Footer Note -->
      <div class="print-header mt-5">
        <div class="d-flex justify-content-between align-items-center">
          <div style="color: #444; font-size: 0.85rem;">Verified by Head of the Department (CSE)</div>
          <div style="border-top: 1px solid #444; width: 200px; text-align: center; font-size: 0.85rem; padding-top: 5px;">HOD Signature</div>
        </div>
      </div>

    </div>

  </main>

  <!-- External CDNs: Bootstrap & Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

  <!-- Application Modules -->
  <script src="../assets/js/api.js"></script>
  <script src="../assets/js/notifications.js"></script>
  <script src="../assets/js/reports.js"></script>
</body>
</html>
