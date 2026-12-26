/* Shared runtime for Netatmo IoT dedicated widgets (NRV & Thermostat, Dashboard & Mobile) */

(function () {
  'use strict';

  if (window.netatmoIotWidgets && window.netatmoIotWidgets._version === 1) {
    return;
  }

  function subscribeCmd(cmdId, uid, root, handler) {
    if (!cmdId || typeof jeedom === 'undefined' || !jeedom.cmd || typeof jeedom.cmd.addUpdateFunction !== 'function') {
      return;
    }
    window._netatmoIotCmdBus = window._netatmoIotCmdBus || {};
    let entry = window._netatmoIotCmdBus[cmdId];

    function installDispatcher(busEntry) {
      const dispatcher = function (_opt) {
        if (typeof busEntry.prev === 'function') {
          try { busEntry.prev(_opt); } catch (e) {}
        }
        busEntry.listeners.forEach(function (item, key) {
          if (!document.contains(item.root)) {
            busEntry.listeners.delete(key);
            return;
          }
          try { item.fn(_opt); } catch (e) {}
        });
      };
      dispatcher._isNetatmoIotBus = true;
      jeedom.cmd.addUpdateFunction(cmdId, dispatcher);
    }

    if (!entry) {
      const prev = (jeedom.cmd.update && typeof jeedom.cmd.update[cmdId] === 'function' && !jeedom.cmd.update[cmdId]._isNetatmoIotBus)
        ? jeedom.cmd.update[cmdId]
        : null;
      entry = { prev: prev, listeners: new Map() };
      window._netatmoIotCmdBus[cmdId] = entry;
      installDispatcher(entry);
    } else if (jeedom.cmd.update && typeof jeedom.cmd.update[cmdId] === 'function' && !jeedom.cmd.update[cmdId]._isNetatmoIotBus) {
      entry.prev = jeedom.cmd.update[cmdId];
      installDispatcher(entry);
    }

    entry.listeners.set(uid, { root: root, fn: handler });
  }

  function formatTemp(val) {
    const num = parseFloat(val);
    return isNaN(num) ? '--' : num.toFixed(1);
  }

  function initWidget(cfg) {
    if (!cfg || !cfg.selector || !cfg.uid) return;
    const root = document.querySelector(cfg.selector + '[data-eqLogic_uid="' + cfg.uid + '"]');
    if (!root) return;

    const p = cfg.prefix; // 'nrv', 'thm', 'nrvm', 'thmm'
    const isMobile = p === 'nrvm' || p === 'thmm';
    const ids = cfg.ids || {};
    const labels = cfg.modeLabels || {};

    let currentSetpoint = parseFloat(cfg.initialSetpoint);
    if (isNaN(currentSetpoint)) currentSetpoint = 20.0;
    let debounceTimer = null;

    let modAnticip = false;
    let roomAnticip = false;
    const initialAnticipEl = root.querySelector('.' + p + '-badge-anticip');
    if (initialAnticipEl && !initialAnticipEl.classList.contains('hidden')) {
      modAnticip = true;
    }

    function syncBadgesContainer() {
      const wrap = root.querySelector('.' + p + '-badges');
      if (!wrap) return;
      const hasVisible = Array.from(wrap.querySelectorAll('.' + p + '-badge')).some(function (b) {
        return !b.classList.contains('hidden');
      });
      wrap.classList.toggle('hidden', !hasVisible);
    }

    function updateSetpointDisplay(val) {
      const formatted = formatTemp(val);
      if (isMobile) {
        const spEl = root.querySelector('.' + p + '-sp-val');
        if (spEl) spEl.textContent = formatted + '°';
        return;
      }
      const spEl = root.querySelector('.' + p + '-sp-num');
      const einkEl = root.querySelector('.' + p + '-eink');
      if (spEl) spEl.textContent = formatted;
      if (einkEl && formatted !== '--') einkEl.textContent = formatted + '°';
    }

    function updateModeUI(mode) {
      const m = String(mode || '').toLowerCase();
      const labelSel = isMobile ? ('.' + p + '-mode-label') : ('.' + p + '-setpoint-mode');
      const btnSel = isMobile ? ('.' + p + '-mode') : ('.' + p + '-mode-btn');
      const labelEl = root.querySelector(labelSel);
      if (labelEl) labelEl.textContent = labels[m] || m || '--';

      root.querySelectorAll(btnSel).forEach(function (btn) {
        const target = btn.dataset.mode;
        const active = (target === 'schedule' && (m === 'schedule' || m === 'home')) || target === m;
        btn.classList.toggle('is-active', active);
      });
    }

    function updateHeatingUI(power) {
      const pct = Math.max(0, Math.min(100, parseInt(power, 10) || 0));
      if (isMobile) {
        const el = root.querySelector('.' + p + '-heat-val');
        if (el) el.textContent = String(pct);
        return;
      }
      const dial = root.querySelector('.nrv-dial-row');
      const fill = root.querySelector('.nrv-heating-fill');
      const pctEl = root.querySelector('.nrv-heating-pct');
      if (dial) dial.classList.toggle('is-heating', pct > 0);
      if (fill) fill.style.width = pct + '%';
      if (pctEl) pctEl.textContent = pct + '%';
    }

    function updateBoilerUI(val) {
      const isOn = parseInt(val, 10) === 1;
      if (isMobile) {
        const wrap = root.querySelector('.thmm-boiler');
        const txt = root.querySelector('.thmm-boiler-txt');
        if (wrap) wrap.classList.toggle('is-on', isOn);
        if (txt) txt.textContent = isOn ? 'ON' : 'OFF';
        return;
      }
      const hero = root.querySelector('.thm-hero');
      const pill = root.querySelector('.thm-boiler-pill');
      const label = root.querySelector('.thm-boiler-label');
      if (hero) hero.classList.toggle('is-heating', isOn);
      if (pill) pill.classList.toggle('is-on', isOn);
      if (label) label.textContent = isOn ? (cfg.boilerOnLabel || 'ON') : (cfg.boilerOffLabel || 'OFF');
    }

    function updateBatteryUI(pctVal) {
      const pct = Math.max(0, Math.min(100, parseInt(pctVal, 10) || 0));
      if (isMobile) {
        const el = root.querySelector('.' + p + '-bat-val');
        if (el) el.textContent = String(pct);
        return;
      }
      const wrap = root.querySelector('.' + p + '-battery');
      const valEl = root.querySelector('.' + p + '-battery-val');
      const iconEl = wrap ? wrap.querySelector('i') : null;
      if (valEl) valEl.textContent = pct + '%';
      if (wrap) {
        wrap.classList.remove(p + '-bat-ok', p + '-bat-warn', p + '-bat-low');
        wrap.classList.add(pct <= 20 ? (p + '-bat-low') : (pct <= 45 ? (p + '-bat-warn') : (p + '-bat-ok')));
      }
      if (iconEl) {
        iconEl.className = pct >= 85 ? 'fas fa-battery-full'
          : pct >= 60 ? 'fas fa-battery-three-quarters'
          : pct >= 35 ? 'fas fa-battery-half'
          : pct >= 15 ? 'fas fa-battery-quarter'
          : 'fas fa-battery-empty';
      }
    }

    function updateRfUI(rfVal) {
      const val = parseInt(rfVal, 10);
      const valEl = root.querySelector('.' + p + '-rf-val');
      if (valEl) valEl.textContent = isNaN(val) ? '--' : String(val);
      if (isMobile) return;
      const bars = root.querySelectorAll('.' + p + '-rf-bars span');
      let level = 0;
      if (!isNaN(val)) {
        if (val <= 60) level = 4;
        else if (val <= 70) level = 3;
        else if (val <= 80) level = 2;
        else level = 1;
      }
      bars.forEach(function (bar, idx) {
        bar.classList.toggle('on', idx < level);
      });
    }

    // Refresh button
    const refreshSel = isMobile ? ('.' + p + '-refresh') : ('.' + p + '-refresh-btn');
    const refreshBtn = root.querySelector(refreshSel);
    if (refreshBtn && ids.refresh) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.classList.add('is-spinning');
        jeedom.cmd.execute({
          id: ids.refresh,
          complete: function () {
            setTimeout(function () { refreshBtn.classList.remove('is-spinning'); }, 450);
          }
        });
      });
    }

    // Setpoint +/- with 500ms debounce
    function stepSetpoint(delta) {
      if (!ids.roomSetTemp) return;
      currentSetpoint = Math.max(5.0, Math.min(30.0, Math.round((currentSetpoint + delta) * 2) / 2));
      updateSetpointDisplay(currentSetpoint);
      updateModeUI('manual');

      if (debounceTimer) clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        jeedom.cmd.execute({
          id: ids.roomSetTemp,
          value: { slider: currentSetpoint }
        });
      }, 500);
    }

    const minusBtn = root.querySelector(isMobile ? ('.' + p + '-minus') : ('.' + p + '-btn-minus'));
    const plusBtn = root.querySelector(isMobile ? ('.' + p + '-plus') : ('.' + p + '-btn-plus'));
    if (minusBtn) minusBtn.addEventListener('click', function () { stepSetpoint(-0.5); });
    if (plusBtn) plusBtn.addEventListener('click', function () { stepSetpoint(0.5); });

    // Quick mode buttons
    root.querySelectorAll(isMobile ? ('.' + p + '-mode') : ('.' + p + '-mode-btn')).forEach(function (btn) {
      btn.addEventListener('click', function () {
        const cmdId = btn.dataset.cmd_id;
        if (!cmdId) return;
        updateModeUI(btn.dataset.mode);
        jeedom.cmd.execute({ id: cmdId });
      });
    });

    // Event bus subscriptions
    if (!isMobile) {
      subscribeCmd(ids.reachable, cfg.uid, root, function (_opt) {
        const dot = root.querySelector('.' + p + '-status-dot');
        if (dot) dot.classList.toggle('is-offline', parseInt(_opt.display_value, 10) !== 1);
      });
      subscribeCmd(ids.anticipating, cfg.uid, root, function (_opt) {
        modAnticip = parseInt(_opt.display_value, 10) === 1;
        const badge = root.querySelector('.' + p + '-badge-anticip');
        if (badge) badge.classList.toggle('hidden', !(modAnticip || roomAnticip));
        syncBadgesContainer();
      });
      subscribeCmd(ids.roomAnticipating, cfg.uid, root, function (_opt) {
        roomAnticip = parseInt(_opt.display_value, 10) === 1;
        const badge = root.querySelector('.' + p + '-badge-anticip');
        if (badge) badge.classList.toggle('hidden', !(modAnticip || roomAnticip));
        syncBadgesContainer();
      });
      subscribeCmd(ids.roomOpenWindow, cfg.uid, root, function (_opt) {
        const badge = root.querySelector('.' + p + '-badge-window');
        if (badge) badge.classList.toggle('hidden', parseInt(_opt.display_value, 10) !== 1);
        syncBadgesContainer();
      });
    }

    subscribeCmd(ids.batteryPercent, cfg.uid, root, function (_opt) {
      updateBatteryUI(_opt.display_value);
    });
    subscribeCmd(ids.rfStrength, cfg.uid, root, function (_opt) {
      updateRfUI(_opt.display_value);
    });
    subscribeCmd(ids.roomTemp, cfg.uid, root, function (_opt) {
      const el = root.querySelector(isMobile ? ('.' + p + '-temp-val') : ('.' + p + '-measured-val'));
      if (el) el.textContent = formatTemp(_opt.display_value);
    });
    subscribeCmd(ids.roomSetpoint, cfg.uid, root, function (_opt) {
      const val = parseFloat(_opt.display_value);
      if (!isNaN(val)) {
        currentSetpoint = val;
        updateSetpointDisplay(val);
      }
    });
    subscribeCmd(ids.roomMode, cfg.uid, root, function (_opt) {
      updateModeUI(_opt.display_value);
    });
    if (ids.roomHeatingPower) {
      subscribeCmd(ids.roomHeatingPower, cfg.uid, root, function (_opt) {
        updateHeatingUI(_opt.display_value);
      });
    }
    if (ids.boilerStatus) {
      subscribeCmd(ids.boilerStatus, cfg.uid, root, function (_opt) {
        updateBoilerUI(_opt.display_value);
      });
    }
  }

  window.netatmoIotWidgets = {
    _version: 1,
    init: initWidget
  };

  if (Array.isArray(window._netatmoIotWidgetQueue)) {
    window._netatmoIotWidgetQueue.splice(0).forEach(function (cfg) {
      initWidget(cfg);
    });
  }
})();
