
  (function() {
    const tpzI18n = PRTDFTWorkspace.i18n;
    const apiUrl = PRTDFTWorkspace.ajaxUrl + '?action=prtdft_workspace_dashboard&security=' + encodeURIComponent(PRTDFTWorkspace.nonce);

    const dateFromInput = document.getElementById('tpz-from');
    const dateToInput   = document.getElementById('tpz-to');
    const applyBtn      = document.getElementById('tpz-apply');
    const dashboardEl   = document.querySelector('.tpz-dashboard');

    const rangeButtons  = document.querySelectorAll('.tpz-filters button[data-range]');

    const kpiOrdersTpz   = document.getElementById('tpz-kpi-orders-tpz');
    const kpiOrdersShare = document.getElementById('tpz-kpi-orders-share');
    const kpiRevenueTpz  = document.getElementById('tpz-kpi-revenue-tpz');
    const kpiRevenueShare= document.getElementById('tpz-kpi-revenue-share');
    const kpiAovTpz      = document.getElementById('tpz-kpi-aov-tpz');
    const kpiAovCompare  = document.getElementById('tpz-kpi-aov-compare');
    const kpiCrTpz       = document.getElementById('tpz-kpi-cr-tpz');
    const kpiClicksSess  = document.getElementById('tpz-kpi-clicks-sessions');
    const kpiProductsTpz = document.getElementById('tpz-kpi-products-tpz');
    const kpiClicksTpz   = document.getElementById('tpz-kpi-clicks-tpz');
    const kpiClicksRange = document.getElementById('tpz-kpi-clicks-range');

    const tableTopSoldBody = document.querySelector('#tpz-table-top-sold tbody');
    const heatmapContainer = document.getElementById('tpz-heatmap');

    const charts = {
      ordersLine: null,
      sharePie: null,
      topSold: null,
      topClicked: null,
      lowConversion: null
    };

    const configSection = document.getElementById('tpz-config-section');
    const statsSection  = document.querySelector('.tpz-dashboard');
    const tabConfig     = document.getElementById('tpz-tab-config');
    const tabStats      = document.getElementById('tpz-tab-stats');
    const configModeButtons = Array.from(document.querySelectorAll('[data-tpz-mode-target="config"]'));
    const statsModeButtons = Array.from(document.querySelectorAll('[data-tpz-mode-target="stats"]'));
    let statsLoadedOnce = false;

    function formatCurrency(value) {
      return new Intl.NumberFormat('it-IT', {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 2
      }).format(value || 0);
    }

    function formatPercent(value) {
      return (value * 100).toFixed(1) + '%';
    }

    function formatDateIt(dateStr) {
      if (!dateStr) return '';
      const [y, m, d] = dateStr.split('-');
      if (!y || !m || !d) return dateStr;
      return `${d}/${m}/${y}`;
    }

    function animateKpi(el, newValue, formatter) {
      if (!el) return;
      const oldRaw = parseFloat(el.dataset.raw || '0') || 0;
      const target = Number.isFinite(newValue) ? newValue : 0;
      el.dataset.raw = target;

      const duration = 600;
      const start = performance.now();

      function frame(now) {
        const t = Math.min((now - start) / duration, 1);
        const eased = t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
        const val = oldRaw + (target - oldRaw) * eased;

        if (formatter) {
          el.textContent = formatter(val);
        } else {
          el.textContent = Math.round(val).toString();
        }

        if (t < 1) {
          requestAnimationFrame(frame);
        }
      }
      requestAnimationFrame(frame);
    }

    function setDefaultDates(daysBack) {
      const today = new Date();
      const from = new Date();
      from.setDate(today.getDate() - daysBack);

      const pad = n => String(n).padStart(2, '0');
      const fromStr = `${from.getFullYear()}-${pad(from.getMonth() + 1)}-${pad(from.getDate())}`;
      const toStr   = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;

      dateFromInput.value = fromStr;
      dateToInput.value   = toStr;
    }

    function getCurrentDates() {
      return { from: dateFromInput.value, to: dateToInput.value };
    }

    function setActiveRangeButton(btn) {
      rangeButtons.forEach(b => b.classList.remove('tpz-active'));
      if (btn) btn.classList.add('tpz-active');
    }

    function attachHoverGlow() {
      const glowTargets = document.querySelectorAll('.tpz-kpi-card, .tpz-chart-card, .tpz-filters button[data-range]');
      glowTargets.forEach(card => {
        card.addEventListener('mousemove', e => {
          const rect = card.getBoundingClientRect();
          const x = ((e.clientX - rect.left) / rect.width) * 100;
          const y = ((e.clientY - rect.top) / rect.height) * 100;
          card.style.setProperty('--hover-x', `${x}%`);
          card.style.setProperty('--hover-y', `${y}%`);
        });
        card.addEventListener('mouseleave', () => {
          card.style.removeProperty('--hover-x');
          card.style.removeProperty('--hover-y');
        });
      });
    }

    async function loadDashboard() {
      const { from, to } = getCurrentDates();
      if (!from || !to) return;

      const params = new URLSearchParams({ from, to });
      let url = apiUrl;
      url += (url.indexOf('?') === -1 ? '?' : '&') + params.toString();

      if (dashboardEl) {
        dashboardEl.classList.add('tpz-loading');
      }

      try {
        const res = await fetch(url, { credentials: 'same-origin' });
        const data = await res.json();
        if (!data.success) {
          document.getElementById('prtdft-workspace-message').textContent = data.error || 'Statistiche non disponibili.';
          return;
        }

        updateKPIs(data.summary);
        renderTimeSeriesChart(data.timeseries);
        renderSharePieChart(data.summary);
        renderTopSoldChart(data.top_products_sold);
        renderTopClickedChart(data.top_products_clicked);
        renderLowConversionChart(data.low_conversion_products);
        renderTopSoldTable(data.top_products_sold);
        renderHeatmap(data.heatmap);

      } catch (e) {
        document.getElementById('prtdft-workspace-message').textContent = 'Statistiche momentaneamente non disponibili. Riprova.';
      } finally {
        if (dashboardEl) {
          setTimeout(() => dashboardEl.classList.remove('tpz-loading'), 250);
        }
      }
    }

    function updateKPIs(summary) {
      const ordTpz   = summary.orders_tpz || 0;
      const ordTot   = summary.orders_tot || 0;
      const revTpz   = summary.revenue_tpz || 0;
      const revTot   = summary.revenue_tot || 0;
      const aovTpz   = summary.aov_tpz || 0;
      const aovAll   = summary.aov_total || 0;
      const crTpz    = summary.cr_tpz || 0;
      const clicks   = summary.clicks_tpz || 0;
      const sessions = summary.sessions_tpz || 0;
      const prodTpz  = summary.products_sold_tpz || 0;

      const ordersShare  = ordTot > 0 ? ordTpz / ordTot : 0;
      const revenueShare = revTot > 0 ? revTpz / revTot : 0;
      const aovDiff      = aovAll > 0 ? ((aovTpz - aovAll) / aovAll) : 0;

      animateKpi(kpiOrdersTpz, ordTpz, v => Math.round(v).toString());
      kpiOrdersShare.textContent = ordTot > 0
        ? `${formatPercent(ordersShare)} ${tpzI18n.orders_total_share}`
        : tpzI18n.no_total_orders;

      animateKpi(kpiRevenueTpz, revTpz, v => formatCurrency(v));
      kpiRevenueShare.textContent = revTot > 0
        ? `${formatPercent(revenueShare)} ${tpzI18n.revenue_total_share}`
        : tpzI18n.no_total_revenue;

      animateKpi(kpiAovTpz, aovTpz, v => formatCurrency(v));
      if (aovAll > 0) {
        const sign = aovDiff >= 0 ? '+' : '';
        kpiAovCompare.textContent = `${sign}${formatPercent(aovDiff)} ${tpzI18n.vs_total_aov} (${formatCurrency(aovAll)})`;
      } else {
        kpiAovCompare.textContent = tpzI18n.no_total_aov;
      }

      animateKpi(kpiCrTpz, crTpz, v => formatPercent(v));
      kpiClicksSess.textContent = `${clicks} ${tpzI18n.clicks} · ${sessions} ${tpzI18n.sessions}`;

      animateKpi(kpiProductsTpz, prodTpz, v => Math.round(v).toString());

      if (kpiClicksTpz) {
        animateKpi(kpiClicksTpz, clicks, v => Math.round(v).toString());
      }

      if (kpiClicksRange) {
        const dates = getCurrentDates();
        if (dates.from && dates.to) {
          kpiClicksRange.textContent =
            `${formatDateIt(dates.from)} → ${formatDateIt(dates.to)}`;
        } else {
          kpiClicksRange.textContent = tpzI18n.selected_period;
        }
      }
    }

    function destroyChart(chartKey) {
      if (charts[chartKey]) {
        charts[chartKey].destroy();
        charts[chartKey] = null;
      }
    }

    function renderTimeSeriesChart(timeseries) {
      const canvas = document.getElementById('tpz-orders-line-chart');
      if (!canvas) return;

      const ctx = canvas.getContext('2d');
      destroyChart('ordersLine');

      if (!Array.isArray(timeseries) || !timeseries.length) {
        charts.ordersLine = new Chart(ctx, {
          type: 'line',
          data: { labels: [], datasets: [] },
          options: { plugins: { legend: { display: false } } }
        });
        return;
      }

      const labels = timeseries.map(r => r.date);

      const clicksTpz   = timeseries.map(r => Number(r.clicks_tpz  || 0));
      const ordersTpz   = timeseries.map(r => Number(r.orders_tpz  || 0));
      const revenueTpz  = timeseries.map(r => Number(r.revenue_tpz || 0));

      charts.ordersLine = new Chart(ctx, {
        type: 'line',
        data: {
          labels,
          datasets: [
            {
              label: tpzI18n.clicks_tpz,
              data: clicksTpz,
              borderWidth: 2,
              tension: 0.25,
              pointRadius: 2,
              yAxisID: 'y'
            },
            {
              label: tpzI18n.orders_tpz,
              data: ordersTpz,
              borderWidth: 2,
              borderDash: [4, 3],
              tension: 0.25,
              pointRadius: 2,
              yAxisID: 'y'
            },
            {
              label: tpzI18n.revenue_tpz,
              data: revenueTpz,
              borderWidth: 2,
              tension: 0.25,
              pointRadius: 2,
              yAxisID: 'y2'
            }
          ]
        },
        options: {
          responsive: true,
          interaction: {
            mode: 'index',
            intersect: false
          },
          plugins: {
            legend: {
              labels: { font: { size: 11 } }
            },
            tooltip: {
              callbacks: {
                label: ctx => {
                  const label = ctx.dataset.label || '';
                  const v = ctx.parsed.y;
                  if (ctx.dataset.yAxisID === 'y2') {
                    return `${label}: ${formatCurrency(v)}`;
                  }
                  return `${label}: ${v}`;
                }
              }
            }
          },
          scales: {
            x: {
              ticks: {
                autoSkip: true,
                maxTicksLimit: 10
              }
            },
            y: {
              beginAtZero: true,
              title: {
                display: true,
                text: tpzI18n.clicks_orders_axis
              }
            },
            y2: {
              beginAtZero: true,
              position: 'right',
              grid: {
                drawOnChartArea: false
              },
              title: {
                display: true,
                text: tpzI18n.revenue_axis
              },
              ticks: {
                callback: value => formatCurrency(value)
              }
            }
          }
        }
      });
    }

    function renderSharePieChart(summary) {
      const ctx = document.getElementById('tpz-share-pie-chart').getContext('2d');
      destroyChart('sharePie');

      const revTpz = summary.revenue_tpz || 0;
      const revOthers = Math.max((summary.revenue_tot || 0) - revTpz, 0);

      charts.sharePie = new Chart(ctx, {
        type: 'pie',
        data: {
          labels: ['Trovaprezzi', tpzI18n.other_channels],
          datasets: [
            {
              data: [revTpz, revOthers]
            }
          ]
        },
        options: {
          plugins: {
            legend: {
              position: 'bottom',
              labels: { font: { size: 11 } }
            },
            tooltip: {
              callbacks: {
                label: ctx => {
                  const label = ctx.label || '';
                  const value = ctx.parsed || 0;
                  return `${label}: ${formatCurrency(value)}`;
                }
              }
            }
          }
        }
      });
    }

    function renderTopSoldChart(products) {
      const ctx = document.getElementById('tpz-top-sold-chart').getContext('2d');
      destroyChart('topSold');

      if (!products || !products.length) {
        charts.topSold = new Chart(ctx, {
          type: 'bar',
          data: { labels: [], datasets: [] },
          options: { plugins: { legend: { display: false } } }
        });
        return;
      }

      const top = products.slice(0, 10);
      const labels = top.map(p => p.product_title);
      const data = top.map(p => p.revenue_tpz);

      charts.topSold = new Chart(ctx, {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              label: tpzI18n.revenue_tpz,
              data: data
            }
          ]
        },
        options: {
          indexAxis: 'y',
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: ctx => formatCurrency(ctx.parsed.x)
              }
            }
          },
          scales: {
            x: { beginAtZero: true }
          }
        }
      });
    }

    function renderTopClickedChart(products) {
      const ctx = document.getElementById('tpz-top-clicked-chart').getContext('2d');
      destroyChart('topClicked');

      if (!products || !products.length) {
        charts.topClicked = new Chart(ctx, {
          type: 'bar',
          data: { labels: [], datasets: [] },
          options: { plugins: { legend: { display: false } } }
        });
        return;
      }

      const top = products.slice(0, 10);
      const labels = top.map(p => p.product_title);
      const data = top.map(p => p.clicks_tpz);

      charts.topClicked = new Chart(ctx, {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              label: tpzI18n.clicks_tpz,
              data: data
            }
          ]
        },
        options: {
          indexAxis: 'y',
          plugins: {
            legend: { display: false },
            tooltip: {
              callbacks: {
                label: ctx => ctx.parsed.x + ' ' + tpzI18n.clicks
              }
            }
          },
          scales: {
            x: { beginAtZero: true }
          }
        }
      });
    }

    function renderLowConversionChart(products) {
      const canvas = document.getElementById('tpz-low-conversion-scatter');
      if (!canvas) return;

      const ctx = canvas.getContext('2d');
      destroyChart('lowConversion');

      if (!Array.isArray(products) || !products.length) {
        charts.lowConversion = new Chart(ctx, {
          type: 'scatter',
          data: { datasets: [] },
          options: {
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: { enabled: false }
            },
            scales: {
              x: {
                type: 'linear',
                position: 'bottom',
                title: { display: true, text: tpzI18n.clicks_tpz }
              },
              y: {
                min: 0,
                max: 0.1,
                title: { display: true, text: tpzI18n.cr_axis },
                ticks: {
                  stepSize: 0.1,
                  callback: value => value.toFixed(1)
                }
              }
            }
          }
        });
        return;
      }

      const data = products.map(p => {
        const clicks = Number(p.clicks_tpz || 0);
        const orders = Number(p.orders_tpz || 0);
        const cr     = clicks > 0 ? (orders / clicks) : 0;

        return {
          x: clicks,
          y: cr,
          clicks,
          orders,
          cr,
          product_title: p.product_title || tpzI18n.untitled
        };
      });

      let maxCrRaw = Math.max(...data.map(d => d.cr));
      if (!isFinite(maxCrRaw) || maxCrRaw <= 0) {
        maxCrRaw = 0.1;
      }
      const maxCrRounded = Math.ceil(maxCrRaw * 10) / 10; // es. 0.27 -> 0.3

      charts.lowConversion = new Chart(ctx, {
        type: 'scatter',
        data: {
          datasets: [
            {
              label: tpzI18n.products_label,
              data,
              pointRadius: 4
            }
          ]
        },
        options: {
          maintainAspectRatio: false,   // 🔑 usa l'altezza della card (220px)
          plugins: {
            tooltip: {
              callbacks: {
                label: ctx => {
                  const d = ctx.raw;
                  const crPct = (d.cr * 100).toFixed(1) + '%';
                  return `${d.product_title} - ${tpzI18n.clicks}: ${d.clicks}, ${tpzI18n.orders}: ${d.orders}, CR: ${crPct}`;
                }
              }
            },
            legend: { display: false }
          },
          scales: {
            x: {
              type: 'linear',
              position: 'bottom',
              title: { display: true, text: tpzI18n.clicks_tpz }
            },
            y: {
              min: 0,
              max: maxCrRounded,
              title: { display: true, text: tpzI18n.cr_axis },
              ticks: {
                stepSize: 0.1,
                callback: value => value.toFixed(1)
              }
            }
          }
        }
      });
    }

    function renderTopSoldTable(products) {
      tableTopSoldBody.innerHTML = '';
      if (!products || !products.length) {
        const tr = document.createElement('tr');
        tr.className = 'tpz-row-empty';
        const td = document.createElement('td');
        td.colSpan = 6;
        td.textContent = tpzI18n.no_data;
        tr.appendChild(td);
        tableTopSoldBody.appendChild(tr);
        return;
      }

      products.forEach(p => {
        const tr = document.createElement('tr');

        const tdProd = document.createElement('td');
        const wrapper = document.createElement('div');
        wrapper.className = 'tpz-product-cell';

        if (p.product_image) {
          const img = document.createElement('img');
          img.src = p.product_image;
          img.alt = p.product_title;
          wrapper.appendChild(img);
        }

        const textWrap = document.createElement('div');
        const name = document.createElement('div');
        name.className = 'tpz-product-name';
        name.textContent = p.product_title;
        textWrap.appendChild(name);

        if (p.variant_title) {
          const variant = document.createElement('div');
          variant.className = 'tpz-product-variant';
          variant.textContent = p.variant_title;
          textWrap.appendChild(variant);
        }

        wrapper.appendChild(textWrap);
        tdProd.appendChild(wrapper);
        tr.appendChild(tdProd);

        const tdClicks = document.createElement('td');
        const clicks = Number(p.clicks_tpz || 0);
        tdClicks.textContent = clicks;
        tr.appendChild(tdClicks);

        const tdOrders = document.createElement('td');
        const orders = Number(p.orders_tpz || 0);
        tdOrders.textContent = orders;
        tr.appendChild(tdOrders);

        const tdQty = document.createElement('td');
        tdQty.textContent = p.qty_tpz || 0;
        tr.appendChild(tdQty);

        const tdRevenue = document.createElement('td');
        tdRevenue.textContent = formatCurrency(p.revenue_tpz || 0);
        tr.appendChild(tdRevenue);

        const tdCr = document.createElement('td');
        const cr = clicks > 0 ? (orders / clicks) : 0;
        tdCr.textContent = formatPercent(cr);
        tr.appendChild(tdCr);

        tableTopSoldBody.appendChild(tr);
      });
    }

    function renderHeatmap(heatmap) {
      heatmapContainer.innerHTML = '';
      if (!heatmap || !heatmap.matrix) return;

      const matrix = heatmap.matrix;
      const maxClicks = heatmap.max_clicks || 0;

      const weekDays = tpzI18n.week_days;

      const headerEmpty = document.createElement('div');
      headerEmpty.className = 'tpz-heatmap-header';
      heatmapContainer.appendChild(headerEmpty);

      for (let h = 0; h < 24; h++) {
        const cell = document.createElement('div');
        cell.className = 'tpz-heatmap-header';
        cell.textContent = h;
        heatmapContainer.appendChild(cell);
      }

      for (let w = 0; w < 7; w++) {
        const label = document.createElement('div');
        label.className = 'tpz-heatmap-label';
        label.textContent = weekDays[w];
        heatmapContainer.appendChild(label);

        for (let h = 0; h < 24; h++) {
          const cell = document.createElement('div');
          cell.className = 'tpz-heatmap-cell';

          const cellData = matrix[w] && matrix[w][h]
            ? matrix[w][h]
            : { clicks_tpz: 0, orders_tpz: 0 };

          const clicks = Number(cellData.clicks_tpz || 0);
          const orders = Number(cellData.orders_tpz || 0);

          const ratio = maxClicks > 0 ? clicks / maxClicks : 0;
          const alpha = ratio * 0.9;

          cell.style.backgroundColor = `rgba(37,99,235,${alpha})`;
          cell.title = `${weekDays[w]} h${h}: ${clicks} ${tpzI18n.clicks}, ${orders} ${tpzI18n.orders}`;

          heatmapContainer.appendChild(cell);
        }
      }
    }

        rangeButtons.forEach(btn => {
          btn.addEventListener('click', () => {
            const days = parseInt(btn.dataset.range, 10);
            if (!isNaN(days)) {
              setDefaultDates(days);
              setActiveRangeButton(btn);
              loadDashboard();
            }
          });
        });

        if (applyBtn) {
          applyBtn.addEventListener('click', () => {
            setActiveRangeButton(null);
            loadDashboard();
          });
        }


        function tpzScrollToPanel(target) {
          if (!target) return;
          window.requestAnimationFrame(function() {
            const nav = document.querySelector('.sidebar-menu.tpz-config-nav');
            const modeBar = document.querySelector('.tpz-persistent-mode-actions');
            const modeOffset = modeBar ? Math.ceil(modeBar.getBoundingClientRect().height + 18) : 20;
            const offset = nav ? Math.ceil(nav.getBoundingClientRect().height + modeOffset) : modeOffset;
            const top = target.getBoundingClientRect().top + window.pageYOffset - offset;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
          });
        }

        function showConfigSection(scrollToSection = false) {
          if (configSection) configSection.style.display = '';
          if (statsSection)  statsSection.classList.add('tpz-stats-hidden');

          document.body.classList.remove('tpz-view-stats');
          document.body.classList.add('tpz-view-config');

          configModeButtons.forEach(btn => btn.classList.add('tpz-mode-active'));
          statsModeButtons.forEach(btn => btn.classList.remove('tpz-mode-active'));
          if (tabConfig) tabConfig.classList.add('tpz-mode-active');
          if (tabStats)  tabStats.classList.remove('tpz-mode-active');

          if (scrollToSection) tpzScrollToPanel(configSection);
        }

        function showStatsSection(scrollToSection = false) {
          if (configSection) configSection.style.display = 'none';
          if (statsSection)  statsSection.classList.remove('tpz-stats-hidden');

          document.body.classList.add('tpz-view-stats');
          document.body.classList.remove('tpz-view-config');

          statsModeButtons.forEach(btn => btn.classList.add('tpz-mode-active'));
          configModeButtons.forEach(btn => btn.classList.remove('tpz-mode-active'));
          if (tabStats)  tabStats.classList.add('tpz-mode-active');
          if (tabConfig) tabConfig.classList.remove('tpz-mode-active');

          if (!statsLoadedOnce) {
            setDefaultDates(7);          // di default "Ultimo mese"
            statsLoadedOnce = true;
          }
          loadDashboard();
          if (scrollToSection) tpzScrollToPanel(statsSection);
        }

        document.addEventListener('DOMContentLoaded', () => {
          attachHoverGlow();
          showConfigSection();            // all'avvio mostra solo le configurazioni

          configModeButtons.forEach(function(btn) {
            btn.addEventListener('click', function() { showConfigSection(true); });
          });
          statsModeButtons.forEach(function(btn) {
            btn.addEventListener('click', function() { showStatsSection(true); });
          });
          if (!configModeButtons.length && tabConfig) {
            tabConfig.addEventListener('click', function() { showConfigSection(true); });
          }
          if (!statsModeButtons.length && tabStats) {
            tabStats.addEventListener('click', function() { showStatsSection(true); });
          }
        });
      })();
