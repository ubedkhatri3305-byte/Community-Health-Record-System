(function () {
  if (window.__chrPwaInit) return;
  window.__chrPwaInit = true;

  let deferredPrompt = null;
  let swReg = null;

  // Register Service Worker
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').then(function (reg) {
      swReg = reg;
    }).catch(function () {});
  }

  // Helper to show a native/phone notification via Service Worker (required on mobile Chrome)
  window.chrShowNotification = function (title, body, url) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    const options = {
      body: body || '',
      icon: 'assets/images/logo.png',
      badge: 'assets/images/logo.png',
      vibrate: [200, 100, 200],
      tag: 'chr-' + Date.now(),
      renotify: true,
      data: { url: url || 'notification.php' }
    };
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.ready.then(function (reg) {
        if (reg && reg.showNotification) {
          return reg.showNotification(title, options);
        }
      }).catch(function () {
        try { new Notification(title, options); } catch (e) {}
      });
    } else {
      try { new Notification(title, options); } catch (e) {}
    }
  };

  function isAppInstalled() {
    return window.matchMedia('(display-mode: standalone)').matches ||
           window.navigator.standalone === true ||
           localStorage.getItem('chr_app_installed') === '1';
  }

  function isIOS() {
    return /iphone|ipad|ipod/i.test(navigator.userAgent);
  }

  function injectStyles() {
    if (document.getElementById('chr-pwa-styles')) return;
    const style = document.createElement('style');
    style.id = 'chr-pwa-styles';
    style.textContent = `
      .chr-popup-stack {
        position: fixed;
        bottom: 18px;
        right: 18px;
        z-index: 9999;
        display: flex;
        flex-direction: column;
        gap: 10px;
        max-width: 340px;
        width: calc(100vw - 36px);
      }
      .chr-mini-popup {
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border: 1.5px solid rgba(255, 255, 255, 0.98);
        border-left: 4px solid #3b99ae;
        border-radius: 18px;
        box-shadow: 0 16px 36px -8px rgba(20, 57, 71, 0.22);
        padding: 14px 16px;
        font-family: 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
        color: #0f2530;
        animation: chrSlideUp 0.28s ease-out;
      }
      .chr-mini-popup-title {
        font-size: 14px;
        font-weight: 800;
        color: #143947;
        margin-bottom: 4px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
      }
      .chr-mini-popup-desc {
        font-size: 12.5px;
        color: #3c5866;
        line-height: 1.4;
        margin-bottom: 10px;
      }
      .chr-mini-popup-actions {
        display: flex;
        gap: 8px;
        align-items: center;
      }
      .chr-mini-btn {
        border: none;
        border-radius: 9999px;
        padding: 7px 14px;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        font-family: inherit;
      }
      .chr-mini-btn-primary {
        background: linear-gradient(135deg, #52b6ca 0%, #338fa4 100%);
        color: #ffffff;
        box-shadow: 0 6px 14px -4px rgba(59, 153, 174, 0.4);
      }
      .chr-mini-btn-ghost {
        background: #eaf5f8;
        color: #3c5866;
      }
      @keyframes chrSlideUp {
        from { opacity: 0; transform: translateY(14px); }
        to { opacity: 1; transform: translateY(0); }
      }
    `;
    document.head.appendChild(style);
  }

  function getStack() {
    let stack = document.getElementById('chr-popup-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'chr-popup-stack';
      stack.className = 'chr-popup-stack';
      document.body.appendChild(stack);
    }
    return stack;
  }

  function showInstallPopup() {
    if (isAppInstalled()) return;
    if (sessionStorage.getItem('chr_install_dismissed') === '1') return;
    if (document.getElementById('chr-install-popup')) return;

    injectStyles();
    const stack = getStack();
    const box = document.createElement('div');
    box.id = 'chr-install-popup';
    box.className = 'chr-mini-popup';

    const iosHint = isIOS() && !deferredPrompt;
    box.innerHTML = `
      <div class="chr-mini-popup-title">
        <span>📲 Install CHR Health App</span>
      </div>
      <div class="chr-mini-popup-desc">
        ${iosHint
          ? 'Tap <strong>Share</strong> in your browser and select <strong>Add to Home Screen</strong> for quick access &amp; alerts.'
          : 'Install our app on your device for faster access, live token tracking, and instant alerts.'}
      </div>
      <div class="chr-mini-popup-actions">
        ${iosHint ? '' : '<button type="button" class="chr-mini-btn chr-mini-btn-primary" id="chrInstallBtn">Install App</button>'}
        <button type="button" class="chr-mini-btn chr-mini-btn-ghost" id="chrInstallDismiss">Later</button>
      </div>
    `;
    stack.appendChild(box);

    const dismissBtn = document.getElementById('chrInstallDismiss');
    if (dismissBtn) {
      dismissBtn.onclick = function () {
        sessionStorage.setItem('chr_install_dismissed', '1');
        box.remove();
      };
    }

    const installBtn = document.getElementById('chrInstallBtn');
    if (installBtn) {
      installBtn.onclick = async function () {
        if (deferredPrompt) {
          deferredPrompt.prompt();
          const choice = await deferredPrompt.userChoice;
          if (choice && choice.outcome === 'accepted') {
            localStorage.setItem('chr_app_installed', '1');
          }
          deferredPrompt = null;
          box.remove();
        } else {
          alert('To install: open your browser menu (⋮) and tap "Install App" or "Add to Home Screen".');
        }
      };
    }
  }

  function showNotifPopup() {
    if (!('Notification' in window)) return;
    if (Notification.permission !== 'default') return;
    if (sessionStorage.getItem('chr_notif_dismissed') === '1') return;
    if (document.getElementById('chr-notif-popup')) return;

    injectStyles();
    const stack = getStack();
    const box = document.createElement('div');
    box.id = 'chr-notif-popup';
    box.className = 'chr-mini-popup';
    box.innerHTML = `
      <div class="chr-mini-popup-title">
        <span>🔔 Enable Phone Notifications</span>
      </div>
      <div class="chr-mini-popup-desc">
        Allow notifications to receive your appointment token number, 15-minute turn alerts, and medicine reminders on your phone.
      </div>
      <div class="chr-mini-popup-actions">
        <button type="button" class="chr-mini-btn chr-mini-btn-primary" id="chrNotifAllow">Allow Notifications</button>
        <button type="button" class="chr-mini-btn chr-mini-btn-ghost" id="chrNotifDismiss">Not Now</button>
      </div>
    `;
    stack.appendChild(box);

    document.getElementById('chrNotifDismiss').onclick = function () {
      sessionStorage.setItem('chr_notif_dismissed', '1');
      box.remove();
    };

    document.getElementById('chrNotifAllow').onclick = function () {
      Notification.requestPermission().then(function (perm) {
        box.remove();
        if (perm === 'granted') {
          window.chrShowNotification(
            'CHR Health Notifications Enabled',
            'You will now receive appointment token updates and 15-minute turn alerts.',
            'dashboard_patient.php'
          );
        }
      });
    };
  }

  function showLiveToast(title, message, url) {
    injectStyles();
    const stack = getStack();
    const box = document.createElement('div');
    box.className = 'chr-mini-popup';
    box.innerHTML = `
      <div class="chr-mini-popup-title">
        <span>${title}</span>
        <button type="button" style="background:none;border:none;cursor:pointer;font-size:13px;color:#647f8c;">✕</button>
      </div>
      <div class="chr-mini-popup-desc" style="margin-bottom:8px;"></div>
      <div class="chr-mini-popup-actions">
        <a href="${url || 'notification.php'}" class="chr-mini-btn chr-mini-btn-primary" style="text-decoration:none;">View</a>
      </div>
    `;
    box.querySelector('.chr-mini-popup-desc').textContent = message;
    box.querySelector('button').onclick = function () { box.remove(); };
    stack.appendChild(box);
    setTimeout(function () {
      if (box.parentNode) box.remove();
    }, 9000);
  }

  let isPollingNotifs = false;
  function pollDbNotifications() {
    if (isPollingNotifs) return;
    isPollingNotifs = true;

    let knownUserId = localStorage.getItem('chr_active_uid') || '';
    let afterId = knownUserId ? (parseInt(localStorage.getItem('chr_last_notif_id_' + knownUserId) || '0', 10) || 0) : 0;

    fetch('poll_notifications.php?after_id=' + afterId)
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok || !data.user_id) return;
        const uid = String(data.user_id);
        localStorage.setItem('chr_active_uid', uid);

        const storageKey = 'chr_last_notif_id_' + uid;
        let maxId = parseInt(localStorage.getItem(storageKey) || '0', 10) || 0;

        if (Array.isArray(data.notifications) && data.notifications.length > 0) {
          data.notifications.forEach(function (item) {
            if (item.id > maxId) {
              maxId = item.id;
              showLiveToast('🔔 CHR Update', item.message, 'notification.php');
              if (window.chrShowNotification) {
                window.chrShowNotification('🔔 CHR Health Update', item.message, 'notification.php');
              }
            }
          });
          localStorage.setItem(storageKey, String(maxId));
        }
      })
      .catch(function () {})
      .finally(function () {
        isPollingNotifs = false;
      });
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    showInstallPopup();
  });

  window.addEventListener('appinstalled', function () {
    localStorage.setItem('chr_app_installed', '1');
    const el = document.getElementById('chr-install-popup');
    if (el) el.remove();
  });

  window.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
      showInstallPopup();
      showNotifPopup();
      pollDbNotifications();
    }, 900);
    setInterval(pollDbNotifications, 10000);
  });
})();
