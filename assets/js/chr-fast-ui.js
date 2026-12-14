(function () {
  if (window.__chrFastUiInit) return;
  window.__chrFastUiInit = true;

  var prefetched = Object.create(null);

  function injectBarStyles() {
    if (document.getElementById('chr-fast-ui-style')) return;
    var s = document.createElement('style');
    s.id = 'chr-fast-ui-style';
    s.textContent = [
      '#chr-top-progress{position:fixed;top:0;left:0;height:3px;width:0;z-index:10002;background:linear-gradient(90deg,#3b99ae,#0d9488);transition:width 0.25s ease,opacity 0.2s ease;opacity:0;pointer-events:none;}',
      '#chr-offline-banner{position:fixed;top:10px;left:50%;transform:translateX(-50%);z-index:10003;background:#991b1b;color:#fff;padding:9px 16px;border-radius:999px;font-family:system-ui,-apple-system,sans-serif;font-size:12.5px;font-weight:700;box-shadow:0 10px 25px rgba(0,0,0,0.22);display:none;align-items:center;gap:8px;}',
      '.chr-btn-loading{opacity:0.78 !important;cursor:wait !important;pointer-events:none !important;}'
    ].join('');
    (document.head || document.documentElement).appendChild(s);
  }

  function getProgressBar() {
    var bar = document.getElementById('chr-top-progress');
    if (!bar && document.body) {
      bar = document.createElement('div');
      bar.id = 'chr-top-progress';
      document.body.appendChild(bar);
    }
    return bar;
  }

  function startProgress() {
    var bar = getProgressBar();
    if (!bar) return;
    bar.style.opacity = '1';
    bar.style.width = '35%';
    setTimeout(function () {
      if (bar.style.opacity === '1') bar.style.width = '78%';
    }, 180);
  }

  function resetLoadingStates() {
    var bar = document.getElementById('chr-top-progress');
    if (bar) {
      bar.style.opacity = '0';
      bar.style.width = '0';
    }
    var btns = document.querySelectorAll('.chr-btn-loading');
    for (var i = 0; i < btns.length; i++) {
      btns[i].classList.remove('chr-btn-loading');
      if (btns[i].dataset && btns[i].dataset.chrOrigText !== undefined) {
        if (btns[i].tagName === 'INPUT') {
          btns[i].value = btns[i].dataset.chrOrigText;
        } else {
          btns[i].textContent = btns[i].dataset.chrOrigText;
        }
        delete btns[i].dataset.chrOrigText;
      }
      btns[i].disabled = false;
    }
  }

  function updateOfflineBanner() {
    if (!document.body) return;
    var banner = document.getElementById('chr-offline-banner');
    if (!banner) {
      banner = document.createElement('div');
      banner.id = 'chr-offline-banner';
      banner.textContent = '📡 No internet connection — Check your network';
      document.body.appendChild(banner);
    }
    banner.style.display = navigator.onLine === false ? 'inline-flex' : 'none';
  }

  function isSafePrefetchHref(href) {
    if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) return false;
    if (/logout|delete|remove|accept|reject|action=|download|erase/i.test(href)) return false;
    try {
      var u = new URL(href, window.location.href);
      if (u.origin !== window.location.origin) return false;
      if (u.href === window.location.href) return false;
      return /\.php($|\?)/i.test(u.pathname);
    } catch (e) {
      return false;
    }
  }

  function isLowBandwidth() {
    var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (!conn) return false;
    if (conn.saveData) return true;
    return conn.effectiveType === '2g' || conn.effectiveType === 'slow-2g';
  }

  function prefetchUrl(href) {
    if (!isSafePrefetchHref(href)) return;
    if (navigator.onLine === false || isLowBandwidth()) return;
    var abs;
    try { abs = new URL(href, window.location.href).href; } catch (e) { return; }
    if (prefetched[abs]) return;
    prefetched[abs] = true;
    var link = document.createElement('link');
    link.rel = 'prefetch';
    link.as = 'document';
    link.href = abs;
    (document.head || document.documentElement).appendChild(link);
  }

  function init() {
    injectBarStyles();
    updateOfflineBanner();

    window.addEventListener('online', updateOfflineBanner);
    window.addEventListener('offline', updateOfflineBanner);
    window.addEventListener('pageshow', resetLoadingStates);

    // Prefetch safe navigation links on hover / touch
    document.addEventListener('pointerenter', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
      if (a) prefetchUrl(a.getAttribute('href'));
    }, true);
    document.addEventListener('touchstart', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
      if (a) prefetchUrl(a.getAttribute('href'));
    }, { passive: true });

    // Immediate feedback on link navigation
    document.addEventListener('click', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
      if (!a) return;
      var href = a.getAttribute('href') || '';
      if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) return;
      if (a.target === '_blank' || a.hasAttribute('download') || a.getAttribute('onclick')) return;
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

      if (navigator.onLine === false) {
        e.preventDefault();
        window.location.href = 'offline.html';
        return;
      }
      startProgress();
    }, false);

    // Immediate feedback on form submission
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.dataset.noLoading === '1' || form.target === '_blank') return;
      if (e.defaultPrevented) return;

      if (navigator.onLine === false) {
        e.preventDefault();
        updateOfflineBanner();
        return;
      }

      startProgress();
      var btn = e.submitter || form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
      if (btn && !btn.classList.contains('chr-btn-loading')) {
        var origText = btn.tagName === 'INPUT' ? btn.value : btn.textContent;
        btn.dataset.chrOrigText = origText;
        btn.classList.add('chr-btn-loading');
        if (btn.tagName === 'INPUT') {
          btn.value = '⏳ Please wait...';
        } else {
          btn.textContent = '⏳ Please wait...';
        }
        // Keep button enabled until after submit event bubbles so name/value still posts
        setTimeout(function () {
          btn.disabled = true;
        }, 0);
      }
    }, false);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
