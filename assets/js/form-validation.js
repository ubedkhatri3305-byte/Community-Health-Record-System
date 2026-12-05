(function () {
  const PHONE_RULES = {
    '+91':  { min: 10, max: 10, regex: /^[6-9]\d{9}$/, hint: '10 digits starting with 6-9 (e.g. 9876543210)' },
    '+1':   { min: 10, max: 10, regex: /^\d{10}$/,     hint: '10 digits (e.g. 4155550199)' },
    '+44':  { min: 10, max: 10, regex: /^\d{10}$/,     hint: '10 digits (e.g. 7911123456)' },
    '+971': { min: 9,  max: 9,  regex: /^\d{9}$/,      hint: '9 digits (e.g. 501234567)' },
    '+966': { min: 9,  max: 9,  regex: /^\d{9}$/,      hint: '9 digits (e.g. 501234567)' },
    '+61':  { min: 9,  max: 9,  regex: /^\d{9}$/,      hint: '9 digits (e.g. 412345678)' },
    '+65':  { min: 8,  max: 8,  regex: /^\d{8}$/,      hint: '8 digits (e.g. 81234567)' },
    '+49':  { min: 10, max: 11, regex: /^\d{10,11}$/,  hint: '10-11 digits (e.g. 15123456789)' }
  };

  function checkStrongPassword(val) {
    return (
      val.length >= 8 &&
      /[A-Z]/.test(val) &&
      /[a-z]/.test(val) &&
      /[0-9]/.test(val) &&
      /[^A-Za-z0-9]/.test(val)
    );
  }

  window.addEventListener('DOMContentLoaded', function () {
    // 1. Strong Password live feedback
    document.querySelectorAll('input[data-strong-password="1"]').forEach(function (pwd) {
      const hint = document.createElement('div');
      hint.style.cssText = 'font-size:12px;margin:-8px 0 12px 2px;line-height:1.4;color:#647f8c;';
      hint.innerHTML = 'Must be 8+ chars with uppercase, lowercase, number &amp; special character.';
      pwd.insertAdjacentElement('afterend', hint);

      pwd.addEventListener('input', function () {
        const v = pwd.value;
        if (!v) {
          hint.style.color = '#647f8c';
          hint.textContent = 'Must be 8+ chars with uppercase, lowercase, number & special character.';
          return;
        }
        if (checkStrongPassword(v)) {
          hint.style.color = '#0f6850';
          hint.textContent = '✅ Strong password';
        } else {
          hint.style.color = '#b45309';
          hint.textContent = '⚠️ Weak: use 8+ chars, A-Z, a-z, 0-9 & special char (!@#$...)';
        }
      });
    });

    // 2. Country-Code Phone Format Sync
    document.querySelectorAll('[data-country-phone-group]').forEach(function (group) {
      const codeSel = group.querySelector('select[name="country_code"]');
      const phoneIn = group.querySelector('input[name="phone"]');
      const hintEl  = group.querySelector('.js-phone-hint');
      if (!codeSel || !phoneIn) return;

      function syncRule() {
        const rule = PHONE_RULES[codeSel.value] || PHONE_RULES['+91'];
        phoneIn.maxLength = rule.max;
        phoneIn.placeholder = rule.hint;
        if (hintEl) hintEl.textContent = 'Format: ' + rule.hint;
      }

      codeSel.addEventListener('change', syncRule);
      phoneIn.addEventListener('input', function () {
        phoneIn.value = phoneIn.value.replace(/\D+/g, '');
      });
      syncRule();
    });

    // 3. Form Submit Guard
    document.querySelectorAll('form[data-validate-auth="1"]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        const pwd = form.querySelector('input[data-strong-password="1"]');
        if (pwd && !checkStrongPassword(pwd.value)) {
          e.preventDefault();
          alert('❌ Please enter a strong password (8+ characters with uppercase, lowercase, number, and special character).');
          pwd.focus();
          return;
        }
        const group = form.querySelector('[data-country-phone-group]');
        if (group) {
          const codeSel = group.querySelector('select[name="country_code"]');
          const phoneIn = group.querySelector('input[name="phone"]');
          const rule = PHONE_RULES[codeSel.value];
          const digits = (phoneIn.value || '').replace(/\D+/g, '');
          if (rule && !rule.regex.test(digits)) {
            e.preventDefault();
            alert('❌ Invalid mobile number for ' + codeSel.value + '. Expected: ' + rule.hint);
            phoneIn.focus();
          }
        }
      });
    });
  });
})();
