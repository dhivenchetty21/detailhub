document.addEventListener('DOMContentLoaded', function () {

  /* ---- Live Clock ---- */
  function tick() {
    var el = document.getElementById('live-clock');
    if (!el) return;
    var n = new Date();
    el.textContent =
      String(n.getHours()).padStart(2,'0') + ':' +
      String(n.getMinutes()).padStart(2,'0') + ':' +
      String(n.getSeconds()).padStart(2,'0');
  }
  tick();
  setInterval(tick, 1000);

  /* ---- Tab navigation ---- */
  window.showTab = function (id) {
    document.querySelectorAll('.tab-pane').forEach(function (p) {
      p.style.display = 'none';
    });
    document.querySelectorAll('[data-tab]').forEach(function (a) {
      a.classList.remove('active');
    });
    var pane = document.getElementById('tab-' + id);
    if (pane) pane.style.display = 'block';
    var link = document.querySelector('[data-tab="' + id + '"]');
    if (link) link.classList.add('active');
    history.replaceState(null, '', '#' + id);
  };

  /* Activate tab from URL hash on load (dashboard only) */
  var hash = (window.location.hash || '#home').replace('#', '');
  if (document.getElementById('tab-' + hash)) {
    window.showTab(hash);
  }

  /* ---- Modal helpers ---- */
  window.openModal = function (id) {
    var el = document.getElementById(id);
    if (el) {
      el.style.display = 'flex';
    } else {
      console.error('openModal: no element #' + id);
    }
  };

  window.closeModal = function (id) {
    var el = document.getElementById(id);
    if (el) el.style.display = 'none';
  };

  /* Close on overlay click */
  document.addEventListener('click', function (e) {
    if (e.target && e.target.classList.contains('modal-overlay')) {
      e.target.style.display = 'none';
    }
  });

  /* Close on Escape */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.modal-overlay').forEach(function (m) {
        m.style.display = 'none';
      });
    }
  });

  /* ---- Safe helpers ---- */
  function safeSetVal(id, val) {
    var el = document.getElementById(id);
    if (el) {
      el.value = val;
    } else {
      console.warn('safeSetVal: #' + id + ' not found in DOM');
    }
  }

  function safeSetText(id, val) {
    var el = document.getElementById(id);
    if (el) {
      el.textContent = val;
    } else {
      console.warn('safeSetText: #' + id + ' not found in DOM');
    }
  }

  /* ---- Order total calculator ---- */
  window.updateOrderTotal = function (unitPrice) {
    var qtyEl = document.getElementById('co-qty');
    var qty   = qtyEl ? Math.max(1, parseInt(qtyEl.value) || 1) : 1;
    var price = parseFloat(unitPrice) || 0;
    var sub      = price * qty;
    var escrow   = Math.round(sub * 0.015 * 100) / 100;
    var shipping = 12.00;
    var total    = Math.round((sub + escrow + shipping) * 100) / 100;

    safeSetText('co-subtotal', 'R ' + sub.toFixed(2));
    safeSetText('co-escrow',   'R ' + escrow.toFixed(2));
    safeSetText('co-total',    'R ' + total.toFixed(2));
    safeSetVal ('co-total-input', total.toFixed(2));
  };

  /* Recalc when qty changes */
  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'co-qty') {
      var priceEl = document.getElementById('co-price-raw');
      window.updateOrderTotal(priceEl ? parseFloat(priceEl.value) || 0 : 0);
    }
  });

  /* ---- Payment option selector ---- */
  document.addEventListener('click', function (e) {
    var opt = e.target.closest('.payment-option');
    if (!opt) return;
    var grid = opt.closest('.payment-grid');
    if (grid) {
      grid.querySelectorAll('.payment-option').forEach(function (o) {
        o.classList.remove('selected');
      });
    }
    opt.classList.add('selected');
    var inp = document.getElementById('co-method-input');
    if (inp) inp.value = opt.dataset.method || 'BANK_TRANSFER';
  });

  /* ---- BUY NOW ---- */
  window.buyNow = function (listingId, title, price, sellerId) {

    var modal = document.getElementById('modal-checkout');
    if (!modal) {
      alert('Checkout modal not found. Please check the browser console.');
      console.error('buyNow: #modal-checkout does not exist in the page.');
      return;
    }

    safeSetVal('co-listing-id',  listingId);
    safeSetVal('co-price-raw',   price);
    safeSetVal('co-method-input', 'BANK_TRANSFER');
    safeSetVal('co-total-input', '0.00');

    safeSetText('co-title',        title || 'Product');
    safeSetText('co-price-display','R ' + parseFloat(price).toFixed(2));

    var qtyEl = document.getElementById('co-qty');
    if (qtyEl) qtyEl.value = 1;

    window.updateOrderTotal(parseFloat(price));

    var opts = document.querySelectorAll('#modal-checkout .payment-option');
    opts.forEach(function (o) { o.classList.remove('selected'); });
    if (opts[0]) opts[0].classList.add('selected');
    var methodInp = document.getElementById('co-method-input');
    if (methodInp && opts[0]) methodInp.value = opts[0].dataset.method || 'BANK_TRANSFER';

    modal.style.display = 'flex';
  };

  /* ---- Login tab toggle ---- */
  window.switchLoginTab = function (tab) {
    document.querySelectorAll('.login-tab').forEach(function (t) {
      t.classList.remove('active');
    });
    document.querySelectorAll('.login-form-panel').forEach(function (p) {
      p.style.display = 'none';
    });
    var btn = document.querySelector('[data-login-tab="' + tab + '"]');
    if (btn) btn.classList.add('active');
    var panel = document.getElementById('form-' + tab);
    if (panel) panel.style.display = 'block';
  };

  /* ---- Confirm delete ---- */
  window.confirmDelete = function (form) {
    if (window.confirm('Delete this listing? This cannot be undone.')) {
      form.submit();
    }
    return false;
  };

  /* ---- Edit listing modal ---- */
  window.editListing = function (listing) {
    safeSetText('listing-modal-title', 'Edit Listing');
    safeSetVal ('listing-action',      'update');
    safeSetVal ('listing-id',          listing.id);
    safeSetVal ('f-title',             listing.title       || '');
    safeSetVal ('f-category',          listing.category    || '');
    safeSetVal ('f-price',             listing.price       || '');
    safeSetVal ('f-stock',             listing.stock_qty   || '');
    safeSetVal ('f-status',            listing.status      || 'draft');
    safeSetVal ('f-desc',              listing.description || '');
    var btn = document.getElementById('listing-submit-btn');
    if (btn) btn.textContent = 'Save Changes';
    window.openModal('modal-new-listing');
  };

  /* ---- Product search / filter ---- */
  window.filterListings = function () {
    var q   = (document.getElementById('search-input')  || {value:''}).value.toLowerCase().trim();
    var cat = (document.getElementById('cat-filter')    || {value:''}).value;
    document.querySelectorAll('#product-grid .product-card').forEach(function (card) {
      var t = (card.dataset.title || '').toLowerCase();
      var c = card.dataset.cat || '';
      card.style.display = ((!q || t.includes(q)) && (!cat || c === cat)) ? '' : 'none';
    });
  };

  /* ---- Message thread select ---- */
  window.selectThread = function (el, recipientId, recipientName, transactionId) {
    document.querySelectorAll('.msg-item').forEach(function (m) {
      m.classList.remove('active');
    });
    el.classList.add('active');
    safeSetVal ('msg-recipient-id',   recipientId);
    safeSetVal ('msg-transaction-id', transactionId || '');
    safeSetText('chat-recipient-name', recipientName || '—');
    var ph = document.getElementById('chat-placeholder');
    var ac = document.getElementById('chat-active');
    if (ph) ph.style.display = 'none';
    if (ac) ac.style.display = 'flex';
  };

  /* ---- Alert auto-dismiss (5 s) ---- */
  setTimeout(function () {
    document.querySelectorAll('.alert').forEach(function (a) {
      a.style.transition = 'opacity 0.6s';
      a.style.opacity    = '0';
      setTimeout(function () { if (a.parentNode) a.parentNode.removeChild(a); }, 650);
    });
  }, 5000);

}); 
