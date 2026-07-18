/**
 * InvoiceFlow - Country / Phone Dial-Code / State / Zip Field Enhancer
 * File: InvoiceFlow/assets/js/geo-fields.js
 *
 * Generic, reusable across every form in the app — wires up a country
 * <select> to auto-populate a phone dial-code prefix, swap the state
 * field between a <select> (when the country has a known state list)
 * and a free-text <input>, and update the zip field's placeholder.
 *
 * Requires window.GEO_DATA = { dial: {countryName: "+1", ...}, states: {countryName: [...]} }
 * to be set (see includes/geo_helper.php's getGeoJsForOptions(), rendered
 * as JSON on the page before this script loads).
 *
 * Markup contract — group related fields with a shared data-geo-group:
 *   <select data-geo="country" data-geo-group="g">...</select>
 *
 *   <!-- Phone: the visible input holds only the local digits and is
 *        never itself submitted — a hidden field carries the actual
 *        "dial code + local number" value under the real field name. -->
 *   <span  data-geo="dial" data-geo-group="g"></span>
 *   <input data-geo="phone" data-geo-group="g" placeholder="local number">
 *   <input type="hidden" data-geo="phone-hidden" data-geo-group="g" name="phone" value="...">
 *
 *   <select data-geo="state-select" data-geo-group="g" style="display:none"></select>
 *   <input  data-geo="state-input" data-geo-group="g" name="state">
 *   <input  data-geo="zip" data-geo-group="g">
 * Every element is optional — only what's present in a given group gets wired.
 *
 * Public API for pages that populate a form via JS (e.g. an "edit" modal
 * filled from a fetch response, not from the initial page render):
 *   window.geoFieldsSetPhone(group, fullPhoneValue [, root])
 *     Sets the hidden phone field to fullPhoneValue and re-splits it into
 *     dial-code + local-digits for display.
 *   window.geoFieldsRefresh(group [, root])
 *     Re-applies dial code / state list / zip placeholder for the group's
 *     *current* country value — call after setting the country <select>'s
 *     value from JS. Does not touch the phone field (call setPhone first,
 *     or leave it — refresh does not overwrite the hidden phone value).
 *   window.initGeoFields(root)
 *     Wires up any NEW groups found under root (e.g. markup injected after
 *     page load). Safe to call repeatedly — already-wired groups are skipped.
 */
