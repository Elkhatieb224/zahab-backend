// Zahab Admin Interactive Helpers
document.addEventListener('DOMContentLoaded', () => {
  // Confirm sensitive actions
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      const msg = form.getAttribute('data-confirm') || 'هل أنت متأكد من تنفيذ هذا الإجراء؟';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Auto-toggle collapsible details cards smoothly
  document.querySelectorAll('[data-toggle-target]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-toggle-target');
      const target = id ? document.getElementById(id) : null;
      if (target) {
        target.hidden = !target.hidden;
      }
    });
  });

  // Responsive off-canvas sidebar drawer on small screens
  const sidebar = document.getElementById('admin-sidebar');
  const toggleBtn = document.getElementById('admin-sidebar-toggle');
  const closeBtn = document.getElementById('admin-sidebar-close');
  const backdrop = document.getElementById('admin-sidebar-backdrop');

  // Preserve sidebar scroll position across page navigations
  if (sidebar) {
    const STORAGE_KEY = 'zahab_admin_sidebar_scroll';
    const savedScroll = sessionStorage.getItem(STORAGE_KEY);
    if (savedScroll !== null) {
      sidebar.scrollTop = parseInt(savedScroll, 10) || 0;
    } else {
      const activeLink = sidebar.querySelector('.admin-nav a.is-active');
      if (activeLink) {
        activeLink.scrollIntoView({ block: 'nearest' });
      }
    }

    const saveScroll = () => {
      sessionStorage.setItem(STORAGE_KEY, String(sidebar.scrollTop));
    };

    sidebar.addEventListener('scroll', saveScroll, { passive: true });
    sidebar.querySelectorAll('.admin-nav a').forEach((link) => {
      link.addEventListener('click', saveScroll);
    });
  }

  if (sidebar && toggleBtn) {
    const setOpen = (open) => {
      sidebar.classList.toggle('is-open', open);
      if (backdrop) backdrop.classList.toggle('is-open', open);
      document.body.classList.toggle('admin-sidebar-open', open);
      toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    toggleBtn.addEventListener('click', () => {
      setOpen(!sidebar.classList.contains('is-open'));
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', () => setOpen(false));
    }

    if (backdrop) {
      backdrop.addEventListener('click', () => setOpen(false));
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
        setOpen(false);
      }
    });

    sidebar.querySelectorAll('.admin-nav a').forEach((link) => {
      link.addEventListener('click', () => {
        if (window.innerWidth <= 960) {
          setOpen(false);
        }
      });
    });
  }

  // Admin Control Panel Alerts Dropdown
  const bellWrap = document.getElementById('admin-bell-wrap');
  const bellToggle = document.getElementById('admin-bell-toggle');
  const bellMenu = document.getElementById('admin-bell-menu');

  if (bellWrap && bellToggle && bellMenu) {
    const setBellOpen = (open) => {
      bellMenu.hidden = !open;
      bellToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    bellToggle.addEventListener('click', (e) => {
      e.stopPropagation();
      setBellOpen(bellMenu.hidden);
    });

    document.addEventListener('click', (e) => {
      if (!bellMenu.hidden && !bellWrap.contains(e.target)) {
        setBellOpen(false);
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !bellMenu.hidden) {
        setBellOpen(false);
      }
    });
  }

  // Universal client-side tab switching (no full page reload)
  document.querySelectorAll('[data-client-tabs]').forEach((tabBar) => {
    const links = tabBar.querySelectorAll('.tab-link[data-tab-target]');
    const scope = tabBar.closest('main') || document;
    const panels = scope.querySelectorAll('[data-tab-panel]');
    if (!links.length || !panels.length) return;

    links.forEach((link) => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        const target = link.getAttribute('data-tab-target');
        if (!target) return;

        links.forEach((l) => l.classList.toggle('is-active', l === link));
        panels.forEach((p) => {
          p.hidden = p.getAttribute('data-tab-panel') !== target;
        });

        // Sync hidden tab inputs (e.g. filter/save forms on reports page)
        scope.querySelectorAll('[data-sync-tab-input]').forEach((input) => {
          input.value = target;
        });

        // Sync export links that carry type=<tab>
        scope.querySelectorAll('a[data-sync-tab-export]').forEach((a) => {
          try {
            const u = new URL(a.href, window.location.origin);
            u.searchParams.set('type', target);
            a.href = u.toString();
          } catch (_) {}
        });

        try {
          const url = new URL(window.location.href);
          url.searchParams.set('tab', target);
          window.history.replaceState({}, '', url.toString());
        } catch (_) {}
      });
    });
  });

  // Client-side category filter tabs (e.g. Admin Alerts Center)
  document.querySelectorAll('[data-client-filter-tabs]').forEach((tabBar) => {
    const links = tabBar.querySelectorAll('.tab-link[data-filter-value]');
    const list = document.querySelector('[data-client-filter-list]');
    const countEl = document.querySelector('[data-client-filter-count]');
    const emptyEl = document.querySelector('[data-client-filter-empty]');
    if (!links.length || !list) return;

    const items = list.querySelectorAll('[data-filter-category]');

    const applyFilter = (val) => {
      let visible = 0;
      items.forEach((item) => {
        const match = val === 'all' || item.getAttribute('data-filter-category') === val;
        item.hidden = !match;
        if (match) visible += 1;
      });
      if (countEl) countEl.textContent = String(visible);
      if (emptyEl) emptyEl.hidden = visible > 0;
    };

    links.forEach((link) => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        const val = link.getAttribute('data-filter-value') || 'all';
        links.forEach((l) => l.classList.toggle('is-active', l === link));
        applyFilter(val);
        try {
          const url = new URL(window.location.href);
          if (val === 'all') {
            url.searchParams.delete('category');
          } else {
            url.searchParams.set('category', val);
          }
          window.history.replaceState({}, '', url.toString());
        } catch (_) {}
      });
    });

    const active = tabBar.querySelector('.tab-link.is-active');
    if (active) {
      applyFilter(active.getAttribute('data-filter-value') || 'all');
    }
  });

  // Searchable Driver Picker (name / phone + type pills + select all visible + selected count)
  document.querySelectorAll('[data-driver-picker]').forEach((picker) => {
    const searchInput = picker.querySelector('[data-picker-search]');
    const selectAllCb = picker.querySelector('[data-picker-select-all]');
    const countBadge = picker.querySelector('[data-picker-selected-count]');
    const typeBtns = picker.querySelectorAll('[data-picker-type]');
    const rows = picker.querySelectorAll('[data-picker-row]');
    const emptyRow = picker.querySelector('[data-picker-empty]');
    let activeType = 'all';

    const updateSelectedCount = () => {
      const checked = picker.querySelectorAll('[data-picker-cb]:checked').length;
      if (countBadge) countBadge.textContent = String(checked);
    };

    const filterRows = () => {
      const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
      let visible = 0;
      rows.forEach((row) => {
        const hay = (row.getAttribute('data-search') || '').toLowerCase();
        const type = row.getAttribute('data-type') || '';
        const matchQ = !q || hay.includes(q);
        const matchType = activeType === 'all' || type === activeType;
        const show = matchQ && matchType;
        row.hidden = !show;
        if (show) visible += 1;
      });
      if (emptyRow) emptyRow.hidden = visible > 0;
      if (selectAllCb) {
        const visibleCbs = Array.from(rows)
          .filter((r) => !r.hidden)
          .map((r) => r.querySelector('[data-picker-cb]'))
          .filter(Boolean);
        selectAllCb.checked = visibleCbs.length > 0 && visibleCbs.every((cb) => cb.checked);
      }
    };

    if (searchInput) {
      searchInput.addEventListener('input', filterRows);
    }

    typeBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeType = btn.getAttribute('data-picker-type') || 'all';
        typeBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
        filterRows();
      });
    });

    if (selectAllCb) {
      selectAllCb.addEventListener('change', () => {
        rows.forEach((row) => {
          if (row.hidden) return;
          const cb = row.querySelector('[data-picker-cb]');
          if (cb) cb.checked = selectAllCb.checked;
        });
        updateSelectedCount();
      });
    }

    picker.querySelectorAll('[data-picker-cb]').forEach((cb) => {
      cb.addEventListener('change', () => {
        updateSelectedCount();
        filterRows();
      });
    });

    updateSelectedCount();
  });
});
