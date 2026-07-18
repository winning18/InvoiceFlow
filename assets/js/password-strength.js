/**
 * InvoiceFlow - Password Complexity + Strength Meter
 * File: InvoiceFlow/assets/js/password-strength.js
 *
 * Generic, reusable across every password field in the app. Wires a
 * password <input> to a live strength meter (bar + percentage +
 * criteria checklist) rendered directly below it, and optionally
 * cross-checks a "confirm password" field for a match.
 *
 * Markup contract — group related fields with a shared data-pw-group:
 *   <input type="password" data-pw="input" data-pw-group="g">
 *   <div data-pw="meter" data-pw-group="g"></div>
 *
 *   <!-- optional -->
 *   <input type="password" data-pw="confirm" data-pw-group="g">
 *   <div data-pw="confirm-msg" data-pw-group="g"></div>
 *
 * The meter/confirm-msg containers are populated by this script — leave
 * them empty in markup. Every element is optional except the password
 * input + its meter container.
 *
 * Also exposes window.togglePwd(id) — a show/hide toggle for any
 * password <input>, independent of the data-pw-group markup above.
 * Pair it with a button:
 *   <input type="password" id="myPw">
 *   <button type="button" onclick="togglePwd('myPw')"><i class="bi bi-eye" id="myPwIcon"></i></button>
 */
(function () {
  'use strict';

  var CRITERIA = [
    { key: 'length', label: '8+ characters',     test: function (v) { return v.length >= 8; } },
    { key: 'upper',  label: 'Uppercase letter',   test: function (v) { return /[A-Z]/.test(v); } },
    { key: 'lower',  label: 'Lowercase letter',   test: function (v) { return /[a-z]/.test(v); } },
    { key: 'digit',  label: 'Number',             test: function (v) { return /[0-9]/.test(v); } },
    { key: 'symbol', label: 'Symbol (!@#$%...)',  test: function (v) { return /[^A-Za-z0-9]/.test(v); } },
  ];

  function fields(group, root) {
    var scope = root || document;
    var sel = function (part) {
      return scope.querySelector('[data-pw="' + part + '"][data-pw-group="' + group + '"]');
    };
    return {
      input:      sel('input'),
      meter:      sel('meter'),
      confirm:    sel('confirm'),
      confirmMsg: sel('confirm-msg'),
    };
  }

  function score(value) {
    var passed = 0;
    CRITERIA.forEach(function (c) { if (c.test(value)) passed++; });
    return { passed: passed, pct: Math.round((passed / CRITERIA.length) * 100) };
  }

  function barColor(pct) {
    if (pct < 40)  return '#dc2626'; // red
    if (pct < 100) return '#f59e0b'; // amber
    return '#16a34a';                // green
  }

  function renderMeter(f) {
    if (!f.meter) return;
    var value = f.input.value;
    var s = score(value);

    if (!f.meter.dataset.pwBuilt) {
      f.meter.innerHTML =
        '<div class="if-pw-bar-track" style="height:6px;border-radius:3px;background:#e5e7eb;overflow:hidden;margin-top:6px;">' +
          '<div class="if-pw-bar-fill" style="height:100%;width:0%;transition:width .2s,background-color .2s;"></div>' +
        '</div>' +
        '<div class="if-pw-pct small text-muted mt-1"></div>' +
        '<ul class="if-pw-checklist small text-muted mt-1 mb-0 ps-3"></ul>';
      f.meter.dataset.pwBuilt = '1';
      var ul = f.meter.querySelector('.if-pw-checklist');
      CRITERIA.forEach(function (c) {
        var li = document.createElement('li');
        li.dataset.pwCriterion = c.key;
        li.textContent = c.label;
        ul.appendChild(li);
      });
    }

    var fill = f.meter.querySelector('.if-pw-bar-fill');
    fill.style.width = s.pct + '%';
    fill.style.backgroundColor = barColor(s.pct);

    var label = value === '' ? '' : (s.pct === 100 ? 'Strong password' :
      (s.pct >= 60 ? 'Medium strength — ' + s.pct + '%' : 'Weak — ' + s.pct + '%'));
    f.meter.querySelector('.if-pw-pct').textContent = label;

    CRITERIA.forEach(function (c) {
      var li = f.meter.querySelector('[data-pw-criterion="' + c.key + '"]');
      var ok = c.test(value);
      li.style.color = value === '' ? '' : (ok ? '#16a34a' : '#6b7280');
      li.style.textDecoration = ok && value !== '' ? 'line-through' : 'none';
    });

    f.meter.style.display = value === '' ? 'none' : 'block';
  }

  function renderConfirm(f) {
    if (!f.confirm || !f.confirmMsg) return;
    var pw = f.input.value, cf = f.confirm.value;
    if (cf === '') {
      f.confirmMsg.textContent = '';
      return;
    }
    if (pw === cf) {
      f.confirmMsg.textContent = 'Passwords match';
      f.confirmMsg.style.color = '#16a34a';
    } else {
      f.confirmMsg.textContent = 'Passwords do not match';
      f.confirmMsg.style.color = '#dc2626';
    }
  }

  function initGroup(group, root) {
    var f = fields(group, root);
    if (!f.input) return;
    if (f.input.dataset.pwInit === '1') return;
    f.input.dataset.pwInit = '1';

    f.input.addEventListener('input', function () {
      renderMeter(f);
      renderConfirm(f);
    });
    if (f.confirm) {
      f.confirm.addEventListener('input', function () { renderConfirm(f); });
    }
    renderMeter(f);
  }

  function initAll(root) {
    var groups = {};
    (root || document).querySelectorAll('[data-pw-group]').forEach(function (el) {
      groups[el.dataset.pwGroup] = true;
    });
    Object.keys(groups).forEach(function (g) { initGroup(g, root); });
  }

  document.addEventListener('DOMContentLoaded', function () { initAll(document); });

  function togglePwd(id) {
    var inp  = document.getElementById(id);
    var icon = document.getElementById(id + 'Icon');
    if (!inp) return;
    if (inp.type === 'password') { inp.type = 'text';     if (icon) icon.className = 'bi bi-eye-slash'; }
    else                         { inp.type = 'password'; if (icon) icon.className = 'bi bi-eye'; }
  }

  window.initPasswordStrength = initAll;
  window.togglePwd = togglePwd;
})();