(function () {
  'use strict';

  function fields(group, root) {
    var scope = root || document;
    var sel = function (part) {
      return scope.querySelector('[data-geo="' + part + '"][data-geo-group="' + group + '"]');
    };
    return {
      country:     sel('country'),
      dial:        sel('dial'),
      phone:       sel('phone'),
      phoneHidden: sel('phone-hidden'),
      stateSel:    sel('state-select'),
      stateInp:    sel('state-input'),
      zip:         sel('zip'),
    };
  }

  function dialFor(countryName) {
    var GEO = window.GEO_DATA || { dial: {}, states: {} };
    return GEO.dial[countryName] || '';
  }

  function phoneFormatFor(countryName) {
    var GEO = window.GEO_DATA || {};
    var formats = GEO.phoneFormats || {};
    return formats[countryName] || formats['__default__'] || [3, 3, 4];
  }

  // Every phone field in the app caps at 10 raw digits; group them with
  // spaces per the current country's pattern (falls back to 3-3-4). Some
  // country patterns sum to fewer than 10 (e.g. Ghana's 2-3-4 = 9) — the
  // final group absorbs any digits beyond the pattern's own total rather
  // than spilling into an orphaned extra group.
  function formatPhoneDigits(digits, pattern) {
    digits = digits.replace(/\D/g, '').slice(0, 10);
    var out = [];
    var i = 0;
    for (var p = 0; p < pattern.length && i < digits.length; p++) {
      var isLast = (p === pattern.length - 1);
      var len = isLast ? (digits.length - i) : pattern[p];
      out.push(digits.substr(i, len));
      i += len;
    }
    return out.join(' ');
  }

  // Cheap: reformats the visible local-digits field (10-digit cap +
  // country-appropriate spacing) and recomputes the hidden combined
  // phone value. Safe to call on every keystroke — does NOT touch the
  // state <select>'s option list.
  function syncPhone(group, root) {
    var f = fields(group, root);
    if (f.phone) {
      var pattern = f.country ? phoneFormatFor(f.country.value) : [3, 3, 4];
      f.phone.value = formatPhoneDigits(f.phone.value, pattern);
    }
    if (!f.phoneHidden) return;
    var dial  = f.country ? dialFor(f.country.value) : '';
    var local = f.phone ? f.phone.value.trim() : '';
    f.phoneHidden.value = local ? (dial + ' ' + local).trim() : '';
  }

  // Full refresh: dial code display, state option list (rebuilt), zip
  // placeholder, and the phone hidden value. Only call on country change
  // (or once at init) — rebuilding the state <select>'s options on every
  // keystroke elsewhere would wipe out whatever the user just picked.
  function refreshGroup(group, root) {
    var f = fields(group, root);
    if (!f.country) return;

    var GEO = window.GEO_DATA || { dial: {}, states: {} };
    var zipPlaceholders = window.GEO_ZIP_PLACEHOLDERS || {};
    var countryName = f.country.value;
    var dial = dialFor(countryName);

    if (f.dial) f.dial.textContent = dial || '+__';

    if (f.stateSel || f.stateInp) {
      var states = GEO.states[countryName] || [];
      // Whichever element is CURRENTLY the active (named) one holds the
      // value worth preserving across a rebuild — not always stateInp.
      var isSelectActive = f.stateSel && f.stateSel.name;
      var currentVal = isSelectActive ? f.stateSel.value : (f.stateInp ? f.stateInp.value : '');

      if (states.length > 0 && f.stateSel) {
        var esc = function (s) {
          return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        };
        // Preserve a pre-existing free-text value that doesn't match any
        // option in this country's list (e.g. legacy data entered before
        // the dropdown existed) instead of silently blanking it out.
        var extraOption = (currentVal && states.indexOf(currentVal) === -1)
          ? '<option value="' + esc(currentVal) + '" selected>' + esc(currentVal) + '</option>'
          : '';
        f.stateSel.innerHTML = '<option value="">— Select state/province —</option>' + extraOption +
          states.map(function (s) {
            var selected = (s === currentVal) ? ' selected' : '';
            return '<option value="' + esc(s) + '"' + selected + '>' + esc(s) + '</option>';
          }).join('');
        f.stateSel.style.display = '';
        f.stateSel.name = f.stateSel.dataset.fieldName || 'state';
        if (f.stateInp) { f.stateInp.style.display = 'none'; f.stateInp.removeAttribute('name'); }
      } else {
        if (f.stateSel) { f.stateSel.style.display = 'none'; f.stateSel.removeAttribute('name'); }
        if (f.stateInp) {
          f.stateInp.style.display = '';
          f.stateInp.name = f.stateInp.dataset.fieldName || 'state';
          if (!f.stateInp.value && currentVal) f.stateInp.value = currentVal;
        }
      }
    }

    if (f.zip) f.zip.placeholder = zipPlaceholders[countryName] || 'Postal / ZIP code';

    syncPhone(group, root);
  }

  function setPhone(group, fullValue, root) {
    var f = fields(group, root);
    if (!f.phoneHidden) return;
    if (f.phone) {
      var existing = (fullValue || '').trim();
      var dial = f.country ? dialFor(f.country.value) : '';
      var local = (dial && existing.indexOf(dial) === 0) ? existing.slice(dial.length).trim() : existing;
      var pattern = f.country ? phoneFormatFor(f.country.value) : [3, 3, 4];
      f.phone.value = formatPhoneDigits(local, pattern);
      f.phoneHidden.value = f.phone.value ? (dial + ' ' + f.phone.value).trim() : '';
    } else {
      f.phoneHidden.value = fullValue || '';
    }
  }

  function initGroup(group, root) {
    var f = fields(group, root);
    if (!f.country) return;
    if (f.country.dataset.geoInit === '1') return; // don't double-wire listeners
    f.country.dataset.geoInit = '1';

    // Capture the real field name before we start toggling `name` on
    // whichever of select/input is hidden — only ONE of the two markup
    // elements needs to declare the actual name= in HTML, the other
    // inherits it here so submission is correct regardless of which one
    // happens to be active when the form is submitted.
    var stateFieldName = (f.stateSel && f.stateSel.name) || (f.stateInp && f.stateInp.name) || ('geo_' + group + '_state');
    if (f.stateSel) f.stateSel.dataset.fieldName = stateFieldName;
    if (f.stateInp) f.stateInp.dataset.fieldName = stateFieldName;

    f.country.addEventListener('change', function () { refreshGroup(group, root); });
    if (f.phone) {
      f.phone.addEventListener('input', function () { syncPhone(group, root); });
      f.phone.addEventListener('change', function () { syncPhone(group, root); });
    }
    if (f.stateSel) {
      f.stateSel.addEventListener('change', function () { /* value already correct, nothing to sync */ });
    }

    // Pre-fill on first load: split any existing combined phone value
    // rendered server-side into the hidden field.
    if (f.phoneHidden && f.phoneHidden.value) {
      setPhone(group, f.phoneHidden.value, root);
    }

    refreshGroup(group, root);
  }

  function initAll(root) {
    var groups = {};
    (root || document).querySelectorAll('[data-geo-group]').forEach(function (el) {
      groups[el.dataset.geoGroup] = true;
    });
    Object.keys(groups).forEach(function (g) { initGroup(g, root); });
  }

  document.addEventListener('DOMContentLoaded', function () { initAll(document); });

  window.initGeoFields     = initAll;
  window.geoFieldsRefresh  = refreshGroup;
  window.geoFieldsSetPhone = setPhone;
})();
