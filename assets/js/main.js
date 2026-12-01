/* ============================================================
   main.js — Satu Data Toli-Toli Portal (API-driven)
   ============================================================ */

'use strict';

/* ── API CONFIGURATION ──────────────────────────────────────────────────── */
const API_BASE = '/api/v1';   // change to absolute URL in production

/**
 * Generic API fetch helper with static-data fallback.
 * @param {string} endpoint   e.g. '/datasets?featured=1'
 * @param {object} [opts]     fetch options
 * @returns {Promise<{data, meta}>}
 */
async function apiFetch(endpoint, opts = {}) {
  const url = API_BASE + endpoint;
  const res = await fetch(url, {
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    ...opts,
  });
  if (!res.ok) {
    const err = await res.json().catch(() => ({}));
    throw new Error(err.error || `HTTP ${res.status}`);
  }
  return res.json();
}

/* ── SPINNER HELPER ─────────────────────────────────────────────────────── */
function showSpinner(el) {
  el.innerHTML = `
    <div class="col-12 text-center py-5">
      <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
      </div>
      <p class="text-muted mt-3 small">Memuat data...</p>
    </div>`;
}

function showError(el, msg = 'Gagal memuat data. Silakan coba lagi.') {
  el.innerHTML = `
    <div class="col-12 text-center py-5">
      <i class="fas fa-exclamation-triangle fa-2x text-warning mb-3 d-block"></i>
      <p class="text-muted">${escHtml(msg)}</p>
    </div>`;
}

function escHtml(str) {
  return String(str)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}

/* ------------------------------------------------------------------ */
/*  1. NAVBAR — sticky shadow + active link                            */
/* ------------------------------------------------------------------ */
(function initNavbar() {
  const navbar = document.querySelector('.navbar-custom');
  if (!navbar) return;

  const onScroll = () => {
    navbar.classList.toggle('scrolled', window.scrollY > 50);
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  const path = window.location.pathname.split('/').pop() || 'index.html';
  document.querySelectorAll('.navbar-nav .nav-link').forEach(link => {
    const href = link.getAttribute('href') || '';
    if (href === path || (path === '' && href === 'index.html')) {
      link.classList.add('active');
    }
  });
})();

/* ------------------------------------------------------------------ */
/*  2. BACK TO TOP                                                      */
/* ------------------------------------------------------------------ */
(function initBackToTop() {
  const btn = document.getElementById('back-to-top');
  if (!btn) return;
  window.addEventListener('scroll', () => btn.classList.toggle('visible', window.scrollY > 400), { passive: true });
  btn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
})();

/* ------------------------------------------------------------------ */
/*  3. COUNTER ANIMATION (IntersectionObserver)                        */
/* ------------------------------------------------------------------ */
(function initCounters() {
  const counters = document.querySelectorAll('.stat-number[data-target]');
  if (!counters.length) return;

  const easeOut = t => 1 - Math.pow(1 - t, 3);
  const animateCounter = el => {
    const target   = parseInt(el.dataset.target, 10);
    const duration = 1800;
    const start    = performance.now();
    const tick = now => {
      const p = Math.min((now - start) / duration, 1);
      el.textContent = Math.round(easeOut(p) * target).toLocaleString('id-ID');
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  };

  const observer = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (e.isIntersecting) { animateCounter(e.target); observer.unobserve(e.target); }
    });
  }, { threshold: 0.4 });

  counters.forEach(c => observer.observe(c));
})();

/* ------------------------------------------------------------------ */
/*  4. HERO SEARCH                                                      */
/* ------------------------------------------------------------------ */
(function initHeroSearch() {
  const form = document.getElementById('hero-search-form');
  if (!form) return;
  form.addEventListener('submit', e => {
    e.preventDefault();
    const q = document.getElementById('hero-search-input').value.trim();
    if (q) window.location.href = `dataset.html?q=${encodeURIComponent(q)}`;
  });
})();

