/**
 * STPFMS – Main Application JS
 * Sidebar: collapse/expand, dropdowns, mobile, persist state
 */

const STPFMS = {

  // ── Init ─────────────────────────────────────────────────
  init() {
    this.initSidebar();
    this.initDropdowns();
    this.initMobile();
    this.autoDismissAlerts();
  },

  // ── Sidebar Collapse (Desktop) ───────────────────────────
  initSidebar() {
    const wrapper = document.getElementById('layout-wrapper');
    if (!wrapper) return;
    // Restore saved state on page load
    if (localStorage.getItem('sb-mini') === '1') {
      wrapper.classList.add('sb-mini');
    }
    // Click is handled via inline onclick on #sb-toggle in header.php
  },

  // ── Dropdown Submenus ─────────────────────────────────────
  initDropdowns() {
    // Arrow button toggle — only the arrow button opens/closes the submenu
    document.querySelectorAll('[data-toggle="dropdown"]').forEach(trigger => {
      trigger.addEventListener('click', (e) => {
        e.stopPropagation();

        // Find the parent .sb-item — trigger may be inside .sb-link-row or .sb-link
        const item     = trigger.closest('.sb-item');
        const dropdown = item ? item.querySelector('.sb-dropdown') : null;
        if (!item || !dropdown) return;

        const isOpen = item.classList.contains('open');

        // Close all siblings
        const parent = item.parentElement;
        parent.querySelectorAll('.sb-item.open').forEach(el => {
          if (el !== item) {
            el.classList.remove('open');
            el.querySelector('.sb-dropdown')?.classList.remove('open');
          }
        });

        // Toggle this one
        item.classList.toggle('open', !isOpen);
        dropdown.classList.toggle('open', !isOpen);
      });
    });
  },

  // ── Mobile Toggle ─────────────────────────────────────────
  initMobile() {
    const wrapper = document.getElementById('layout-wrapper');
    if (!wrapper) return;

    // Close when clicking overlay
    wrapper.addEventListener('click', e => {
      if (window.innerWidth <= 768 && e.target === wrapper) {
        wrapper.classList.remove('sb-mobile-open');
      }
    });
  },

  toggleMobile() {
    document.getElementById('layout-wrapper')?.classList.toggle('sb-mobile-open');
  },

  // ── Auto-dismiss Alerts ───────────────────────────────────
  autoDismissAlerts() {
    setTimeout(() => {
      document.querySelectorAll('.alert-dismissible.fade.show').forEach(el => {
        try { bootstrap.Alert.getOrCreateInstance(el).close(); } catch(e) {}
      });
    }, 4500);
  },

  // ── Confirm helper ────────────────────────────────────────
  confirm(msg) {
    return window.confirm(msg);
  },
};

// ── Format LKR ───────────────────────────────────────────────
function lkr(n) {
  return 'Rs. ' + parseFloat(n || 0).toLocaleString('en-LK', {
    minimumFractionDigits: 2, maximumFractionDigits: 2
  });
}

document.addEventListener('DOMContentLoaded', () => STPFMS.init());
