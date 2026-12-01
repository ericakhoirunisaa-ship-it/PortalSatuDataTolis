/* ============================================================
   admin.js — Satu Data Toli-Toli Admin Panel JS
   ============================================================ */

'use strict';

/* ── SIDEBAR TOGGLE ─────────────────────────────────────────────────────── */
(function initSidebar() {
  const sidebar = document.getElementById('adminSidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const toggle  = document.getElementById('toggleSidebar');
  if (!sidebar || !toggle) return;

  const open  = () => { sidebar.classList.add('open'); overlay.classList.add('show'); };
  const close = () => { sidebar.classList.remove('open'); overlay.classList.remove('show'); };

  toggle.addEventListener('click', () => sidebar.classList.contains('open') ? close() : open());
  overlay.addEventListener('click', close);
})();

/* ── AUTO-SLUG FROM TITLE ───────────────────────────────────────────────── */
(function initSlugGenerator() {
  const titleInput = document.getElementById('input-title');
  const slugInput  = document.getElementById('input-slug');
  if (!titleInput || !slugInput) return;

  let userEditedSlug = slugInput.value.length > 0;

  slugInput.addEventListener('input', () => { userEditedSlug = true; });

  titleInput.addEventListener('input', () => {
    if (userEditedSlug) return;
    slugInput.value = slugify(titleInput.value);
  });

  function slugify(text) {
    return text
      .toLowerCase()
      .replace(/[àáâã]/g,'a').replace(/[èéêë]/g,'e').replace(/[ìíîï]/g,'i')
      .replace(/[òóôõ]/g,'o').replace(/[ùúûü]/g,'u').replace(/ñ/g,'n')
      .replace(/[^a-z0-9\s-]/g,'')
      .replace(/[\s-]+/g,'-')
      .replace(/^-+|-+$/g,'');
  }
})();

/* ── CONFIRM DELETE ─────────────────────────────────────────────────────── */
document.addEventListener('click', function(e) {
  const btn = e.target.closest('[data-confirm]');
  if (!btn) return;
  const msg = btn.dataset.confirm || 'Apakah Anda yakin ingin menghapus item ini?';
  if (!confirm(msg)) e.preventDefault();
});

/* ── FILE UPLOAD PREVIEW ────────────────────────────────────────────────── */
(function initFilePreview() {
  document.querySelectorAll('input[type=file]').forEach(input => {
    const preview = document.getElementById('preview-' + input.id);
    if (!preview) return;
    input.addEventListener('change', () => {
      if (input.files.length > 0) {
        const f    = input.files[0];
        const size = f.size >= 1048576
          ? (f.size / 1048576).toFixed(1) + ' MB'
          : (f.size / 1024).toFixed(0) + ' KB';
        preview.innerHTML =
          `<i class="fas fa-file me-1 text-success"></i><strong>${escHtml(f.name)}</strong> <span class="text-muted">(${size})</span>`;
      } else {
        preview.innerHTML = '';
      }
    });
  });
})();

/* ── FORM VALIDATION FEEDBACK ───────────────────────────────────────────── */
(function initFormValidation() {
  document.querySelectorAll('form.needs-validation').forEach(form => {
    form.addEventListener('submit', e => {
      if (!form.checkValidity()) {
        e.preventDefault();
        e.stopPropagation();
      }
      form.classList.add('was-validated');
    });
  });
})();

/* ── BULK SELECT ────────────────────────────────────────────────────────── */
(function initBulkSelect() {
  const selectAll = document.getElementById('select-all');
  if (!selectAll) return;

  selectAll.addEventListener('change', () => {
    document.querySelectorAll('.row-checkbox').forEach(cb => {
      cb.checked = selectAll.checked;
    });
    updateBulkBar();
  });

  document.querySelectorAll('.row-checkbox').forEach(cb => {
    cb.addEventListener('change', updateBulkBar);
  });

  function updateBulkBar() {
    const checked = document.querySelectorAll('.row-checkbox:checked').length;
    const bulkBar = document.getElementById('bulk-action-bar');
    if (bulkBar) {
      bulkBar.style.display = checked > 0 ? 'flex' : 'none';
      const countEl = document.getElementById('bulk-count');
      if (countEl) countEl.textContent = checked;
    }
  }
})();

/* ── DASHBOARD DOWNLOAD CHART ───────────────────────────────────────────── */
(function initDashboardChart() {
  const canvas = document.getElementById('downloads-chart');
  if (!canvas || typeof Chart === 'undefined') return;

  const labels = JSON.parse(canvas.dataset.labels || '[]');
  const values = JSON.parse(canvas.dataset.values || '[]');

  new Chart(canvas, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'Unduhan',
        data: values,
        backgroundColor: 'rgba(21,101,192,.75)',
        borderRadius: 5,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: { beginAtZero: true, ticks: { stepSize: 1 } },
        x: { grid: { display: false } }
      }
    }
  });
})();

/* ── AUTO-DISMISS ALERTS ────────────────────────────────────────────────── */
(function autoDismissAlerts() {
  document.querySelectorAll('.alert-dismissible').forEach(alert => {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert && bootstrap.Alert.getOrCreateInstance
        ? bootstrap.Alert.getOrCreateInstance(alert)
        : null;
      if (bsAlert) bsAlert.close();
      else alert.style.display = 'none';
    }, 5000);
  });
})();

/* ── UTILITY ────────────────────────────────────────────────────────────── */
function escHtml(str) {
  return String(str)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