/* ------------------------------------------------------------------ */
/*  5. HOMEPAGE — stats counters (API) + featured datasets             */
/* ------------------------------------------------------------------ */
(function initHomepage() {
  const statsRoot = document.querySelector('[data-stats-target]');
  const container = document.getElementById('home-datasets-container');
  if (!statsRoot && !container) return;

  // ── Stats counters ──────────────────────────────────────────────────
  if (statsRoot) {
    apiFetch('/stats')
      .then(res => {
        const s = res.data || {};
        const setCounter = (attr, val) => {
          const el = document.querySelector(`.stat-number[data-stat="${attr}"]`);
          if (el) {
            el.dataset.target = val;
            // Trigger animation manually
            const easeOut = t => 1 - Math.pow(1 - t, 3);
            const start = performance.now();
            const tick = now => {
              const p = Math.min((now - start) / 1800, 1);
              el.textContent = Math.round(easeOut(p) * val).toLocaleString('id-ID');
              if (p < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
          }
        };
        setCounter('total_datasets',      s.total_datasets      || 0);
        setCounter('total_organizations', s.total_organizations || 0);
        setCounter('total_downloads',     s.total_downloads     || 0);
        setCounter('total_categories',    s.total_categories    || 0);
      })
      .catch(() => {
        // Fallback: use whatever data-target the HTML already has (static)
        document.querySelectorAll('.stat-number[data-target]').forEach(el => {
          if (!el.textContent || el.textContent === '0') {
            el.textContent = parseInt(el.dataset.target, 10).toLocaleString('id-ID');
          }
        });
      });
  }

  // ── Featured datasets ───────────────────────────────────────────────
  if (!container) return;

  showSpinner(container);

  apiFetch('/datasets?featured=1&per_page=6&sort=newest')
    .then(res => {
      const list = res.data || [];
      if (!list.length) throw new Error('Tidak ada dataset unggulan.');
      container.innerHTML = list.map(ds => datasetCardHTML(normalizeApiDataset(ds))).join('');
    })
    .catch(() => {
      // Fallback to static data.js
      if (typeof datasets !== 'undefined') {
        const featured = datasets.filter(d => d.featured).slice(0, 6);
        container.innerHTML = featured.map(ds => datasetCardHTML(ds)).join('');
      } else {
        showError(container, 'Dataset unggulan tidak tersedia.');
      }
    });
})();

/* ------------------------------------------------------------------ */
/*  6. DATASET CARD HTML BUILDER                                        */
/* ------------------------------------------------------------------ */
function datasetCardHTML(ds) {
  const formats   = Array.isArray(ds.formats) ? ds.formats : (ds.files ? ds.files.map(f => f.format) : []);
  const fmtBadges = formats.map(f => `<span class="fmt-badge fmt-${escHtml(f)}">${escHtml(f)}</span>`).join('');
  const dateStr   = ds.date
    ? new Date(ds.date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
    : (ds.published_at ? new Date(ds.published_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
  const orgName   = ds.organization?.name || ds.organization || '';
  const catName   = ds.category?.name     || ds.category     || '';
  const downloads = ds.downloads !== undefined ? ds.downloads : (ds.total_downloads || 0);
  const detailUrl = `dataset-detail.html?id=${ds.id}`;

  return `
    <div class="col-md-6 col-xl-4 mb-4">
      <div class="dataset-card">
        <div class="dataset-card-top">
          <span class="dataset-category-badge"><i class="fas fa-tag me-1"></i>${escHtml(catName)}</span>
        </div>
        <h6 class="dataset-card-title">
          <a href="${detailUrl}">${escHtml(ds.title)}</a>
        </h6>
        <p class="dataset-card-desc">${escHtml(ds.description)}</p>
        <div class="dataset-formats">${fmtBadges}</div>
        <div class="dataset-card-footer">
          <span class="org-name"><i class="fas fa-building me-1"></i>${escHtml(orgName)}</span>
          <span class="meta-item"><i class="fas fa-download"></i> ${Number(downloads).toLocaleString('id-ID')}</span>
          <span class="meta-item"><i class="fas fa-calendar-alt"></i> ${escHtml(dateStr)}</span>
        </div>
      </div>
    </div>`;
}

/**
 * Normalize API dataset response to match the shape expected by datasetCardHTML.
 */
function normalizeApiDataset(ds) {
  return {
    ...ds,
    formats: ds.files ? ds.files.map(f => f.format) : [],
    date:    ds.published_at || ds.created_at,
  };
}

/* ------------------------------------------------------------------ */
/*  7. DATASET LISTING PAGE (dataset.html)                             */
/* ------------------------------------------------------------------ */
(function initDatasetListing() {
  const listingContainer = document.getElementById('dataset-listing');
  if (!listingContainer) return;

  const urlParams     = new URLSearchParams(window.location.search);
  const initQ         = urlParams.get('q')       || '';
  const initCat       = urlParams.get('kategori') || '';
  const initOrg       = urlParams.get('org')      || '';

  const searchInput   = document.getElementById('search-dataset-input');
  const sortSelect    = document.getElementById('sort-select');
  const resultsCount  = document.getElementById('results-count');
  const paginationEl  = document.getElementById('pagination-wrap');
  const selOrg        = document.getElementById('filter-org');
  const selTahun      = document.getElementById('filter-tahun');
  const resetBtn      = document.getElementById('filter-reset-btn');

  // Set initial values
  if (initQ   && searchInput) searchInput.value = initQ;
  if (initOrg && selOrg)      selOrg.value = initOrg;
  if (initCat) {
    const cb = document.querySelector(`.filter-kategori[value="${initCat}"]`);
    if (cb) cb.checked = true;
  }

  let currentPage = 1;
  const perPage   = 12;

  // ── Fetch from API ─────────────────────────────────────────────────────────
  const fetchDatasets = (page = 1) => {
    const q       = searchInput ? searchInput.value.trim() : '';
    const cats    = Array.from(document.querySelectorAll('.filter-kategori:checked')).map(e => e.value);
    const fmts    = Array.from(document.querySelectorAll('.filter-format:checked')).map(e => e.value);
    const orgVal  = selOrg   ? selOrg.value   : '';
    const tahun   = selTahun ? selTahun.value : '';
    const sort    = sortSelect ? sortSelect.value : 'newest';

    const params = new URLSearchParams({
      page, per_page: perPage,
      ...(q       && { q }),
      ...(cats[0] && { category: cats[0] }),  // API supports one category filter
      ...(fmts[0] && { format: fmts[0] }),
      ...(orgVal  && { organization: orgVal }),
      ...(tahun   && { year: tahun }),
      ...(sort    && { sort }),
    });

    showSpinner(listingContainer);

    apiFetch(`/datasets?${params.toString()}`)
      .then(res => {
        const list  = res.data || [];
        const meta  = res.meta || {};
        const total = meta.total || list.length;
        const pages = meta.pages || Math.ceil(total / perPage);

        if (resultsCount) {
          resultsCount.innerHTML = `Menampilkan <strong>${list.length}</strong> dari <strong>${total}</strong> dataset`;
        }

        listingContainer.innerHTML = list.length
          ? list.map(ds => datasetCardHTML(normalizeApiDataset(ds))).join('')
          : `<div class="col-12 text-center py-5">
               <i class="fas fa-search fa-3x text-muted mb-3 d-block"></i>
               <h5 class="text-muted">Dataset tidak ditemukan</h5>
               <p class="text-muted small">Coba ubah kata kunci atau filter pencarian Anda.</p>
             </div>`;

        renderPagination(pages, page);
      })
      .catch(() => {
        // Fallback to static data.js
        if (typeof datasets !== 'undefined') {
          applyStaticFilters();
        } else {
          showError(listingContainer);
        }
      });
  };

  // ── Static data fallback ───────────────────────────────────────────────────
  const applyStaticFilters = () => {
    if (typeof datasets === 'undefined') return;
    const q       = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const cats    = Array.from(document.querySelectorAll('.filter-kategori:checked')).map(e => e.value);
    const fmts    = Array.from(document.querySelectorAll('.filter-format:checked')).map(e => e.value);
    const orgVal  = selOrg   ? selOrg.value   : '';
    const tahun   = selTahun ? selTahun.value : '';
    const sort    = sortSelect ? sortSelect.value : 'newest';

    let filtered = datasets.filter(ds => {
      const matchQ   = !q || ds.title.toLowerCase().includes(q) || ds.description.toLowerCase().includes(q);
      const matchCat = !cats.length  || cats.includes(ds.categorySlug);
      const matchFmt = !fmts.length  || fmts.some(f => ds.formats.includes(f));
      const matchOrg = !orgVal || ds.orgSlug === orgVal;
      const matchYr  = !tahun  || String(ds.year) === tahun;
      return matchQ && matchCat && matchFmt && matchOrg && matchYr;
    });

    filtered.sort((a, b) => {
      if (sort === 'newest')    return new Date(b.date) - new Date(a.date);
      if (sort === 'oldest')    return new Date(a.date) - new Date(b.date);
      if (sort === 'downloads') return b.downloads - a.downloads;
      if (sort === 'az')        return a.title.localeCompare(b.title, 'id');
      return 0;
    });

    const total      = filtered.length;
    const totalPages = Math.ceil(total / perPage);
    const start      = (currentPage - 1) * perPage;
    const pageData   = filtered.slice(start, start + perPage);

    if (resultsCount) {
      resultsCount.innerHTML = `Menampilkan <strong>${pageData.length}</strong> dari <strong>${total}</strong> dataset`;
    }
    listingContainer.innerHTML = pageData.length
      ? pageData.map(ds => datasetCardHTML(ds)).join('')
      : `<div class="col-12 text-center py-5">
           <i class="fas fa-search fa-3x text-muted mb-3 d-block"></i>
           <h5 class="text-muted">Dataset tidak ditemukan</h5>
         </div>`;
    renderPagination(totalPages, currentPage);
  };

  const renderPagination = (totalPages, page) => {
    if (!paginationEl) return;
    if (totalPages <= 1) { paginationEl.innerHTML = ''; return; }

    let html = '<ul class="pagination justify-content-center">';
    html += `<li class="page-item ${page === 1 ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${page - 1}"><i class="fas fa-chevron-left"></i></a></li>`;
    for (let i = 1; i <= totalPages; i++) {
      html += `<li class="page-item ${i === page ? 'active' : ''}"><a class="page-link" href="#" data-page="${i}">${i}</a></li>`;
    }
    html += `<li class="page-item ${page === totalPages ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${page + 1}"><i class="fas fa-chevron-right"></i></a></li></ul>`;
    paginationEl.innerHTML = html;

    paginationEl.querySelectorAll('.page-link').forEach(link => {
      link.addEventListener('click', e => {
        e.preventDefault();
        const pg = parseInt(link.dataset.page, 10);
        if (pg >= 1 && pg <= totalPages) {
          currentPage = pg;
          fetchDatasets(pg);
          listingContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    });
  };

  const triggerFetch = () => { currentPage = 1; fetchDatasets(1); };

  if (searchInput) {
    let debounce;
    searchInput.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(triggerFetch, 350); });
  }
  if (sortSelect)   sortSelect.addEventListener('change', triggerFetch);
  if (selOrg)       selOrg.addEventListener('change', triggerFetch);
  if (selTahun)     selTahun.addEventListener('change', triggerFetch);
  document.querySelectorAll('.filter-kategori, .filter-format').forEach(el => el.addEventListener('change', triggerFetch));

  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      document.querySelectorAll('.filter-kategori, .filter-format').forEach(e => e.checked = false);
      if (selOrg)   selOrg.value   = '';
      if (selTahun) selTahun.value = '';
      triggerFetch();
    });
  }

  fetchDatasets(1);
})();

/* ------------------------------------------------------------------ */
/*  8. DATASET DETAIL PAGE (dataset-detail.html)                       */
/* ------------------------------------------------------------------ */
(function initDatasetDetail() {
  const detailRoot = document.getElementById('dataset-detail-root');
  if (!detailRoot) return;

  const params = new URLSearchParams(window.location.search);
  const id     = params.get('id') || '1';

  const renderDetail = (ds) => {
    // Normalize
    const formats   = ds.files ? ds.files.map(f => f.format) : (ds.formats || []);
    const orgName   = ds.organization?.name || ds.organization || '';
    const catName   = ds.category?.name     || ds.category     || '';
    const dateStr   = (ds.published_at || ds.date)
      ? new Date(ds.published_at || ds.date).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
      : '';
    const tags      = Array.isArray(ds.tags) ? ds.tags : (typeof ds.tags === 'string' ? ds.tags.split(',').map(t => t.trim()) : []);

    document.getElementById('detail-title')   && (document.getElementById('detail-title').textContent   = ds.title);
    document.getElementById('detail-desc')    && (document.getElementById('detail-desc').textContent    = ds.description);
    document.getElementById('meta-org')       && (document.getElementById('meta-org').textContent       = orgName);
    document.getElementById('meta-category')  && (document.getElementById('meta-category').textContent  = catName);
    document.getElementById('meta-license')   && (document.getElementById('meta-license').textContent   = ds.license || 'CC-BY 4.0');
    document.getElementById('meta-date')      && (document.getElementById('meta-date').textContent      = dateStr);
    document.getElementById('meta-formats')   && (document.getElementById('meta-formats').textContent   = formats.join(', '));

    const tagsEl = document.getElementById('detail-tags');
    if (tagsEl) tagsEl.innerHTML = tags.map(t => `<span class="tag-chip">${escHtml(t)}</span>`).join('');

    // Download buttons
    const downloadWrap = document.getElementById('download-buttons');
    if (downloadWrap) {
      const icons = { CSV:'fa-file-csv', XLS:'fa-file-excel', XLSX:'fa-file-excel', PDF:'fa-file-pdf', JSON:'fa-file-code', ODS:'fa-file-alt' };
      if (ds.files && ds.files.length) {
        downloadWrap.innerHTML = ds.files.map(f =>
          `<button class="download-btn download-btn-${f.format.toLowerCase()}"
             onclick="trackDownload(${f.id}, '${escHtml(f.format)}', this)">
             <i class="fas ${icons[f.format] || 'fa-download'}"></i> Unduh ${escHtml(f.format)}
           </button>`
        ).join('');
      } else {
        downloadWrap.innerHTML = formats.map(fmt =>
          `<button class="download-btn download-btn-${fmt.toLowerCase()}"
             onclick="simulateDownload('${escHtml(fmt)}')">
             <i class="fas ${icons[fmt] || 'fa-download'}"></i> Unduh ${escHtml(fmt)}
           </button>`
        ).join('');
      }
    }

    // Related
    const relatedEl = document.getElementById('related-datasets');
    if (relatedEl && ds.related) {
      relatedEl.innerHTML = ds.related.map(r => datasetCardHTML(normalizeApiDataset(r))).join('');
    }

    // Breadcrumb
    const breadcrumb = document.getElementById('breadcrumb-title');
    if (breadcrumb) breadcrumb.textContent = ds.title.length > 60 ? ds.title.slice(0, 60) + '…' : ds.title;

    document.title = `${ds.title} — Satu Data Toli-Toli`;
  };

  apiFetch(`/datasets/${id}`)
    .then(res => { renderDetail(res.data || res); })
    .catch(() => {
      // Fallback to static data.js
      if (typeof datasets !== 'undefined') {
        const numId = parseInt(id, 10);
        const ds    = datasets.find(d => d.id === numId) || datasets[0];
        renderDetail(ds);
      }
    });
})();

/* ------------------------------------------------------------------ */
/*  9. CHART (Dataset Detail)                                           */
/* ------------------------------------------------------------------ */
(function initDetailChart() {
  const canvas = document.getElementById('detail-chart');
  if (!canvas || typeof Chart === 'undefined') return;

  const params = new URLSearchParams(window.location.search);
  const id     = parseInt(params.get('id'), 10) || 1;
  let chartConfig;

  if (id === 1) {
    chartConfig = {
      type: 'bar',
      data: {
        labels: ['Baolan', 'Galang', 'Ogodeide', 'Dampelas', 'Dondo', 'Lampasio', 'Basidondo', 'Toli-Toli Utara'],
        datasets: [
          { label: 'Laki-Laki', data: [28431, 15234, 8123, 9876, 11432, 7234, 6543, 5678], backgroundColor: 'rgba(21,101,192,0.8)', borderRadius: 4 },
          { label: 'Perempuan', data: [27892, 14987, 7956, 9654, 11108, 7012, 6321, 5432], backgroundColor: 'rgba(46,125,50,0.8)',  borderRadius: 4 },
        ]
      },
      options: { responsive: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true, ticks: { callback: v => v.toLocaleString('id-ID') } } } }
    };
  } else if (id === 2) {
    chartConfig = {
      type: 'doughnut',
      data: {
        labels: ['Pendapatan Daerah', 'Belanja Daerah', 'Pembiayaan'],
        datasets: [{ data: [1234567890000, 1456789000000, 222221110000], backgroundColor: ['rgba(21,101,192,.85)','rgba(230,81,0,.85)','rgba(46,125,50,.85)'], borderWidth: 2 }]
      },
      options: { responsive: true, plugins: { legend: { position: 'right' }, tooltip: { callbacks: { label: ctx => `Rp ${ctx.parsed.toLocaleString('id-ID')}` } } } }
    };
  } else {
    chartConfig = {
      type: 'line',
      data: {
        labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'],
        datasets: [{ label: 'Jumlah', data: [120,145,132,160,178,155,189,201,195,210,230,215], borderColor: '#1565C0', backgroundColor: 'rgba(21,101,192,.1)', tension: 0.4, fill: true, pointBackgroundColor: '#1565C0' }]
      },
      options: { responsive: true, plugins: { legend: { position: 'top' } }, scales: { y: { beginAtZero: true } } }
    };
  }
  new Chart(canvas, chartConfig);
})();

/* ------------------------------------------------------------------ */
/*  10. ORGANISATIONS PAGE (organisasi.html)                           */
/* ------------------------------------------------------------------ */
(function initOrgsPage() {
  const orgContainer    = document.getElementById('org-grid');
  const orgSearchInput  = document.getElementById('org-search-input');
  if (!orgContainer) return;

  let allOrgs = [];

  const renderOrgs = (data) => {
    orgContainer.innerHTML = data.map(org => `
      <div class="col-6 col-sm-4 col-md-3 col-lg-3 mb-4 org-item" data-name="${escHtml(org.name.toLowerCase())}">
        <a href="dataset.html?org=${escHtml(org.slug)}" class="org-card">
          <div class="org-icon-wrap">
            <i class="${escHtml(org.icon || 'fas fa-building')}"></i>
          </div>
          <div class="org-name">${escHtml(org.name)}</div>
          <span class="org-dataset-badge">
            <i class="fas fa-database"></i> ${Number(org.dataset_count || org.datasetCount || 0).toLocaleString('id-ID')} dataset
          </span>
        </a>
      </div>
    `).join('');
  };

  showSpinner(orgContainer);

  apiFetch('/organizations')
    .then(res => {
      allOrgs = res.data || [];
      renderOrgs(allOrgs);
    })
    .catch(() => {
      if (typeof organizations !== 'undefined') {
        allOrgs = organizations;
        renderOrgs(allOrgs);
      } else {
        showError(orgContainer);
      }
    });

  if (orgSearchInput) {
    orgSearchInput.addEventListener('input', () => {
      const q        = orgSearchInput.value.trim().toLowerCase();
      const filtered = q ? allOrgs.filter(o => o.name.toLowerCase().includes(q) || (o.description || '').toLowerCase().includes(q)) : allOrgs;
      renderOrgs(filtered);
    });
  }
})();

/* ------------------------------------------------------------------ */
/*  11. KATEGORI PAGE (kategori.html)                                  */
/* ------------------------------------------------------------------ */
(function initKategoriPage() {
  const katContainer = document.getElementById('kategori-grid');
  if (!katContainer) return;

  showSpinner(katContainer);

  apiFetch('/categories')
    .then(res => {
      const cats = res.data || [];
      katContainer.innerHTML = cats.map(cat => `
        <div class="col-6 col-sm-4 col-md-3 mb-4">
          <a href="dataset.html?kategori=${escHtml(cat.slug)}" class="kategori-card">
            <div class="kategori-icon-wrap" style="background: linear-gradient(135deg, ${escHtml(cat.color)}, ${escHtml(cat.color)}cc);">
              <i class="${escHtml(cat.icon || 'fas fa-folder')}"></i>
            </div>
            <div class="kat-name">${escHtml(cat.name)}</div>
            <div class="kat-count"><i class="fas fa-database me-1"></i>${Number(cat.dataset_count || 0).toLocaleString('id-ID')} dataset</div>
          </a>
        </div>
      `).join('');
    })
    .catch(() => {
      if (typeof categories !== 'undefined') {
        katContainer.innerHTML = categories.map(cat => `
          <div class="col-6 col-sm-4 col-md-3 mb-4">
            <a href="dataset.html?kategori=${cat.slug}" class="kategori-card">
              <div class="kategori-icon-wrap" style="background: linear-gradient(135deg, ${cat.color}, ${cat.color}cc);">
                <i class="fas ${cat.icon}"></i>
              </div>
              <div class="kat-name">${escHtml(cat.name)}</div>
              <div class="kat-count"><i class="fas fa-database me-1"></i>${cat.datasetCount} dataset</div>
            </a>
          </div>
        `).join('');
      } else {
        showError(katContainer);
      }
    });
})();

/* ------------------------------------------------------------------ */
/*  12. FAQ ACCORDION (tentang.html)                                   */
/* ------------------------------------------------------------------ */
(function initFAQ() {
  document.querySelectorAll('.faq-question').forEach(q => {
    q.addEventListener('click', () => {
      const item    = q.closest('.faq-item');
      const wasOpen = item.classList.contains('open');
      document.querySelectorAll('.faq-item.open').forEach(i => i.classList.remove('open'));
      if (!wasOpen) item.classList.add('open');
    });
  });
})();

/* ------------------------------------------------------------------ */
/*  13. HOME NEWS RENDER                                                */
/* ------------------------------------------------------------------ */
(function initHomeNews() {
  const newsContainer = document.getElementById('home-news-container');
  if (!newsContainer) return;
  if (typeof newsItems === 'undefined') return;

  const icons = { 'Pengumuman': 'fa-bullhorn', 'Data Baru': 'fa-database', 'Kegiatan': 'fa-calendar-check' };
  newsContainer.innerHTML = newsItems.map(news => {
    const dateStr = new Date(news.date).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const icon    = icons[news.category] || 'fa-newspaper';
    return `
      <div class="col-md-4 mb-4">
        <div class="news-card">
          <div class="news-card-img"><i class="fas ${icon}"></i></div>
          <div class="news-card-body">
            <span class="news-category-badge">${escHtml(news.category)}</span>
            <h6 class="news-card-title"><a href="#">${escHtml(news.title)}</a></h6>
            <p class="news-card-summary">${escHtml(news.summary)}</p>
            <div class="news-meta"><i class="fas fa-calendar-alt"></i> ${escHtml(dateStr)}</div>
          </div>
        </div>
      </div>`;
  }).join('');
})();

/* ------------------------------------------------------------------ */
/*  14. DOWNLOAD — real API tracking                                    */
/* ------------------------------------------------------------------ */
function trackDownload(fileId, format, btn) {
  const originalHTML = btn.innerHTML;
  btn.innerHTML      = `<i class="fas fa-spinner fa-spin"></i> Mengunduh...`;
  btn.disabled       = true;

  // Open download URL — the API tracks the download server-side
  window.location.href = `${API_BASE}/download/${fileId}`;

  // Re-enable button after short delay
  setTimeout(() => {
    btn.innerHTML = `<i class="fas fa-check"></i> Selesai`;
    setTimeout(() => {
      btn.innerHTML = originalHTML;
      btn.disabled  = false;
    }, 1500);
  }, 1200);
}

/* Legacy simulate (used when API files are not available) */
function simulateDownload(format) {
  const btn          = event.currentTarget;
  const originalText = btn.innerHTML;
  btn.innerHTML      = `<i class="fas fa-spinner fa-spin"></i> Mengunduh...`;
  btn.disabled       = true;
  setTimeout(() => {
    btn.innerHTML = `<i class="fas fa-check"></i> Selesai`;
    setTimeout(() => { btn.innerHTML = originalText; btn.disabled = false; }, 1500);
  }, 1200);
}
