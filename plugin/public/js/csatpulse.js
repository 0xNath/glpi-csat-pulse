/*
 * glpi-csat-pulse - Strict-CSP client interactions & glpi-realtime listener
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

(function () {
    'use strict';

    function initTrendTabs() {
        var tabGroup = document.querySelector('[data-csatpulse-tabs="trends"]');
        if (!tabGroup) {
            return;
        }
        var buttons = tabGroup.querySelectorAll('button[data-tab-target]');
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-tab-target');
                buttons.forEach(function (other) {
                    var isCurrent = other === btn;
                    other.classList.toggle('btn-primary', isCurrent);
                    other.classList.toggle('btn-outline-secondary', !isCurrent);
                    var panelId = other.getAttribute('data-tab-target');
                    var panel = panelId ? document.getElementById(panelId) : null;
                    if (panel) {
                        panel.classList.toggle('d-none', panelId !== targetId);
                    }
                });
            });
        });
    }

    function initVoteForm() {
        var form = document.querySelector('[data-csatpulse-vote-form="1"]');
        if (!form) {
            return;
        }

        var starRadios = form.querySelectorAll('.csatpulse-star-btn input[type="radio"]');
        starRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                starRadios.forEach(function (r) {
                    if (r.parentElement) {
                        r.parentElement.classList.toggle('is-selected', r.checked);
                    }
                });
            });
        });

        var tagChecks = form.querySelectorAll('.csatpulse-tag-pill input[type="checkbox"]');
        tagChecks.forEach(function (cb) {
            cb.addEventListener('change', function () {
                if (cb.parentElement) {
                    cb.parentElement.classList.toggle('is-selected', cb.checked);
                }
            });
        });
    }

    function initRealtimeListener() {
        var dashboard = document.querySelector('[data-csatpulse-dashboard="1"]');
        if (!dashboard) {
            return;
        }

        window.addEventListener('glpi-realtime:event', function (ev) {
            if (!ev || !ev.detail || ev.detail.plugin !== 'csatpulse') {
                return;
            }
            if (ev.detail.event === 'csat.alert') {
                var alertsEl = dashboard.querySelector('[data-kpi="alerts"]');
                if (alertsEl) {
                    var current = parseInt(alertsEl.textContent || '0', 10);
                    if (!Number.isNaN(current)) {
                        alertsEl.textContent = String(current + 1);
                    }
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initTrendTabs();
            initVoteForm();
            initRealtimeListener();
        });
    } else {
        initTrendTabs();
        initVoteForm();
        initRealtimeListener();
    }
})();
