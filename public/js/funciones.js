// =========================
// UI: Sidebar + Range filter
// =========================
(() => {
  const body = document.body;

  // ---- SIDEBAR (mobile off-canvas)
  const btnMenu = document.getElementById('btnMenu');
  const overlay = document.querySelector('.sidebar-overlay');

  const openSidebar = () => {
    body.classList.add('sidebar-open');
    if (btnMenu) btnMenu.setAttribute('aria-expanded', 'true');
    if (overlay) overlay.setAttribute('aria-hidden', 'false');
  };

  const closeSidebar = () => {
    body.classList.remove('sidebar-open');
    if (btnMenu) btnMenu.setAttribute('aria-expanded', 'false');
    if (overlay) overlay.setAttribute('aria-hidden', 'true');
  };

  const toggleSidebar = () => {
    if (body.classList.contains('sidebar-open')) closeSidebar();
    else openSidebar();
  };

  if (btnMenu) {
    btnMenu.addEventListener('click', (e) => {
      e.preventDefault();
      toggleSidebar();
    });
  }

  if (overlay) {
    overlay.addEventListener('click', closeSidebar);
  }

  // Si pasas a desktop, asegúrate de cerrar estados móviles
  const mq = window.matchMedia('(min-width: 992px)');
  mq.addEventListener('change', (e) => {
    if (e.matches) closeSidebar();
  });

  // ---- RANGE FILTER (dropdown)
  const rangeWrap = document.querySelector('[data-range-filter]');
  const rangeBtn = document.getElementById('rangeBtn');
  const rangeMenu = document.getElementById('rangeMenu');
  const rangeLabel = document.getElementById('rangeLabel');

  const openRangeMenu = () => {
    if (!rangeMenu || !rangeBtn) return;
    rangeMenu.hidden = false;
    rangeBtn.setAttribute('aria-expanded', 'true');
  };

  const closeRangeMenu = () => {
    if (!rangeMenu || !rangeBtn) return;
    rangeMenu.hidden = true;
    rangeBtn.setAttribute('aria-expanded', 'false');
  };

  const toggleRangeMenu = () => {
    if (!rangeMenu) return;
    if (rangeMenu.hidden) openRangeMenu();
    else closeRangeMenu();
  };

  if (rangeBtn) {
    rangeBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      toggleRangeMenu();
    });
  }

  if (rangeMenu) {
    rangeMenu.addEventListener('click', (e) => {
      const item = e.target.closest('.range-item');
      if (!item) return;

      // UI: label + active
      const txt = (item.textContent || '').trim();
      if (rangeLabel && txt) rangeLabel.textContent = txt;

      rangeMenu.querySelectorAll('.range-item').forEach(btn => {
        btn.classList.toggle('is-active', btn === item);
      });

      closeRangeMenu();
      window.__RANGE_SELECTED = item.dataset.range;
      window.dispatchEvent(new CustomEvent('range:change', { detail: { range: item.dataset.range } }));
    });


  }

  document.addEventListener('click', (e) => {
    if (!rangeWrap) return;
    if (rangeWrap.contains(e.target)) return;
    closeRangeMenu();
  });

  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeSidebar();
      closeRangeMenu();
    }
  });
})();

// =========================
// DASH CHARTS (Chart.js)
// Usa window.__PEDIDOS__
// =========================
(() => {
  if (!window.Chart || !Array.isArray(window.__PEDIDOS__)) return;

  const pedidos = window.__PEDIDOS__;

  // -------- Helpers: fechas
  const pad2 = (n) => String(n).padStart(2, '0');

  const parseDateFlexible = (p) => {
    const raw =
      p.fecha ||
      p.fecha_pedido ||
      p.created_at ||
      p.fecha_creacion ||
      p.fecha_registro ||
      p.updated_at;

    if (!raw) return null;

    // Timestamp numérico
    if (typeof raw === 'number') {
      const d = new Date(raw);
      return isNaN(d.getTime()) ? null : d;
    }

    if (typeof raw !== 'string') return null;

    // "YYYY-MM-DD" o "YYYY-MM-DD HH:mm:ss"
    if (/^\d{4}-\d{2}-\d{2}/.test(raw)) {
      const iso = raw.includes(' ') ? raw.replace(' ', 'T') : raw;
      const d = new Date(iso);
      return isNaN(d.getTime()) ? null : d;
    }

    // "DD/MM/YYYY" o "DD/MM/YYYY HH:mm"
    if (/^\d{2}\/\d{2}\/\d{4}/.test(raw)) {
      const [datePart, timePart] = raw.split(' ');
      const [dd, mm, yyyy] = datePart.split('/').map(Number);
      const hh = timePart ? Number(timePart.split(':')[0]) : 0;
      const min = timePart ? Number(timePart.split(':')[1]) : 0;
      const d = new Date(yyyy, mm - 1, dd, hh, min, 0);
      return isNaN(d.getTime()) ? null : d;
    }

    // Fallback
    const d = new Date(raw);
    return isNaN(d.getTime()) ? null : d;
  };

  const startOfDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate());
  const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
  const formatDayLabel = (d) => `${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}`;
  const keyDay = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;

  // -------- Helpers: ventas
  const calcVenta = (p) => {
    const cantidad = Math.max(1, Number(p.cantidad_total ?? 1) || 1);
    const precioTotal = Number(p.precio_total);
    if (Number.isFinite(precioTotal)) return precioTotal;

    const precioUnit = Number(p.precio_venta);
    if (Number.isFinite(precioUnit)) return precioUnit * cantidad;

    return 0;
  };


  // =========================
  // KPI: Stats cards por rango
  // =========================
  const fmtInt = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 });
  const fmtMoney = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 });

  const calcUtilidad = (p) => {
    const cantidad = Math.max(1, Number(p.cantidad_total ?? 1) || 1);

    // Venta total (igual que tus cards)
    const precioTotal = Number(p.precio_total);
    const precioUnit = Number(p.precio_venta);
    const venta = Number.isFinite(precioTotal)
      ? precioTotal
      : (Number.isFinite(precioUnit) ? (precioUnit * cantidad) : 0);

    // Costo proveedor
    const provUnit = Number(p.precio_proveedor);
    const costoProv = Number.isFinite(provUnit) ? (provUnit * cantidad) : 0;

    // Envío (misma lógica que tu PHP)
    const envioA = Number(p.costo_envio);
    const envioB = Number(p.producto_costo_envio);
    const costoEnvio = Number.isFinite(envioA) ? envioA : (Number.isFinite(envioB) ? envioB : 0);

    const utilidad = venta - (costoProv + costoEnvio);
    return Number.isFinite(utilidad) ? utilidad : 0;
  };

  const updateKpisByRange = ({ start, end }) => {
    const elPedidos = document.getElementById('kpiPedidos');
    const elNuevos = document.getElementById('kpiNuevos');
    const elVentas = document.getElementById('kpiVentas');
    const elUtilidad = document.getElementById('kpiUtilidad');

    if (!elPedidos || !elNuevos || !elVentas || !elUtilidad) return;

    const startTs = start?.getTime?.() ?? null;
    const endTs = end?.getTime?.() ?? null;
    if (!startTs || !endTs) return;

    let pedidosCount = 0;
    let nuevosCount = 0;
    let ventasSum = 0;
    let utilidadSum = 0;

    pedidos.forEach((p) => {
      const d = parseDateFlexible(p); // sin fallback
      if (!d) return;

      const ts = d.getTime();
      if (ts < startTs || ts >= endTs) return;

      pedidosCount += 1;

      const estado = String(p.estado || 'nuevo').toLowerCase().trim();
      if (estado === 'nuevo') nuevosCount += 1;

      // ✅ Cancelado NO cuenta para dinero
      if (estado !== 'cancelado') {
        ventasSum += calcVenta(p);
        utilidadSum += calcUtilidad(p);
      }
    });

    elPedidos.textContent = fmtInt.format(pedidosCount);
    elNuevos.textContent = fmtInt.format(nuevosCount);
    elVentas.textContent = '$' + fmtMoney.format(ventasSum);
    elUtilidad.textContent = '$' + fmtMoney.format(utilidadSum);
  };

  // -------- Rango (mobile-first)
  const getRangeWindow = (range) => {
    const now = new Date();
    const today = startOfDay(now);

    if (range === 'today') {
      return { start: today, end: addDays(today, 1), mode: 'day' };
    }
    if (range === 'yesterday') {
      const y = addDays(today, -1);
      return { start: y, end: today, mode: 'day' };
    }
    if (range === 'week') {
      const s = addDays(today, -6); // 7 días incl.
      return { start: s, end: addDays(today, 1), mode: 'days' };
    }
    if (range === 'all') {
      // "Desde siempre": arranca en el pedido más antiguo que tengamos cargado
      // (así el filtro de la tabla no oculta nada y los charts no generan
      // miles de días vacíos).
      let minTs = today.getTime();
      pedidos.forEach((p) => {
        const d = parseDateFlexible(p);
        if (d && d.getTime() < minTs) minTs = d.getTime();
      });
      const s = startOfDay(new Date(minTs));
      return { start: s, end: addDays(today, 1), mode: 'days' };
    }
    if (range === 'custom') {
      const c = window.__RANGE_CUSTOM__;
      if (c && c.desde && c.hasta) {
        const s = startOfDay(new Date(c.desde + 'T00:00:00'));
        const e = addDays(startOfDay(new Date(c.hasta + 'T00:00:00')), 1);
        return { start: s, end: e, mode: 'days' };
      }
    }
    // month (default): últimos 30 días
    const s30 = addDays(today, -29);
    return { start: s30, end: addDays(today, 1), mode: 'days' };
  };

  // -------- Data builders
  const buildDailySeries = ({ start, end }, lista = pedidos) => {
    const labels = [];
    const counts = [];
    const ventas = [];

    const mapCount = new Map();
    const mapVenta = new Map();

    // Pre-buckets
    for (let d = new Date(start); d < end; d = addDays(d, 1)) {
      const k = keyDay(d);
      mapCount.set(k, 0);
      mapVenta.set(k, 0);
      labels.push(formatDayLabel(d));
    }

    // Fill
    lista.forEach((p) => {
      const d = parseDateFlexible(p) || new Date(); // fallback
      if (d < start || d >= end) return;

      const kd = keyDay(d);
      mapCount.set(kd, (mapCount.get(kd) || 0) + 1);
      const estado = String(p.estado || 'nuevo').toLowerCase().trim();
      if (estado !== 'cancelado') {
        mapVenta.set(kd, (mapVenta.get(kd) || 0) + calcVenta(p));
      }
    });

    // Output aligned to labels
    for (let d = new Date(start); d < end; d = addDays(d, 1)) {
      const k = keyDay(d);
      counts.push(mapCount.get(k) || 0);
      ventas.push(mapVenta.get(k) || 0);
    }

    return { labels, counts, ventas };
  };

  const buildEstados = ({ start, end }) => {
    const estados = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'cancelado'];
    const map = new Map(estados.map(e => [e, 0]));

    pedidos.forEach((p) => {
      const d = parseDateFlexible(p) || new Date();
      if (d < start || d >= end) return;
      const e = String(p.estado || 'nuevo').toLowerCase();
      if (!map.has(e)) map.set(e, 0);
      map.set(e, map.get(e) + 1);
    });

    return {
      labels: Array.from(map.keys()).map(e => e.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase())),
      values: Array.from(map.values()),
    };
  };

  // -------- Chart instances
  const elPedidos = document.getElementById('chartPedidos14');
  const elVentas = document.getElementById('chartVentas14');
  const elEstados = document.getElementById('chartEstados');

  if (!elPedidos || !elVentas || !elEstados) return;

  const chartBaseOpts = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: { intersect: false } },
    interaction: { mode: 'index', intersect: false },
    scales: {
      x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
      y: { grid: { color: 'rgba(19,32,26,.08)' }, ticks: { precision: 0 } },
    }
  };

  const moneyTicks = (value) => {
    const n = Number(value) || 0;
    if (n >= 1e6) return `${Math.round(n / 1e5) / 10}M`; // 1,2M y no "1M" repetido en el eje
    if (n >= 1e3) return `${Math.round(n / 1e3)}k`;
    return String(Math.round(n));
  };

  let chartPedidos, chartVentas, chartEstados;

  // =========================
  // Pedidos Recientes: filtrar cards por rango
  // =========================
  const cardsContainer = document.getElementById('contenedorPedidos');
  const orderCards = cardsContainer ? Array.from(cardsContainer.querySelectorAll('.order-card')) : [];

  // Mensaje "vacío" (solo si existe el contenedor)
  let cardsEmptyEl = null;
  if (cardsContainer) {
    cardsEmptyEl = cardsContainer.querySelector('.cards-empty');
    if (!cardsEmptyEl) {
      cardsEmptyEl = document.createElement('div');
      cardsEmptyEl.className = 'cards-empty';
      cardsEmptyEl.style.display = 'none';
      cardsEmptyEl.style.padding = '10px 6px';
      cardsEmptyEl.style.opacity = '0.85';
      cardsEmptyEl.textContent = 'No hay pedidos en este rango.';
      cardsContainer.appendChild(cardsEmptyEl);
    }
  }

  // Index id -> timestamp (una sola vez)
  const idToTs = new Map();
  pedidos.forEach((p) => {
    const id = String(p.id ?? p.ID ?? p.pedido_id ?? '');
    const d = parseDateFlexible(p); // OJO: aquí NO usamos fallback new Date()
    if (id && d) idToTs.set(id, d.getTime());
  });

  const updateCardsEmptyState = () => {
    if (!cardsContainer || !cardsEmptyEl) return;

    // Visible si NO está oculto por rango (y si tienes otros filtros, también contarán)
    const visibleCount = orderCards.filter((c) => {
      // Si tienes otro filtro por búsqueda, este conteo igual respeta su clase si también oculta por CSS
      return !c.classList.contains('is-hidden-by-range') && c.offsetParent !== null;
    }).length;

    cardsEmptyEl.style.display = visibleCount === 0 ? '' : 'none';
  };

  const filterCardsByRange = ({ start, end }) => {
    if (!cardsContainer || !orderCards.length) return;

    const startTs = start?.getTime?.() ?? null;
    const endTs = end?.getTime?.() ?? null;

    // Si no hay rango válido, no ocultamos nada
    if (!startTs || !endTs) {
      orderCards.forEach((c) => c.classList.remove('is-hidden-by-range'));
      updateCardsEmptyState();
      return;
    }

    orderCards.forEach((card) => {
      const id = String(card.getAttribute('data-pedido-id') || '');
      const ts = idToTs.get(id);

      // Si no hay fecha parseable, por defecto LO DEJAMOS VISIBLE
      // (si prefieres ocultarlo para evitar falsos positivos, cambia a "true")
      const hideWhenNoDate = false;

      if (!ts) {
        card.classList.toggle('is-hidden-by-range', hideWhenNoDate);
        return;
      }

      const ok = ts >= startTs && ts < endTs;
      card.classList.toggle('is-hidden-by-range', !ok);
    });

    updateCardsEmptyState();
  };

  const renderAll = (range = 'month') => {
    const w = getRangeWindow(range);

    // Exponer timestamps para el filtro de DataTable
    window.__RANGE_START_TS = w.start ? w.start.getTime() : null;
    window.__RANGE_END_TS   = w.end   ? w.end.getTime()   : null;

    // KPIs por rango
    updateKpisByRange(w);

    filterCardsByRange(w);

    // Embudo de conversión
    if (typeof renderFunnel === 'function') renderFunnel(w);

    // Los dos gráficos de líneas son siempre de los últimos 30 días, sea cual sea el período de la tabla
    const { labels, counts, ventas } = buildDailySeries(getRangeWindow('month'), window.__PEDIDOS30__ || pedidos);
    const est = buildEstados(w);

    // Pedidos (línea)
    if (chartPedidos) chartPedidos.destroy();
    chartPedidos = new Chart(elPedidos, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          data: counts,
          borderColor: '#17855F',
          backgroundColor: 'rgba(23,133,95,.12)',
          fill: true,
          tension: .35,
          pointRadius: 2,
          pointHoverRadius: 4,
          borderWidth: 2,
        }]
      },
      options: chartBaseOpts
    });

    // Ventas (línea)
    if (chartVentas) chartVentas.destroy();
    chartVentas = new Chart(elVentas, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          data: ventas,
          borderColor: '#17855F',
          backgroundColor: 'rgba(23,133,95,.12)',
          fill: true,
          tension: .35,
          pointRadius: 2,
          pointHoverRadius: 4,
          borderWidth: 2,
        }]
      },
      options: {
        ...chartBaseOpts,
        scales: {
          ...chartBaseOpts.scales,
          y: {
            ...chartBaseOpts.scales.y,
            ticks: { callback: moneyTicks }
          }
        }
      }
    });

    // Estados (doughnut)
    if (chartEstados) chartEstados.destroy();
    chartEstados = new Chart(elEstados, {
      type: 'doughnut',
      data: {
        labels: est.labels,
        datasets: [{
          data: est.values,
          backgroundColor: [
            '#6A4CE2',  // nuevo
            '#D99200',  // contactado
            '#17A39A',  // confirmado
            '#2B7FD1',  // enviado
            '#E8743A',  // en_oficina
            '#17855F',  // entregado
            '#D64545',  // cancelado
          ],
          borderColor: '#FFFFFF',
          borderWidth: 2,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } } }
      }
    });

    // Redibujar DataTable con los nuevos filtros de fecha
    if (window.__dtTable) {
      window.__dtTable.draw();
      if (typeof actualizarLabelEstado === 'function') actualizarLabelEstado();
    }
  };

  // -------- Embudo de conversión
  const renderFunnel = ({ start, end }) => {
    const funnelEl = document.getElementById('funnelBars');
    if (!funnelEl) return;

    const counts = { nuevo: 0, contactado: 0, confirmado: 0, enviado: 0, entregado: 0, cancelado: 0 };
    pedidos.forEach((p) => {
      const d = parseDateFlexible(p);
      if (!d || d < start || d >= end) return;
      const e = String(p.estado || 'nuevo').toLowerCase();
      if (e in counts) counts[e]++;
    });

    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    if (total === 0) {
      funnelEl.innerHTML = '<p style="color:var(--muted);text-align:center;font-size:13px;padding:8px 0;">Sin pedidos en este período.</p>';
      return;
    }

    const steps = [
      { key: 'nuevo',      label: 'Nuevo',      cls: 'f-nuevo' },
      { key: 'contactado', label: 'Contactado', cls: 'f-contactado' },
      { key: 'confirmado', label: 'Confirmado', cls: 'f-confirmado' },
      { key: 'enviado',    label: 'Enviado',    cls: 'f-enviado' },
      { key: 'entregado',  label: 'Entregado',  cls: 'f-entregado' },
      { key: 'cancelado',  label: 'Cancelado',  cls: 'f-cancelado' },
    ];

    funnelEl.innerHTML = steps.map((s) => {
      const count = counts[s.key] || 0;
      const pct = Math.round(count / total * 100);
      return `
        <div class="funnel-row">
          <span class="funnel-label">${s.label}</span>
          <div class="funnel-bar-track">
            <div class="funnel-bar-fill ${s.cls}" style="width:${pct}%"></div>
          </div>
          <span class="funnel-pct">${pct}%</span>
          <span class="funnel-count">${count}</span>
        </div>`;
    }).join('');
  };

  // Render inicial
  const _initRange = window.__RANGE_INIT__ || 'month';
  renderAll(_initRange);
  window.__RANGE_SELECTED = _initRange;

  // Escucha cambios del rango (lo emite tu UI del dropdown)
  window.addEventListener('range:change', (e) => {
    const range = e?.detail?.range || 'month';
    renderAll(range);
  });
})();

// =========================
// PEDIDOS: Search + Modal detalle
// =========================
(() => {
  // -------- Search filter
  const input = document.getElementById('searchPedidos');
  const container = document.getElementById('contenedorPedidos');

  if (input && container) {
    const cards = Array.from(container.querySelectorAll('.order-card'));

    // Normaliza: minúsculas + sin acentos
    const normalize = (s) =>
      (s || '')
        .toString()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

    // Cache de texto por tarjeta (mejor performance)
    const cache = new Map();
    cards.forEach((card) => {
      cache.set(card, normalize(card.textContent));
    });

    // Mensaje vacío (para cuando no haya matches)
    const empty = document.createElement('div');
    empty.className = 'cards-empty';
    empty.textContent = 'No se encontraron pedidos con ese criterio.';
    empty.style.display = 'none';
    container.appendChild(empty);

    let t = null;
    const applyFilter = () => {
      const q = normalize(input.value.trim());
      let visibleCount = 0;

      cards.forEach((card) => {
        const hay = !q || cache.get(card).includes(q);
        card.classList.toggle('is-hidden-by-search', !hay); if (hay) visibleCount++;
      });

      empty.style.display = visibleCount === 0 ? '' : 'none';
    };

    input.addEventListener('input', () => {
      clearTimeout(t);
      t = setTimeout(applyFilter, 90); // debounce corto (mobile-friendly)
    });

    // Si quieres que al cargar ya esté “limpio”
    applyFilter();
  }

  // -------- Copy-to-clipboard (event delegation, funciona con HTML inyectado)
  document.addEventListener('click', e => {
    const btn = e.target.closest('.js-copy');
    if (!btn) return;
    const text = btn.dataset.copy;
    if (!text) return;
    navigator.clipboard.writeText(text).then(() => {
      const icon = btn.querySelector('i');
      // Cada botón recupera su propio icono; guardarlo una sola vez aguanta el doble clic
      if (icon && !icon.dataset.antes) icon.dataset.antes = icon.className;
      if (icon) icon.className = 'fas fa-check';
      btn.style.background = 'var(--green-dark)';
      btn.style.color = '#fff';
      setTimeout(() => {
        if (icon) icon.className = icon.dataset.antes;
        btn.style.background = '';
        btn.style.color = '';
      }, 1400);
    });
  });

  // -------- Custom select para .js-estado-form
  const ESTADO_LABELS = {
    nuevo: 'Nuevo', contactado: 'Contactado', confirmado: 'Confirmado',
    enviado: 'Enviado', en_oficina: 'En oficina', entregado: 'Entregado', cancelado: 'Cancelado',
  };

  window.initModalWidgets = function initModalWidgets(container) {
    container.querySelectorAll('.js-estado-form select.form-select-sm, .dt-status-form select.form-select-sm').forEach(sel => {
      if (sel.dataset.cselInit) return;
      sel.dataset.cselInit = '1';

      const wrap = document.createElement('div');
      wrap.className = 'csel';

      const cselId = 'csel-' + Math.random().toString(36).slice(2, 9);

      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'csel__trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.setAttribute('aria-controls', cselId);

      const panel = document.createElement('div');
      panel.className = 'csel__panel';
      panel.id = cselId;
      panel.setAttribute('role', 'listbox');

      const nombreBase = sel.getAttribute('aria-label') || 'Estado del pedido';
      const renderTrigger = val => {
        const lbl = ESTADO_LABELS[val] || val;
        trigger.setAttribute('aria-label', `${nombreBase}: ${lbl}`);
        trigger.innerHTML = `<span class="csel__badge csel__badge--${val}"><span class="csel__dot csel__dot--${val}"></span>${lbl}</span><i class="fas fa-chevron-down csel__chev"></i>`;
      };

      Array.from(sel.options).forEach(opt => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'csel__opt' + (opt.selected ? ' is-selected' : '');
        item.setAttribute('role', 'option');
        item.dataset.valor = opt.value;
        item.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
        item.innerHTML = `<span class="csel__dot csel__dot--${opt.value}"></span>${ESTADO_LABELS[opt.value] || opt.text}`;
        item.addEventListener('click', () => {
          sel.value = opt.value;
          cerrar(true);
          pintar();
          // El <select> nativo está oculto: hay que disparar el evento a mano
          // para que cualquier listener de la página se entere (y pueda deshacer la elección).
          sel.dispatchEvent(new Event('change', { bubbles: true }));
        });
        panel.appendChild(item);
      });

      const opciones = () => Array.from(panel.querySelectorAll('.csel__opt'));

      // Botón y opción marcada según lo que tenga el <select>
      function pintar() {
        renderTrigger(sel.value);
        opciones().forEach(b => {
          const esta = b.dataset.valor === sel.value;
          b.classList.toggle('is-selected', esta);
          b.setAttribute('aria-selected', esta ? 'true' : 'false');
        });
      }
      sel.addEventListener('csel:pintar', pintar);

      // En una tabla la lista se recortaba contra el borde: se abre en la capa superior
      const flotante = !!sel.closest('.dt-table-wrap') && typeof panel.showPopover === 'function';
      if (flotante) panel.popover = 'manual';
      function colocar() {
        const r = trigger.getBoundingClientRect();
        const alto = panel.offsetHeight;
        const arriba = r.bottom + 6 + alto > window.innerHeight && r.top - 6 - alto > 0;
        panel.style.top = (arriba ? r.top - 6 - alto : r.bottom + 6) + 'px';
        panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - panel.offsetWidth - 8)) + 'px';
      }

      function abrir() {
        wrap.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        if (flotante) {
          panel.showPopover();
          colocar();
          window.addEventListener('scroll', colocar, true);
          window.addEventListener('resize', colocar);
        }
        const activa = panel.querySelector('.csel__opt.is-selected') || opciones()[0];
        if (activa) activa.focus();
      }

      function cerrar(devolverFoco) {
        if (!wrap.classList.contains('is-open')) return;
        wrap.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
        if (flotante) {
          if (panel.matches(':popover-open')) panel.hidePopover();
          window.removeEventListener('scroll', colocar, true);
          window.removeEventListener('resize', colocar);
        }
        if (devolverFoco) trigger.focus();
      }

      function moverFoco(paso) {
        const items = opciones();
        if (!items.length) return;
        const i = items.indexOf(document.activeElement);
        const siguiente = i < 0 ? 0 : (i + paso + items.length) % items.length;
        items[siguiente].focus();
      }

      renderTrigger(sel.value);

      trigger.addEventListener('click', e => {
        e.stopPropagation();
        wrap.classList.contains('is-open') ? cerrar(false) : abrir();
      });

      trigger.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          abrir();
        }
      });

      wrap.addEventListener('keydown', e => {
        if (!wrap.classList.contains('is-open')) return;
        if (e.key === 'Escape') {
          e.preventDefault();
          e.stopPropagation(); // no cerrar también el modal que lo contiene
          cerrar(true);
        } else if (e.key === 'ArrowDown') {
          e.preventDefault();
          moverFoco(1);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          moverFoco(-1);
        } else if (e.key === 'Home') {
          e.preventDefault();
          opciones()[0]?.focus();
        } else if (e.key === 'End') {
          e.preventDefault();
          opciones().slice(-1)[0]?.focus();
        } else if (e.key === 'Tab') {
          cerrar(false);
        }
      });

      document.addEventListener('click', () => cerrar(false));

      sel.style.display = 'none';
      wrap.appendChild(trigger);
      wrap.appendChild(panel);
      sel.parentNode.insertBefore(wrap, sel);
    });
  }

  window.sincronizarFilaPedido = function sincronizarFilaPedido(fila, estado) {
    if (!fila || !estado) return;
    const texto = ESTADO_LABELS[estado] || estado;
    fila.dataset.estado = estado; // lo lee el filtro por estado
    const sel = fila.querySelector('select[name="estado"]');
    if (sel) {
      sel.value = estado;
      sel.dispatchEvent(new CustomEvent('csel:pintar'));
      sel.closest('td')?.setAttribute('data-search', texto);
    }
    const wa = fila.querySelector('.js-wa-open');
    if (wa) wa.dataset.estado = estado; // de aquí sale la plantilla de WhatsApp
    const tag = fila.querySelector('.status-tag');
    if (tag) {
      tag.textContent = texto;
      tag.className = `status-tag status-${estado}`;
    }
    const tabla = window.__dtTable;
    // Una fila que el filtro sacó de la vista ya no está en el documento, pero la tabla la conserva
    if (!tabla || (fila.isConnected && !fila.closest('#tablaPedidos'))) return;
    tabla.row(fila).invalidate('dom');
    if (document.querySelector('#stateFilterContent .state-chip.is-active:not([data-estado=""])')) {
      tabla.draw(false);
      if (typeof window.actualizarLabelEstado === 'function') window.actualizarLabelEstado();
    }
  };

  // Init selects de la tabla en carga inicial
  initModalWidgets(document);

  // -------- Modal detalle (abre con .js-ver-detalle)
  const modalOverlay = document.getElementById('pedidoModal');
  const modalClose = document.getElementById('pedidoModalClose');
  const modalBody = document.getElementById('pedidoModalBody');

  if (!modalOverlay || !modalBody) return;

  // ===== Helpers Prev/Next =====
  const getCards = () => {
    const scope = container || document;
    return Array.from(scope.querySelectorAll('[data-pedido-id]'));
  };

  const getVisibleIds = () => {
    return getCards()
      .filter(c => getComputedStyle(c).display !== 'none')
      .map(c => String(c.dataset.pedidoId || ''))
      .filter(Boolean);
  };

  const getCurrentId = () => {
    const wrap = modalBody.querySelector('.pedido-modal-wrap');
    return wrap?.dataset?.pedidoId ? String(wrap.dataset.pedidoId) : '';
  };

  const buildPartialUrl = (href) => {
    let url = href || '';
    try {
      const u = new URL(url, window.location.origin);
      u.searchParams.set('partial', '1');
      return u.toString();
    } catch {
      return url + (url.includes('?') ? '&' : '?') + 'partial=1';
    }
  };

  const getHrefForId = (id) => {
    const row = getCards().find(c => String(c.dataset.pedidoId) === String(id));
    const a = row ? row.querySelector('a.js-ver-detalle') : null;
    return a?.getAttribute('href') || `${window.BASE_URL || ''}/AdminPedidos/detalle?id=${encodeURIComponent(id)}`;
  };

  const updatePager = () => {
    if (!modalOverlay.classList.contains('is-open')) return;

    const ids = getVisibleIds();
    const currentId = getCurrentId();
    const idx = ids.indexOf(currentId);

    const pager = modalBody.querySelector('.js-pedido-pager');
    const btnPrev = modalBody.querySelector('.js-prev-pedido');
    const btnNext = modalBody.querySelector('.js-next-pedido');

    if (pager) pager.textContent = (idx >= 0) ? `${idx + 1} / ${ids.length}` : '';

    if (btnPrev) btnPrev.disabled = (idx <= 0);
    if (btnNext) btnNext.disabled = (idx < 0 || idx >= ids.length - 1);
  };

  const LOADING_HTML = `
  <div class="modal-loading">
    <div class="modal-spinner"></div>
    <p>Cargando detalle...</p>
  </div>
  `;

  const sleep = (ms) => new Promise(r => setTimeout(r, ms));

  const loadPedidoById = async (id) => {
    // helper: reset scroll del contenedor correcto
    const resetScroll = () => {
      const scroller = modalBody.querySelector('.pedido-modal-scroll');
      if (scroller) scroller.scrollTop = 0;
      else modalBody.scrollTop = 0; // fallback
    };

    // 1) fade out contenido actual
    modalBody.classList.add('is-switching');
    await sleep(120);

    // 2) mostrar loader y fade in
    modalBody.innerHTML = LOADING_HTML;
    modalBody.classList.remove('is-switching');
    await sleep(80);

    // 3) fetch partial
    const href = getHrefForId(id);
    const url = buildPartialUrl(href);

    const res = await fetch(url, {
      method: 'GET',
      headers: { 'X-Requested-With': 'fetch' }
    });

    if (!res.ok) throw new Error(`HTTP ${res.status}`);

    const html = await res.text();

    // 4) fade out loader
    modalBody.classList.add('is-switching');
    await sleep(120);

    // 5) insertar html y fade in
    modalBody.innerHTML = html;
    initModalWidgets(modalBody);
    const scroller = modalBody.querySelector('.pedido-modal-scroll');
    if (scroller) scroller.scrollTop = 0;
    modalBody.classList.remove('is-switching');

    // ✅ 5.1) reset scroll al top del contenido (debajo del header fijo)
    resetScroll();

    // 6) pager actualizado
    updatePager();
  };
  const trampaFoco = window.crearTrampaFoco ? window.crearTrampaFoco(modalOverlay) : null;

  // Celular: el botón «atrás» cierra el pedido en vez de sacar de la pantalla. Al abrir se deja una entrada en
  // el historial; si se cierra de otra forma, esa entrada se quita (y su popstate no debe hacer nada más).
  let enHistorial = false, quitandoEntrada = false;
  const dejarEntrada = () => {
    if (enHistorial || quitandoEntrada || !window.matchMedia('(max-width: 991px)').matches) return;
    try { history.pushState({ pedidoAbierto: true }, ''); enHistorial = true; } catch { /* sin historial */ }
  };
  // En captura: este «atrás» es solo del pedido, no del filtro de fechas ni de las otras hojas
  window.addEventListener('popstate', (e) => {
    if (quitandoEntrada) {
      quitandoEntrada = false;
      e.stopImmediatePropagation();
      if (modalOverlay.classList.contains('is-open')) dejarEntrada(); // se volvió a abrir muy rápido
      return;
    }
    if (!enHistorial) return;
    enHistorial = false;
    e.stopImmediatePropagation();
    const mensaje = document.querySelector('.wa-picker-overlay .wa-picker-close');
    if (mensaje) { mensaje.click(); dejarEntrada(); return; } // primero se cierra el mensaje de WhatsApp
    closeModal();
  }, true);

  const openModal = () => {
    if (!modalOverlay.classList.contains('is-open')) dejarEntrada();
    modalOverlay.classList.add('is-open');
    modalOverlay.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    if (trampaFoco) trampaFoco.activar(modalClose);
  };

  const closeModal = () => {
    if (enHistorial) {
      enHistorial = false;
      if (history.state?.pedidoAbierto) { quitandoEntrada = true; history.back(); }
    }
    modalOverlay.classList.remove('is-open');
    modalOverlay.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
    if (trampaFoco) trampaFoco.desactivar();
    // Deja el «cargando» listo para la próxima, cuando ya terminó de bajar (si no, se vería vaciarse)
    setTimeout(() => {
      if (!modalOverlay.classList.contains('is-open')) modalBody.innerHTML = LOADING_HTML;
    }, 300);
  };

  // -------- Celular: barra de arriba. Dice el número del pedido y, al bajar, el nombre del cliente
  const barra = document.getElementById('pedidoModalBarra');
  const barraTxt = document.getElementById('pedidoModalBarraTxt');
  if (barra && barraTxt) {
    const ponerBarra = () => {
      const nombre = modalBody.querySelector('.pd-nombre');
      const paso = !!nombre && nombre.getBoundingClientRect().bottom < barra.getBoundingClientRect().bottom;
      const texto = (paso ? nombre : modalBody.querySelector('.pd-meta'))?.textContent.trim() || '';
      if (barraTxt.textContent !== texto) barraTxt.textContent = texto;
      barra.classList.toggle('is-bajando', paso);
    };
    modalBody.addEventListener('scroll', ponerBarra, { passive: true });
    new MutationObserver(ponerBarra).observe(modalBody, { childList: true });

    // Arrastrar la barra hacia abajo cierra; si se suelta antes, vuelve a su sitio
    const tarjeta = barra.closest('.modal-card');
    let y0 = null, t0 = 0, baja = 0;
    barra.addEventListener('pointerdown', (e) => {
      if (e.target.closest('button') || !window.matchMedia('(max-width: 599px)').matches) return;
      y0 = e.clientY; t0 = e.timeStamp; baja = 0;
      barra.setPointerCapture(e.pointerId);
      tarjeta.style.transition = 'none';
    });
    barra.addEventListener('pointermove', (e) => {
      if (y0 === null) return;
      baja = Math.max(0, e.clientY - y0);
      tarjeta.style.transform = `translateY(${baja}px)`;
    });
    const soltar = (e) => {
      if (y0 === null) return;
      const rapido = baja > 40 && baja / Math.max(1, e.timeStamp - t0) > 0.6;
      y0 = null;
      tarjeta.style.transition = '';
      tarjeta.style.transform = ''; // sigue desde donde está: hacia abajo si cierra, hacia arriba si no
      if (e.type === 'pointerup' && (baja > 120 || rapido)) closeModal();
    };
    barra.addEventListener('pointerup', soltar);
    barra.addEventListener('pointercancel', soltar);
  }

  // Cierra por botón
  if (modalClose) modalClose.addEventListener('click', closeModal);

  // Cierra por click fuera de la tarjeta
  modalOverlay.addEventListener('click', (e) => {
    const card = e.target.closest('.modal-card');
    if (!card) closeModal();
  });

  // ESC
  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modalOverlay.classList.contains('is-open')) {
      closeModal();
    }
  });

  // Intercepta click en "Detalles"
  document.addEventListener('click', async (e) => {
    const a = e.target.closest('a.js-ver-detalle');
    if (!a) return;

    // Deja fallback natural: si falta data-id, abre normal
    const id = a.dataset.id || null;
    if (!id) return;

    e.preventDefault();

    // Construye URL con partial=1
    let url = a.getAttribute('href') || '';
    try {
      const u = new URL(url, window.location.origin);
      u.searchParams.set('partial', '1');
      url = u.toString();
    } catch {
      // Fallback si no parsea: agrega partial manual
      url += (url.includes('?') ? '&' : '?') + 'partial=1';
    }

    openModal();

    try {
      const res = await fetch(url, {
        method: 'GET',
        headers: { 'X-Requested-With': 'fetch' }
      });

      if (!res.ok) throw new Error(`HTTP ${res.status}`);

      const html = await res.text();
      modalBody.innerHTML = html;
      initModalWidgets(modalBody);
      updatePager();
      const scroller = modalBody.querySelector('.pedido-modal-scroll');
      if (scroller) scroller.scrollTop = 0;
    } catch (err) {
      modalBody.innerHTML = `
        <div class="modal-loading">
          <p>No se pudo cargar el detalle en el modal.</p>
          <p style="margin:0;color:rgba(42,47,95,.7);font-size:12px;">
            Puedes abrirlo en otra pestaña.
          </p>
          <p style="margin-top:10px;">
            <a href="${a.getAttribute('href')}" target="_blank" rel="noopener"
              style="display:inline-flex;align-items:center;gap:8px;padding:10px 12px;border-radius:12px;
                     border:1px solid rgba(93,104,255,.22);background:rgba(93,104,255,.12);
                     text-decoration:none;font-weight:750;color:rgba(42,47,95,.95);">
              Abrir detalle
            </a>
          </p>
        </div>
      `;
    }
  });

  // ===== Click Prev/Next dentro del modal =====
  document.addEventListener('click', async (e) => {
    if (!modalOverlay.classList.contains('is-open')) return;

    const prev = e.target.closest('.js-prev-pedido');
    const next = e.target.closest('.js-next-pedido');
    if (!prev && !next) return;

    e.preventDefault();

    const ids = getVisibleIds();
    const currentId = getCurrentId();
    const idx = ids.indexOf(currentId);
    if (idx < 0) return;

    const targetIdx = prev ? (idx - 1) : (idx + 1);
    if (targetIdx < 0 || targetIdx >= ids.length) return;

    try {
      await loadPedidoById(ids[targetIdx]);
    } catch (err) {
      // fallback: abre detalle normal del target
      const href = getHrefForId(ids[targetIdx]);
      window.open(href, '_blank', 'noopener');
    }
  });



  // ===== Guardar Estado (AJAX) desde el modal + Sync en la lista =====
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('form.js-estado-form');
    if (!form) return;
    if (!modalOverlay.classList.contains('is-open')) return;

    e.preventDefault();

    const currentId = getCurrentId();
    if (!currentId) {
      // fallback duro si algo raro pasa
      form.submit();
      return;
    }

    const fd = new FormData(form);

    // asegura ajax=1
    if (!fd.has('ajax')) fd.append('ajax', '1');

    // estado seleccionado
    const estadoSel = (fd.get('estado') || '').toString().toLowerCase().trim();

    // UI optimista en el modal
    const modalTag = modalBody.querySelector('.js-modal-status');
    if (modalTag) {
      modalTag.textContent = ESTADO_LABELS[estadoSel] || estadoSel;
      modalTag.className = `status-tag status-${estadoSel} js-modal-status`;
    }

    // deshabilita botón guardar mientras envía
    const btn = form.querySelector('button[type="submit"]');
    // innerHTML, no textContent: el botón puede ser solo un ícono (✓) y textContent lo perdía
    // — al terminar quedaba la palabra "Guardar" saliéndose del círculo.
    const oldBtnHtml = btn ? btn.innerHTML : '';
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i><span class="btn-save-status__txt">Guardando…</span>';
    }

    try {
      const res = await fetch(form.action, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'fetch' }
      });

      if (!res.ok) throw new Error(`HTTP ${res.status}`);

      // Intentar leer JSON (si el backend lo retorna). Si no, igual seguimos.
      let json = null;
      try { json = await res.clone().json(); } catch { }

      const estadoFinal = (json?.estado || estadoSel || '').toString().toLowerCase().trim();

      // 1) Modal tag final
      if (modalTag) {
        modalTag.textContent = ESTADO_LABELS[estadoFinal] || estadoFinal;
        modalTag.className = `status-tag status-${estadoFinal} js-modal-status`;
      }

      // 2) Sync en la tarjeta del listado
      const card = document.querySelector(`tr[data-pedido-id="${CSS.escape(String(currentId))}"]`);
      window.sincronizarFilaPedido(card, estadoFinal);

      // 3) Si tu backend NO devuelve JSON, recarga el partial actual (garantiza coherencia)
      // (Esto evita inconsistencias si el server ajusta algo)
      if (!json) {
        await loadPedidoById(currentId);
      }

    } catch (err) {
      // fallback seguro: submit normal
      form.submit();
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = oldBtnHtml;
      }
    }
  }, true);


  // ===== Swipe mobile: izquierda/derecha para navegar pedidos =====
  (() => {
    let startX = 0, startY = 0, startT = 0;
    let tracking = false;

    const SWIPE_MIN_X = 55;   // distancia mínima horizontal
    const SWIPE_MAX_Y = 60;   // si se mueve mucho vertical, lo ignoramos
    const SWIPE_MAX_MS = 650; // tiempo máximo para considerarlo swipe

    const getModalCard = () => modalOverlay.querySelector('.modal-card');

    const goPrev = async () => {
      const ids = getVisibleIds();
      const currentId = getCurrentId();
      const idx = ids.indexOf(currentId);
      if (idx <= 0) return;
      await loadPedidoById(ids[idx - 1]);
    };

    const goNext = async () => {
      const ids = getVisibleIds();
      const currentId = getCurrentId();
      const idx = ids.indexOf(currentId);
      if (idx < 0 || idx >= ids.length - 1) return;
      await loadPedidoById(ids[idx + 1]);
    };

    const onStart = (e) => {
      if (!modalOverlay.classList.contains('is-open')) return;

      const card = getModalCard();
      if (!card) return;

      // Solo si el toque inicia dentro del card
      if (!e.target.closest('.modal-card')) return;

      const t = e.touches ? e.touches[0] : e;
      startX = t.clientX;
      startY = t.clientY;
      startT = Date.now();
      tracking = true;
    };

    const onMove = (e) => {
      if (!tracking) return;

      const t = e.touches ? e.touches[0] : e;
      const dx = t.clientX - startX;
      const dy = t.clientY - startY;

      // si el gesto es más vertical que horizontal, abandonamos
      if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 18) {
        tracking = false;
      }
    };

    const onEnd = async (e) => {
      if (!tracking) return;
      tracking = false;

      const t = (e.changedTouches && e.changedTouches[0]) ? e.changedTouches[0] : e;
      const dx = t.clientX - startX;
      const dy = t.clientY - startY;
      const dt = Date.now() - startT;

      if (dt > SWIPE_MAX_MS) return;
      if (Math.abs(dy) > SWIPE_MAX_Y) return;
      if (Math.abs(dx) < SWIPE_MIN_X) return;

      try {
        // dx > 0 => swipe right (ir al anterior)
        // dx < 0 => swipe left  (ir al siguiente)
        if (dx > 0) await goPrev();
        else await goNext();
      } catch { }
    };

    // Touch events
    document.addEventListener('touchstart', onStart, { passive: true });
    document.addEventListener('touchmove', onMove, { passive: true });
    document.addEventListener('touchend', onEnd, { passive: true });
  })();

  // -------- Abrir un pedido por su número. Lo usan la campana del celular y los avisos al celular:
  // ?pedido=ID abre ese pedido al cargar la página y &wa=1 además abre el mensaje de WhatsApp (el de
  // «Recibimos tu pedido», que sale de la plantilla del estado en que está el pedido).
  const abrirPedidoPorId = async (id, conWa) => {
    id = String(id || '').replace(/\D/g, '');
    if (!id) return;
    openModal();
    modalBody.innerHTML = LOADING_HTML;
    try {
      const res = await fetch(`${window.BASE_URL || ''}/AdminPedidos/detalle?id=${encodeURIComponent(id)}&partial=1`, {
        headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin', redirect: 'manual',
      });
      // Si el pedido ya no existe (o la sesión terminó) el servidor redirige: eso no es un detalle
      if (!res.ok || res.type === 'opaqueredirect') throw new Error('no');
      modalBody.innerHTML = await res.text();
      initModalWidgets(modalBody);
      updatePager();
      const scroller = modalBody.querySelector('.pedido-modal-scroll');
      if (scroller) scroller.scrollTop = 0;
      if (window.NotifCampana) window.NotifCampana.marcarVisto(id);
      if (conWa) modalBody.querySelector('.js-wa-open')?.click();
    } catch {
      modalBody.innerHTML = '<div class="modal-loading"><p>No pudimos abrir ese pedido.</p><p style="margin:0;font-size:12px;opacity:.7">Puede que ya no exista o que tu sesión haya terminado.</p></div>';
    }
  };
  window.abrirPedidoEnHoja = (id) => abrirPedidoPorId(id, false);

  try {
    const q = new URLSearchParams(window.location.search);
    if (q.get('pedido')) {
      // Se quita de la dirección para que recargar la página no vuelva a abrirlo
      const u = new URL(window.location.href);
      u.searchParams.delete('pedido');
      u.searchParams.delete('wa');
      history.replaceState(history.state, '', u.pathname + u.search + u.hash);
      abrirPedidoPorId(q.get('pedido'), q.get('wa') === '1');
    }
  } catch { /* sin historial: no se abre solo */ }
})();
// =========================
// PEDIDOS: cambiar el estado desde la tabla, sin recargar
// =========================
(() => {
  // Manda el estado al servidor y deja al día la fila, los datos en memoria y los gráficos.
  async function guardarEstado(form, fila, datos) {
    const res = await fetch(form.action, {
      method: (form.method || 'POST').toUpperCase(),
      body: datos,
      headers: { 'X-Requested-With': 'fetch' },
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);

    // Si el backend devuelve JSON, lo aprovechamos. Si no, seguimos con lo elegido.
    let json = null;
    try { json = await res.clone().json(); } catch { }
    const estado = (json?.estado || datos.get('estado') || '').toString().toLowerCase().trim();

    window.sincronizarFilaPedido?.(fila, estado);

    // Sync en memoria (para que los KPIs y gráficos se recalculen bien)
    const id = (datos.get('id') || '').toString();
    [window.__PEDIDOS__, window.__PEDIDOS30__].forEach((lista) => {
      if (!Array.isArray(lista) || !id) return;
      const p = lista.find(x => String(x.id ?? x.ID ?? x.pedido_id ?? '') === id);
      if (p) p.estado = estado;
    });

    // Badge de sincronización con Dropi (solo se intenta al confirmar)
    const badge = fila?.querySelector('[data-dropi-badge]');
    if (badge && typeof json?.badge === 'string') {
      badge.innerHTML = json.badge;
    } else if (badge && json?.dropi) {
      if (json.dropi.dropi_order_id) {
        badge.innerHTML = `<small class="dropi-badge--ok" title="Orden creada en Dropi"><i class="fas fa-check-circle"></i> Dropi #${json.dropi.dropi_order_id}</small>`;
      } else if (json.dropi.error) {
        const err = String(json.dropi.error).replace(/"/g, '&quot;');
        badge.innerHTML = `<small class="dropi-badge--error" title="${err}"><i class="fas fa-triangle-exclamation"></i> Dropi: error</small>`;
      }
    }

    window.dispatchEvent(new CustomEvent('range:change', { detail: { range: window.__RANGE_SELECTED || 'month' } }));
    return { estado, dropi: json?.dropi || null };
  }

  // ── Aviso de abajo, con «Deshacer» ──
  let aviso = null;
  let reloj = null;
  function quitarAviso() {
    clearTimeout(reloj);
    aviso?.remove();
    aviso = null;
  }
  function avisar(texto, deshacer) {
    quitarAviso();
    aviso = document.createElement('div');
    aviso.className = 'aviso-estado';
    aviso.setAttribute('role', 'status');
    const frase = document.createElement('span');
    frase.textContent = texto;
    aviso.appendChild(frase);
    if (deshacer) {
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.textContent = 'Deshacer';
      boton.addEventListener('click', () => { quitarAviso(); deshacer(); });
      aviso.appendChild(boton);
    }
    document.body.appendChild(aviso);
    reloj = setTimeout(quitarAviso, 8000);
  }

  const nombreDe = fila => fila?.querySelector('.ped-cli strong')?.textContent.trim() || 'Pedido';
  const etiqueta = (form, estado) =>
    form.querySelector(`option[value="${estado}"]`)?.textContent.trim() || estado;

  // «Confirmado» manda la orden a Dropi (y se le paga al proveedor): nunca con un toque suelto
  const confirmaConfirmado = fila => window.confirm(
    `¿Confirmar el pedido de ${nombreDe(fila)}?\n\nSi el producto viene de Dropi, al confirmar se crea la orden allá, y eso no se deshace desde aquí.`
  );

  // Elegir un estado en la tabla lo guarda de una vez
  document.addEventListener('change', e => {
    const sel = e.target.closest?.('.ped-estado select[name="estado"]');
    if (!sel) return;
    const fila = sel.closest('tr');
    const antes = fila?.dataset.estado;
    if (!antes || sel.value === antes) return;

    if (sel.value === 'confirmado' && !confirmaConfirmado(fila)) {
      sel.value = antes;
      sel.dispatchEvent(new CustomEvent('csel:pintar'));
      return;
    }
    sel.form.dataset.antes = antes;
    sel.form.requestSubmit();
  });

  // ── Detalle del pedido: los pasos de «¿En qué va?» guardan al tocar, con «Deshacer» ──
  const ORDEN_PASOS = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado'];
  const ETIQUETA_ESTADO = {
    nuevo: 'Nuevo', contactado: 'Contactado', confirmado: 'Confirmado', enviado: 'Enviado',
    en_oficina: 'En oficina', entregado: 'Entregado', cancelado: 'Cancelado',
  };
  function pintarPasos(wrap, estado) {
    const idx = ORDEN_PASOS.indexOf(estado);
    const pasos = [...wrap.querySelectorAll('.pd-paso')];
    // La línea avanza paso por paso hasta el nuevo, y ese punto rebota al llegar
    const antes = Math.max(0, pasos.findIndex(li => li.classList.contains('is-actual')));
    const cambia = idx >= 0 && !pasos[idx]?.classList.contains('is-actual');
    pasos.forEach((li, i) => {
      if (cambia) {
        const espera = idx >= antes ? (i - antes) * 130 : (antes - 1 - i) * 70;
        li.style.setProperty('--espera', Math.max(0, espera) + 'ms');
        li.classList.toggle('is-llegando', i === idx);
      }
      li.classList.toggle('is-hecho', idx >= 0 && i < idx);
      li.classList.toggle('is-actual', i === idx);
      li.querySelector('.js-pd-paso')?.setAttribute('aria-pressed', i === idx ? 'true' : 'false');
    });
    const cancelar = wrap.querySelector('.pd-cancelar');
    if (cancelar) {
      const c = estado === 'cancelado';
      cancelar.classList.toggle('is-actual', c);
      cancelar.setAttribute('aria-pressed', c ? 'true' : 'false');
      cancelar.textContent = c ? 'Pedido cancelado · toca un paso para reactivarlo' : 'Cancelar pedido';
    }
    const tag = wrap.querySelector('.js-modal-status');
    if (tag) {
      tag.textContent = ETIQUETA_ESTADO[estado] || estado;
      tag.className = `status-tag status-${estado} js-modal-status`;
    }
    const sel = wrap.querySelector('form.js-estado-form select[name="estado"]');
    if (sel) sel.value = estado;
    const wa = wrap.querySelector('.js-wa-open');
    if (wa) wa.dataset.estado = estado; // de aquí sale la plantilla de WhatsApp
  }

  const nombreDetalle = wrap => wrap.querySelector('.pd-nombre')?.textContent.trim() || 'Pedido';

  async function guardarDesdeDetalle(wrap, estado, antes, conDeshacer) {
    const form = wrap.querySelector('form.js-estado-form');
    if (!form) return;
    const fila = document.querySelector(`tr[data-pedido-id="${CSS.escape(String(wrap.dataset.pedidoId || ''))}"]`);
    const datos = new FormData(form);
    datos.set('estado', estado);
    datos.set('ajax', '1');
    pintarPasos(wrap, estado); // se ve de una vez; si falla, vuelve atrás
    wrap.classList.add('is-guardando');
    try {
      const { estado: final, dropi } = await guardarEstado(form, fila, datos);
      pintarPasos(wrap, final);
      if (!conDeshacer) {
        avisar(`${nombreDetalle(wrap)}: volvió a ${ETIQUETA_ESTADO[final] || final}`);
        return;
      }
      let texto = `${nombreDetalle(wrap)}: ahora ${ETIQUETA_ESTADO[final] || final}`;
      if (dropi?.dropi_order_id) texto += `. Orden Dropi #${dropi.dropi_order_id}`;
      else if (dropi?.retenido) texto += '. No se envió a Dropi: el cliente tiene pocas entregas';
      else if (dropi?.falta_oficina) texto += '. Falta elegir la oficina para mandarlo a Dropi';
      else if (dropi?.error) texto += '. Dropi dio error: revísalo en la lista';
      // Desde «Confirmado» no se ofrece deshacer: la orden de Dropi ya no se echa para atrás aquí
      const sePuede = antes && antes !== final && final !== 'confirmado';
      avisar(texto, sePuede ? () => {
        if (antes === 'confirmado' && !window.confirm(`¿Volver a confirmar el pedido de ${nombreDetalle(wrap)}?\n\nSi el producto viene de Dropi, se crea la orden allá.`)) return;
        guardarDesdeDetalle(wrap, antes, final, false);
      } : null);
    } catch {
      pintarPasos(wrap, antes);
      avisar('No se pudo guardar el estado. Revisa la conexión e inténtalo otra vez.');
    } finally {
      wrap.classList.remove('is-guardando');
    }
  }

  document.addEventListener('click', e => {
    const boton = e.target.closest('.js-pd-paso');
    if (!boton) return;
    const wrap = boton.closest('.pedido-modal-wrap');
    const sel = wrap?.querySelector('form.js-estado-form select[name="estado"]');
    if (!wrap || !sel || wrap.classList.contains('is-guardando')) return;
    const antes = sel.value;
    const estado = boton.dataset.estado;
    if (!estado || estado === antes) return;
    if (estado === 'confirmado' && !window.confirm(
      `¿Confirmar el pedido de ${nombreDetalle(wrap)}?\n\nSi el producto viene de Dropi, al confirmar se crea la orden allá, y eso no se deshace desde aquí.`
    )) return;
    guardarDesdeDetalle(wrap, estado, antes, true);
  });

  async function deshacer(form, fila, volverA) {
    if (volverA === 'confirmado' && !confirmaConfirmado(fila)) return;
    const datos = new FormData(form);
    datos.set('estado', volverA);
    datos.set('ajax', '1');
    try {
      const { estado } = await guardarEstado(form, fila, datos);
      avisar(`${nombreDe(fila)}: volvió a ${etiqueta(form, estado)}`);
    } catch {
      avisar('No se pudo deshacer. Revisa la conexión y vuelve a elegir el estado.');
    }
  }

  document.addEventListener(
    'submit',
    async (e) => {
      const form = e.target.closest('form.status-form');
      // El formulario del detalle se maneja aparte
      if (!form || form.classList.contains('js-estado-form')) return;

      e.preventDefault();
      if (form.classList.contains('is-guardando')) return;

      const fila = form.closest('tr[data-pedido-id]');
      const datos = new FormData(form);
      if (!datos.has('ajax')) datos.append('ajax', '1');
      const antes = form.dataset.antes || fila?.dataset.estado;
      delete form.dataset.antes;
      form.classList.add('is-guardando');

      try {
        const { estado, dropi } = await guardarEstado(form, fila, datos);
        let texto = `${nombreDe(fila)}: ahora ${etiqueta(form, estado)}`;
        if (dropi?.dropi_order_id) texto += `. Orden Dropi #${dropi.dropi_order_id}`;
        else if (dropi?.retenido) texto += '. No se envió a Dropi: el cliente tiene pocas entregas';
        else if (dropi?.falta_oficina) texto += '. Falta elegir la oficina para mandarlo a Dropi';
        else if (dropi?.error) texto += '. Dropi dio error: mira el aviso bajo el estado';
        // Desde «Confirmado» no se ofrece deshacer: la orden de Dropi ya no se echa para atrás aquí
        const sePuede = antes && antes !== estado && estado !== 'confirmado';
        avisar(texto, sePuede ? () => deshacer(form, fila, antes) : null);
      } catch (err) {
        // Si algo falla, fallback seguro al submit normal
        form.submit();
      } finally {
        form.classList.remove('is-guardando');
      }
    },
    true
  );
})();

// =========================
// PEDIDOS: Filtro por estado
// =========================
(() => {
  const stateFilter  = document.getElementById('stateFilter');
  const container    = document.getElementById('contenedorPedidos');
  const counterEl    = document.getElementById('resultsCounter');
  if (!stateFilter || !container) return;

  const cards = Array.from(container.querySelectorAll('.order-card'));

  const countVisible = () => cards.filter(c =>
    !c.classList.contains('is-hidden-by-state') &&
    !c.classList.contains('is-hidden-by-range') &&
    !c.classList.contains('is-hidden-by-search')
  ).length;

  const updateCounter = (estado) => {
    if (!counterEl) return;
    const visible = countVisible();
    const total   = cards.length;
    counterEl.textContent = estado === ''
      ? `${total} pedido${total !== 1 ? 's' : ''}`
      : `${visible} de ${total} pedido${total !== 1 ? 's' : ''}`;
  };

  const updateEmptyState = () => {
    const emptyEl = container.querySelector('.cards-empty');
    if (!emptyEl) return;
    emptyEl.style.display = countVisible() === 0 ? '' : 'none';
  };

  // Inicializar contador con todos los pedidos
  updateCounter('');

  stateFilter.addEventListener('click', (e) => {
    const chip = e.target.closest('.state-chip');
    if (!chip) return;

    stateFilter.querySelectorAll('.state-chip').forEach(c => c.classList.remove('is-active'));
    chip.classList.add('is-active');

    const estado = chip.dataset.estado || '';

    cards.forEach(card => {
      const hide = estado !== '' && card.dataset.estado !== estado;
      card.classList.toggle('is-hidden-by-state', hide);
    });

    updateEmptyState();
    updateCounter(estado);
  });
})();

// =========================
// RANGE PICKER: toggle popup
// =========================
(() => {
  const btn   = document.getElementById('btnRangeCustom');
  const popup = document.getElementById('rangePickerPopup');
  if (!btn || !popup) return;

  btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = popup.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', String(open));
  });

  document.addEventListener('click', (e) => {
    if (!popup.contains(e.target) && e.target !== btn && !btn.contains(e.target)) {
      popup.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
    }
  });

  // Validate: desde <= hasta before submit
  popup.addEventListener('submit', (e) => {
    const desde = popup.querySelector('[name="desde"]').value;
    const hasta = popup.querySelector('[name="hasta"]').value;
    if (desde && hasta && desde > hasta) {
      e.preventDefault();
      popup.querySelector('[name="hasta"]').focus();
    }
  });
})();

// =========================
// MODAL: Editar teléfono inline
// =========================
(() => {
  document.addEventListener('click', (e) => {
    // Abrir modo edición
    const editBtn = e.target.closest('.btn-edit-field');
    if (editBtn) {
      const wrap = editBtn.closest('.phone-edit-wrap');
      if (!wrap) return;
      wrap.querySelector('.phone-display').style.display = 'none';
      editBtn.style.display = 'none';
      const form = wrap.querySelector('.phone-edit-form');
      form.style.display = 'flex';
      form.querySelector('.phone-edit-input')?.focus();
      return;
    }

    // Cancelar edición
    const cancelBtn = e.target.closest('.btn-cancel-inline');
    if (cancelBtn) {
      const form = cancelBtn.closest('.phone-edit-form');
      const wrap = form?.closest('.phone-edit-wrap');
      if (!wrap) return;
      form.style.display = 'none';
      wrap.querySelector('.phone-display').style.display = '';
      wrap.querySelector('.btn-edit-field').style.display = '';
    }
  });

  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('.phone-edit-form');
    if (!form) return;
    e.preventDefault();

    const id       = form.querySelector('input[name="id"]')?.value || '';
    const telefono = form.querySelector('input[name="telefono"]')?.value?.trim() || '';
    const wrap     = form.closest('.phone-edit-wrap');
    const display  = wrap?.querySelector('.phone-display');
    const saveBtn  = form.querySelector('.btn-save-inline');

    if (!id || !telefono) return;

    const oldText = saveBtn?.textContent;
    if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = '...'; }

    try {
      const fd = new FormData();
      fd.append('id', id);
      fd.append('telefono', telefono);
      fd.append('csrf_token', window.__CSRF__ || '');

      const res  = await fetch((window.BASE_URL||'')+'/AdminPedidos/actualizarTelefono', {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'fetch' },
      });

      const json = await res.json();

      if (json.ok) {
        if (display) display.textContent = json.telefono;
        window.consultarClienteDropi?.(form.closest('.pedido-modal-wrap')?.querySelector('.js-cliente-dropi'));
        form.style.display = 'none';
        if (display) { display.style.display = ''; window.brillar(display); }
        const btn = wrap?.querySelector('.btn-edit-field');
        if (btn) btn.style.display = '';

        // Actualizar __PEDIDOS__ en memoria
        if (Array.isArray(window.__PEDIDOS__) && id) {
          const p = window.__PEDIDOS__.find(x => String(x.id ?? '') === String(id));
          if (p) p.telefono = json.telefono;
        }
      } else {
        alert('Error: ' + (json.error || 'No se pudo guardar'));
      }
    } catch {
      alert('Error de conexión al guardar el teléfono.');
    } finally {
      if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = oldText || 'Guardar'; }
    }
  }, true);
})();

// =========================
// WHATSAPP: Picker de plantillas
// =========================
(() => {
  // "contactado" sigue siendo un estado del pedido, pero ya no tiene mensaje: esos pedidos
  // abren en "Confirmado", que es el paso que sigue. "pago_anticipado" no es un estado: es
  // el mensaje para un cliente con devoluciones (se envía, pero no cambia el pedido).
  const ESTADOS = ['nuevo','pago_anticipado','confirmado','enviado','en_reparto','en_oficina','recordatorio_oficina','ultimo_aviso_oficina','novedad','entregado','cancelado'];
  const LABEL   = { nuevo:'Nuevo', pago_anticipado:'Pago del envío', confirmado:'Confirmado',
                    enviado:'Enviado', en_reparto:'Hoy llega', en_oficina:'En oficina', recordatorio_oficina:'Recordatorio',
                    ultimo_aviso_oficina:'Última oportunidad', novedad:'Novedad',
                    entregado:'Entregado', cancelado:'Cancelado' };

  // En celular, wa.me abre la app directo. En computadora, wa.me siempre
  // muestra una pantalla intermedia (Abrir aplicación / WhatsApp Web) porque
  // no sabe qué cliente de escritorio tienes — el protocolo whatsapp:// salta
  // esa pantalla y abre la app de escritorio (Microsoft Store o clásica)
  // directo en el chat, sin pasar por el navegador.
  const esMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

  const normalizarTelefono = (telefono) => {
    let tel = telefono.replace(/\D/g, '');
    if (tel.startsWith('00')) tel = tel.slice(2);
    if (!tel.startsWith('57')) {
      if (tel.length === 11 && tel[0] === '0') tel = tel.slice(1);
      tel = '57' + tel;
    }
    return tel;
  };

  // Respaldo si whatsapp:// no está registrado en esta computadora (p. ej.
  // no tiene la app de escritorio instalada): la pantalla intermedia de
  // wa.me, que sí funciona siempre.
  const buildWaUrlWeb = (telefono, mensaje) =>
    `https://wa.me/${normalizarTelefono(telefono)}?text=${encodeURIComponent(mensaje)}`;

  const buildWaUrl = (telefono, mensaje) => {
    const tel   = normalizarTelefono(telefono);
    const texto = encodeURIComponent(mensaje);
    return esMobile
      ? `https://wa.me/${tel}?text=${texto}`
      : `whatsapp://send?phone=${tel}&text=${texto}`;
  };

  const getTransportadora = (tipoEntrega) =>
    (tipoEntrega || '').toLowerCase() === 'domicilio' ? 'Envia' : 'Interrapidísimo';

  const getRastreoUrl = (tipoEntrega) =>
    (tipoEntrega || '').toLowerCase() === 'domicilio'
      ? 'https://envia.co/'
      : 'https://siguetuenvio.interrapidisimo.com/';

  // Domicilio: entrega un mensajero en la puerta. Oficina: el cliente recoge
  // — no hay mensajero ni "puerta". Evita prometer algo que no va a pasar.
  const getMomentoPago = (tipoEntrega) =>
    (tipoEntrega || '').toLowerCase() === 'domicilio'
      ? 'el mensajero te lo entregue en la puerta'
      : 'recojas tu pedido en la oficina';

  const getReceptorPago = (tipoEntrega) =>
    (tipoEntrega || '').toLowerCase() === 'domicilio'
      ? 'al mensajero'
      : 'en la oficina';

  // Hasta cuándo puede recoger en la oficina. data.fechaLimite ("hoy", "mañana", "el jueves 29 de
  // octubre") lo calcula el servidor desde que el paquete llegó; los pedidos que no lo traen (los
  // de la landing) quedan con la frase general, así el mensaje nunca sale con un hueco.
  const getPlazo = (data) => data.fechaLimite
    ? 'Tienes hasta ' + data.fechaLimite + ' para recogerlo; después la transportadora lo devuelve.'
    : 'Te recomendamos pasar cuanto antes: pasados 5 días hábiles la transportadora lo devuelve.';

  // Qué esperar cuando va en camino. Que el mensajero va a llamar se dice solo el día del
  // reparto (mensaje "Hoy llega"): decirlo antes hace que el cliente espere una llamada que no llega.
  const getAvisoLlegada = (tipoEntrega) =>
    (tipoEntrega || '').toLowerCase() === 'domicilio'
      ? 'Te escribimos por aquí el día que salga a entregarse.'
      : 'Te escribimos por aquí apenas llegue a la oficina; no hace falta que vayas antes.';

  // Las órdenes de una descarga de Dropi sin productos no traen el nombre del producto: sin él, "tu pedido de
  // *X*" pasa a "tu pedido" y "tu *X* haya llegado" a "tu pedido haya llegado", en vez de salir con asteriscos vacíos.
  const sinProducto = (template) => template
    .replace(/^\S \*\{producto\}\*\n/gmu, '')      // la línea "📦 *{producto}*" entera
    .replace(/ de \*{producto}\*/g, '')
    .replace(/\*{producto}\*/g, 'pedido');

  // Club de clientes: data.club = { enlace, regalo, vence } solo si a esa orden le toca enlace. Si no,
  // se quita el párrafo entero que lo nombra.
  const sinClub = (template) => template.split('\n\n').filter(p => !p.includes('{enlace_club}')).join('\n\n');
  const getRegaloClub = (club) => club.regalo
    ? 'Por tu compra tienes *' + club.regalo + ' de regalo* para tu próximo pedido en nuestra tienda solo para clientes, hasta el *' + club.vence + '*.'
    : 'Ya puedes entrar a nuestra tienda solo para clientes.';
  const conClub = (template, club) => club && club.enlace
    ? template.replace(/{regalo_club}/g, () => getRegaloClub(club)).replace(/{enlace_club}/g, () => club.enlace)
    : sinClub(template);

  const resolveMsg = (template, data) =>
    conClub(data.producto ? template : sinProducto(template), data.club)
      .replace(/{nombre}/g,         data.nombre                        || '')
      .replace(/{apellidos}/g,       data.apellidos                     || '')
      .replace(/{producto}/g,        data.producto                      || '')
      .replace(/{cantidad}/g,        data.cantidad                      || '1')
      .replace(/{precio}/g,          data.precio                        || '')
      .replace(/{municipio}/g,       data.municipio                     || '')
      .replace(/{departamento}/g,    data.departamento                  || '')
      // Las órdenes de Dropi traen su transportadora real; las demás la deducen del tipo de entrega.
      .replace(/{transportadora}/g,  data.transportadora || getTransportadora(data.tipoEntrega))
      .replace(/{rastreo}/g,         data.rastreoUrl     || getRastreoUrl(data.tipoEntrega))
      .replace(/{plazo}/g,           getPlazo(data))
      .replace(/{aviso_llegada}/g,   getAvisoLlegada(data.tipoEntrega))
      .replace(/{novedad_motivo}/g,  data.novedadMotivo   || 'La transportadora nos reportó una novedad con la entrega.')
      .replace(/{novedad_peticion}/g, data.novedadPeticion || '¿Nos ayudas respondiendo este mensaje? Cuéntanos cuándo estás disponible y cómo te pueden ubicar mejor.')
      .replace(/{momento_pago}/g,    getMomentoPago(data.tipoEntrega))
      .replace(/{receptor_pago}/g,   getReceptorPago(data.tipoEntrega))
      // Lo escribe el admin en "Valor del envío"; vacío, queda la llave y se avisa al enviar.
      .replace(/{valor_envio}/g,     data.valorEnvio || '{valor_envio}');
      // {guia} NO se reemplaza — el admin lo completa manualmente

  const getTemplate = (estado) => {
    const plantillas = window.__PLANTILLAS__ || {};
    return plantillas[estado]?.mensaje || '';
  };

  // Únicos emojis con render garantizado en cualquier versión de WhatsApp
  // (ver app/models/PlantillaWa.php) — se ofrecen como atajo al escribir a mano.
  const EMOJIS_SEGUROS = ['📦', '✅', '🙏', '😊', '🎉', '🚚', '📍', '💵', '⏰', '📞', '👇'];

  // La guía va dentro del mensaje entre dos marcas invisibles (WORD JOINER): al escribirla
  // en su campo se cambia solo lo que está entre las marcas. Antes se buscaba el valor
  // anterior en todo el texto y, al teclear "1", "11"…, se reemplazaban también los dígitos
  // del precio ($129.900 → $11401556555729.900). Las marcas se quitan antes de enviar.
  const MARCA_GUIA = '⁠';
  const RE_GUIA    = /⁠[^⁠]*⁠/g;
  const ponerGuia  = (texto, guia) => texto.replace(/{guia}/g, MARCA_GUIA + (guia || '{guia}') + MARCA_GUIA);

  let pickerEl = null;

  const closePicker = () => {
    pickerEl?.remove();
    pickerEl = null;
  };

  /**
   * opts.onSend(mensaje, estado) — opcional, se dispara al hacer clic en
   * "Abrir WhatsApp" (además de abrir el link, no en su lugar). Lo usa el
   * compositor de AdminPlantillasWa para dejar constancia de los mensajes
   * armados a mano para números que no son de la landing.
   */
  const openPicker = (data, opts = {}) => {
    closePicker();

    const overlay = document.createElement('div');
    overlay.className = 'wa-picker-overlay';

    const estadoInicial = data.estado === 'contactado' ? 'confirmado' : data.estado;
    const escHtml = (s) => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const tabsHtml = ESTADOS.map(e => `
      <button class="wa-tab${e === estadoInicial ? ' is-active' : ''}" data-e="${e}" type="button">
        ${LABEL[e]}
      </button>`).join('');

    // Cliente con devoluciones anteriores (data.riesgo = "Reincidente: 2 devoluciones · $30.000"):
    // se avisa arriba y se ofrece el mensaje de pagar el envío por adelantado.
    const riesgoHtml = data.riesgo ? `
          <div class="wa-riesgo" role="note">
            <span><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ${escHtml(data.riesgo)}</span>
            <button type="button" class="wa-riesgo__usar">Pedirle el envío por adelantado</button>
          </div>` : '';

    const envioHtml = `
          <div class="wa-guia-row" id="waEnvioRow"${estadoInicial === 'pago_anticipado' ? '' : ' hidden'}>
            <label for="waEnvioInput">Valor del envío</label>
            <input type="text" id="waEnvioInput" placeholder="Ej: 15.000" inputmode="numeric">
          </div>`;

    const emojisHtml = EMOJIS_SEGUROS.map(em => `<button type="button" class="wa-emoji-chip">${em}</button>`).join('');

    // Si ya se había guardado la guía de este pedido/contacto antes (ver
    // registrarEnvioWa), viene puesta desde el arranque — no hay que
    // volver a escribirla en cada mensaje.
    const guiaGuardada = (data.numeroGuia || '').trim();
    const initialMsg   = ponerGuia(resolveMsg(getTemplate(estadoInicial), data), guiaGuardada);

    // Novedad: las órdenes que entran por el MCP no traen el motivo, así que se elige aquí cuál fue
    // (dirección, se rehusó…) y el mensaje cambia a ese. data.novedadOpciones solo viene en órdenes con novedad.
    const opcionesNovedad = Array.isArray(data.novedadOpciones) ? data.novedadOpciones : [];
    let   tipoNovedad     = data.novedadTipo || 'otra';
    let   datos           = data;   // los datos con el motivo elegido; los demás mensajes usan lo mismo
    const motivoHtml = opcionesNovedad.length ? `
          <div class="wa-motivo" id="waMotivo"${data.estado === 'novedad' ? '' : ' hidden'}>
            <label>¿Qué pasó con la entrega?</label>
            <div class="wa-motivo__chips">${opcionesNovedad.map(o =>
              `<button type="button" class="wa-motivo-chip${o.tipo === tipoNovedad ? ' is-active' : ''}" data-tipo="${o.tipo}">${o.etiqueta}</button>`
            ).join('')}</div>
          </div>` : '';

    overlay.innerHTML = `
      <div class="wa-picker-card" role="dialog" aria-modal="true" aria-label="Mensaje WhatsApp">
        <div class="wa-picker-head">
          <strong>📱 Mensaje por WhatsApp</strong>
          <button class="wa-picker-close" type="button" aria-label="Cerrar">&times;</button>
        </div>
        <div class="wa-picker-tabs">${tabsHtml}</div>
        <div class="wa-picker-body">${riesgoHtml}${motivoHtml}${envioHtml}
          <div class="wa-guia-row">
            <label for="waGuiaInput">Número de guía</label>
            <input type="text" id="waGuiaInput" placeholder="Ej: 114015565557" inputmode="numeric">
          </div>
          <label>Mensaje (editable)</label>
          <textarea id="waMsgTA">${initialMsg}</textarea>
          <div class="wa-emoji-strip">${emojisHtml}</div>
        </div>
        <div class="wa-picker-foot">
          <a class="btn-wa-send" id="waSendBtn" href="#" target="_blank" rel="noopener">
            <i class="fab fa-whatsapp"></i> Abrir WhatsApp
          </a>
        </div>
      </div>
    `;

    document.body.appendChild(overlay);
    pickerEl = overlay;

    const ta        = overlay.querySelector('#waMsgTA');
    const sendBtn   = overlay.querySelector('#waSendBtn');
    const guiaInput = overlay.querySelector('#waGuiaInput');
    const envioRow   = overlay.querySelector('#waEnvioRow');
    const envioInput = overlay.querySelector('#waEnvioInput');
    let   estadoActivo = estadoInicial;
    let   guiaActual   = guiaGuardada;
    if (guiaGuardada) guiaInput.value = guiaGuardada;

    // Última red de seguridad: si por lo que sea queda alguna llave suelta
    // en el texto (nunca deberían quedar, pero por si acaso), se quita solo
    // de lo que de verdad se envía — el textarea visible no se toca.
    const mensajeParaEnviar = () => ta.value.replace(/⁠/g, '').replace(/[{}]/g, '');

    // El campo de guía cambia en vivo lo que está entre las marcas (ver MARCA_GUIA), en vez
    // de obligar al admin a encontrar y reescribir el placeholder a mano. Lo que haya
    // editado en el resto del mensaje se respeta.
    guiaInput.addEventListener('input', () => {
      guiaActual = guiaInput.value.trim();
      ta.value   = ta.value.replace(RE_GUIA, MARCA_GUIA + (guiaActual || '{guia}') + MARCA_GUIA);
      updateSendUrl();
    });

    const updateSendUrl = () => {
      sendBtn.href = buildWaUrl(data.telefono, mensajeParaEnviar());
    };

    updateSendUrl();
    ta.addEventListener('input', updateSendUrl);

    // Vuelve a armar el mensaje de la pestaña activa con los datos de ahora (motivo, valor del
    // envío) y la guía ya escrita. Lo usan las pestañas y el campo "Valor del envío".
    const rearmar = () => {
      ta.value = ponerGuia(resolveMsg(getTemplate(estadoActivo), datos), guiaActual);
      updateSendUrl();
    };

    // "Valor del envío": "15000" se escribe como "$15.000". Se rearma el mensaje en vez de
    // buscar y reemplazar el valor anterior dentro del texto, que al ir escribiendo ("$1",
    // "$15"…) podía coincidir con el precio y dañarlo.
    envioInput.addEventListener('input', () => {
      const digitos = envioInput.value.replace(/\D/g, '');
      datos = { ...datos, valorEnvio: digitos ? '$' + digitos.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '' };
      rearmar();
    });

    // Avisa antes de enviar sin guía — mejor preguntar que mandar
    // "Número de guía: #{guia}" tal cual al cliente. Lo mismo con el valor del envío.
    sendBtn.addEventListener('click', e => {
      if (ta.value.includes('{valor_envio}') && !confirm('No pusiste el valor del envío. ¿Enviar así de todas formas?')) {
        e.preventDefault();
        e.stopImmediatePropagation();
        envioInput.focus();
        return;
      }
      if (ta.value.includes('{guia}') && !confirm('No pusiste el número de guía. ¿Enviar así de todas formas?')) {
        e.preventDefault();
        e.stopImmediatePropagation();
        guiaInput.focus();
      }
    });

    // En computadora, whatsapp:// puede no estar registrado (sin app de
    // escritorio instalada). Si tras el clic la pestaña sigue visible
    // pasado un momento, asumimos que no abrió nada y caemos a wa.me.
    if (!esMobile) {
      sendBtn.addEventListener('click', () => {
        const urlRespaldo = buildWaUrlWeb(data.telefono, mensajeParaEnviar());
        const inicio = Date.now();
        const revisar = () => {
          if (document.hidden) return; // sí abrió la app de escritorio
          if (Date.now() - inicio < 1200) { setTimeout(revisar, 200); return; }
          window.open(urlRespaldo, '_blank', 'noopener');
        };
        setTimeout(revisar, 200);
      });
    }

    // Chips de emoji: insertar en el textarea
    overlay.querySelectorAll('.wa-emoji-chip').forEach(chip => {
      chip.addEventListener('click', () => {
        const start = ta.selectionStart ?? ta.value.length;
        const end   = ta.selectionEnd   ?? ta.value.length;
        ta.value = ta.value.slice(0, start) + chip.textContent + ta.value.slice(end);
        ta.selectionStart = ta.selectionEnd = start + chip.textContent.length;
        ta.focus();
        updateSendUrl();
      });
    });

    // Tabs
    overlay.querySelectorAll('.wa-tab').forEach(tab => {
      tab.addEventListener('click', () => {
        overlay.querySelectorAll('.wa-tab').forEach(t => t.classList.remove('is-active'));
        tab.classList.add('is-active');
        estadoActivo = tab.dataset.e;
        rearmar();
        const motivoEl = overlay.querySelector('#waMotivo');
        if (motivoEl) motivoEl.hidden = estadoActivo !== 'novedad';
        envioRow.hidden = estadoActivo !== 'pago_anticipado';
        if (ta.value.includes('{valor_envio}')) envioInput.focus();
      });
    });

    const usarPagoEnvio = overlay.querySelector('.wa-riesgo__usar');
    if (usarPagoEnvio) usarPagoEnvio.addEventListener('click', () => {
      overlay.querySelector('.wa-tab[data-e="pago_anticipado"]').click();
    });

    // Elegir el motivo de la novedad cambia las dos frases del mensaje (qué pasó y qué se le pide al cliente).
    overlay.querySelectorAll('.wa-motivo-chip').forEach(chip => {
      chip.addEventListener('click', () => {
        const op = opcionesNovedad.find(o => o.tipo === chip.dataset.tipo);
        if (!op) return;
        overlay.querySelectorAll('.wa-motivo-chip').forEach(c => c.classList.toggle('is-active', c === chip));
        tipoNovedad = op.tipo;
        datos = { ...datos, novedadMotivo: op.motivo, novedadPeticion: op.peticion };
        rearmar();
      });
    });

    if (typeof opts.onSend === 'function') {
      // El cuarto dato (el motivo elegido) solo va con el mensaje de novedad.
      sendBtn.addEventListener('click', () => opts.onSend(mensajeParaEnviar(), estadoActivo, guiaActual, estadoActivo === 'novedad' ? tipoNovedad : ''));
    }

    // Si es un pedido real de la landing (trae id), sincroniza su estado y
    // guarda la guía al enviar — sin esto habría que cambiar el estado
    // aparte en Pedidos, aunque ya se le avisó al cliente por WhatsApp.
    if (data.id) {
      sendBtn.addEventListener('click', () => {
        const fd = new FormData();
        fd.append('id', data.id);
        fd.append('estado', estadoActivo);
        fd.append('guia', guiaActual);
        fd.append('csrf_token', window.__CSRF__ || '');
        fetch((window.BASE_URL || '') + '/AdminPedidos/registrarEnvioWa', {
          method: 'POST',
          body: fd,
          headers: { 'X-Requested-With': 'fetch' },
        }).catch(() => {});
      });
    }

    // Cerrar
    overlay.querySelector('.wa-picker-close').addEventListener('click', closePicker);
    overlay.addEventListener('click', e => { if (e.target === overlay) closePicker(); });

    // Cerrar con ESC
    const onKey = e => { if (e.key === 'Escape') { closePicker(); window.removeEventListener('keydown', onKey); } };
    window.addEventListener('keydown', onKey);

    // Foco: si el mensaje necesita la guía, foco directo al campo dedicado
    // (ya no se edita {guia} a mano dentro del textarea).
    setTimeout(() => {
      if (ta.value.includes('{valor_envio}')) {
        envioInput.focus();
      } else if (ta.value.includes('{guia}')) {
        guiaInput.focus();
      } else {
        ta.focus();
      }
    }, 60);
  };

  // Interceptar todos los botones .js-wa-open
  document.addEventListener('click', e => {
    const btn = e.target.closest('.js-wa-open');
    if (!btn) return;
    e.preventDefault();

    openPicker({
      id:           btn.dataset.id          || '',
      telefono:     btn.dataset.telefono     || '',
      nombre:       btn.dataset.nombre       || '',
      apellidos:    btn.dataset.apellidos    || '',
      producto:     btn.dataset.producto     || '',
      cantidad:     btn.dataset.cantidad     || '1',
      precio:       btn.dataset.precio       || '',
      municipio:    btn.dataset.municipio    || '',
      departamento: btn.dataset.departamento || '',
      estado:       btn.dataset.estado       || 'nuevo',
      tipoEntrega:  btn.dataset.tipoEntrega  || '',
      numeroGuia:   btn.dataset.numeroGuia   || '',
      riesgo:       btn.dataset.riesgo       || '',
    });
  });

  // Motor compartido: lo reutiliza el compositor de AdminPlantillasWa para
  // pedidos encontrados por teléfono y para mensajes armados a mano.
  window.WaPicker = { open: openPicker, buildWaUrl, resolveMsg, getTemplate };
})();

// =========================
// PEDIDOS: Campana de notificaciones
// PC: el desplegable de siempre. Celular (< 992 px, con la barra de abajo): la campana abre una hoja
// que sube desde abajo con «Sin ver» y «Antes» y, arriba, el lugar donde se activan los avisos al
// celular (Web Push; los manda el servidor aunque el panel esté cerrado, ver sw.js y WebPush.php).
// La lista sale de AdminNotificaciones/lista; lo «visto» se guarda en este celular (localStorage).
// =========================
(() => {
  const BASE      = window.BASE_URL || '';
  const POLL_MS   = 30_000;
  const URL_LISTA = BASE + '/AdminNotificaciones/lista';

  // ---- Elementos del DOM (desplegable del PC)
  const bellBtn  = document.getElementById('notifBell');
  const badge    = document.getElementById('notifBadge');
  const dropdown = document.getElementById('notifDropdown');
  const list     = document.getElementById('notifList');
  const clearBtn = document.getElementById('notifClear');

  if (!bellBtn || !badge || !dropdown || !list) return;

  // ---- Elementos de la hoja del celular
  const $ = (id) => document.getElementById(id);
  const hoja      = $('avHoja');
  const ajustes   = $('avAjustes');
  const sonido    = $('avSonido');
  const hojaDe    = (n) => n === 'sonido' ? sonido : n === 'ajustes' ? ajustes : hoja;

  // ---- Utilidades
  const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* Celular = el modo «app»: hay barra de abajo y la pantalla es angosta. */
  const movil = () => window.matchMedia('(max-width: 991px)').matches && !!document.querySelector('.bottom-nav');

  const hace = (seg) => {
    if (seg < 60)        return 'ahora';
    if (seg < 3600)      return 'hace ' + Math.floor(seg / 60) + ' min';
    if (seg < 86400)     return 'hace ' + Math.floor(seg / 3600) + ' h';
    if (seg < 2 * 86400) return 'ayer';
    return 'hace ' + Math.floor(seg / 86400) + ' días';
  };
  const detalle = (i) => (i.producto ? i.producto + ' ×' + (i.cantidad || 1) : 'Pedido') + (i.municipio ? ' · ' + i.municipio : '');
  const pedidoUrl = (id) => BASE + '/AdminPedidos/index?vista=pedidos&rango=semana&pedido=' + encodeURIComponent(id);

  // ---- «Visto»: por celular, en localStorage. La primera vez en un aparato todo lo que ya existe cuenta como
  //      visto (si no, el primer día saldrían como «sin ver» los pedidos de semanas atrás).
  const SEEN_KEY   = 'tienda_notif_seen';
  const getSeenIds = () => {
    try { return new Set(JSON.parse(localStorage.getItem(SEEN_KEY) || '[]')); }
    catch { return new Set(); }
  };
  const markSeen = (...ids) => {
    const s = getSeenIds();
    ids.forEach(id => s.add(String(id)));
    try { localStorage.setItem(SEEN_KEY, JSON.stringify([...s].slice(-500))); } catch {}
  };
  const primeraVez = () => { try { return localStorage.getItem(SEEN_KEY) === null; } catch { return false; } };

  // ---- Estado
  const EDAD_MAX_SEG = 3 * 86400;     // un pedido nuevo de hace más de 3 días ya no es «sin ver»
  let items   = [];                   // últimos pedidos (del servidor)
  let sinVer  = [];
  let antes   = [];
  let panelOpen = false;
  let cargado = false;

  const calcular = () => {
    const vistos = getSeenIds();
    sinVer = items.filter(i => i.estado === 'nuevo' && !vistos.has(String(i.id)) && i.hace_seg <= EDAD_MAX_SEG);
    antes  = items.filter(i => sinVer.indexOf(i) < 0);
  };

  // ---- Badge: cuántos pedidos sin ver
  const updateBadge = () => {
    const n = sinVer.length;
    badge.textContent = n > 9 ? '9+' : String(n);
    badge.style.display = n > 0 ? 'flex' : 'none';
  };

  // ---- Abrir un pedido (en la hoja del detalle si ya estamos en Pedidos; si no, yendo a Pedidos)
  const abrirPedido = (id) => {
    if (typeof window.abrirPedidoEnHoja === 'function') window.abrirPedidoEnHoja(id);
    else window.location.href = pedidoUrl(id);
  };

  // =========================================================
  // PC: desplegable
  // =========================================================
  const renderList = () => {
    if (!sinVer.length) {
      list.innerHTML = '<li class="notif-item-empty">Sin notificaciones nuevas.</li>';
      return;
    }
    list.innerHTML = '';
    sinVer.forEach(n => {
      const li = document.createElement('li');
      li.className = 'notif-item';
      li.dataset.nid = n.id;
      li.innerHTML = `
        <div class="notif-item-icon"><i class="fas fa-shopping-bag"></i></div>
        <div class="notif-item-body">
          <strong class="notif-item-name">${esc(n.nombre || 'Cliente')}</strong>
          <span class="notif-item-product">${esc(n.producto || 'Pedido nuevo')}</span>
          <span class="notif-item-meta">${esc(n.municipio)}${n.municipio ? ' · ' : ''}${esc(hace(n.hace_seg))}</span>
        </div>
        <div class="notif-item-dot"></div>
      `;
      li.addEventListener('click', () => {
        closePanel();
        markSeen(n.id);
        calcular(); render();
        abrirPedido(n.id);
      });
      list.appendChild(li);
    });
  };

  const openPanel = () => {
    panelOpen = true;
    dropdown.hidden = false;
    dropdown.setAttribute('aria-hidden', 'false');
    bellBtn.setAttribute('aria-expanded', 'true');
    renderList();
  };

  const closePanel = () => {
    panelOpen = false;
    dropdown.hidden = true;
    dropdown.setAttribute('aria-hidden', 'true');
    bellBtn.setAttribute('aria-expanded', 'false');
  };

  document.addEventListener('click', e => {
    if (!panelOpen) return;
    if (!document.getElementById('notifWrap')?.contains(e.target)) closePanel();
  });

  clearBtn?.addEventListener('click', () => {
    markSeen(...sinVer.map(n => n.id));
    calcular(); render();
    closePanel();
  });

  // =========================================================
  // Celular: hoja de la campana
  // =========================================================
  const filaHtml = (i, nuevo) => `
    <a class="av-item ${nuevo ? 'av-item--nuevo' : 'av-item--antes'}" href="${esc(pedidoUrl(i.id))}" data-id="${esc(i.id)}">
      <span class="av-item__ico" aria-hidden="true"><i class="fas fa-box"></i></span>
      <span class="av-item__cuerpo">
        <span class="av-item__fila">
          <span class="av-item__nombre">${esc(i.nombre || 'Cliente')}</span>
          <span class="av-item__hace">${esc(hace(i.hace_seg))}</span>
        </span>
        <span class="av-item__fila2">
          <span class="av-item__detalle">${esc(detalle(i))}</span>
          ${nuevo ? '<span class="av-item__punto" role="img" aria-label="Sin ver"></span>' : ''}
        </span>
      </span>
    </a>`;

  const renderHoja = () => {
    if (!hoja) return;
    const alDia = sinVer.length === 0;
    $('avSub').textContent = !cargado ? '\u00a0' : (alDia ? 'Todo al día' : sinVer.length + ' sin ver');
    $('avSinVerBloque').hidden = alDia;
    $('avListaSinVer').innerHTML = sinVer.map(i => filaHtml(i, true)).join('');
    $('avTodo').hidden = !(cargado && alDia);
    $('avAntesBloque').hidden = antes.length === 0;
    $('avListaAntes').innerHTML = antes.map(i => filaHtml(i, false)).join('');
    $('avMarcarBtn').hidden = alDia;
    $('avVerTodosBtn').hidden = !alDia;
  };

  const render = () => { updateBadge(); renderHoja(); if (panelOpen) renderList(); };

  // ---- Abrir / cerrar con el botón «atrás» del celular (misma idea que la hoja «Más»)
  const pila = [];
  let retrocesosPropios = 0;   // history.back() que pedimos nosotros: su popstate no debe cerrar otra hoja
  const abrirH = (el, nombre) => {
    if (!el || pila.indexOf(nombre) >= 0) return;
    pila.push(nombre);
    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('mas-abierta');
    try { history.pushState({ av: nombre }, ''); } catch {}
    el.querySelector('.mas-sheet__cerrar')?.focus({ preventScroll: true });
  };
  const cerrarH = (el, nombre, desdeHistorial) => {
    const i = pila.indexOf(nombre);
    if (!el || i < 0) return;
    pila.splice(i, 1);
    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');
    if (!pila.length) document.documentElement.classList.remove('mas-abierta');
    if (!desdeHistorial && history.state && history.state.av === nombre) { retrocesosPropios++; history.back(); }
  };
  /* Cierra la hoja y, cuando el historial ya se acomodó, hace lo que sigue (abrir el pedido, ir a otra página). */
  const cerrarYLuego = (fn) => {
    if (pila.length && history.state && history.state.av) {
      window.addEventListener('popstate', () => fn(), { once: true });
      history.back();
    } else {
      pila.slice().forEach(n => cerrarH(hojaDe(n), n, true));
      fn();
    }
  };

  const abrirHoja = () => {
    abrirH(hoja, 'hoja');
    bellBtn.setAttribute('aria-expanded', 'true');
    renderHoja();
    poll();
    refrescarAvisos();
  };
  const cerrarHoja = (h) => { cerrarH(hoja, 'hoja', h); bellBtn.setAttribute('aria-expanded', 'false'); };

  bellBtn.addEventListener('click', e => {
    e.stopPropagation();
    if (movil() && hoja) { if (pila.indexOf('hoja') >= 0) cerrarHoja(); else abrirHoja(); return; }
    if (panelOpen) closePanel(); else openPanel();
  });

  if (hoja) {
    hoja.querySelectorAll('[data-av-cerrar]').forEach(el => el.addEventListener('click', () => cerrarHoja()));
    ajustes?.querySelectorAll('[data-av-cerrar-ajustes]').forEach(el =>
      el.addEventListener('click', () => cerrarH(ajustes, 'ajustes')));
    sonido?.querySelectorAll('[data-av-cerrar-sonido]').forEach(el =>
      el.addEventListener('click', () => cerrarH(sonido, 'sonido')));
    $('avSonidoBtn')?.addEventListener('click', () => abrirH(sonido, 'sonido'));
    let audio = null;
    sonido?.addEventListener('click', e => {
      const b = e.target.closest('[data-son]');
      if (!b) return;
      if (audio) audio.pause();
      audio = new Audio(b.dataset.son);
      audio.play().catch(() => {});
    });

    window.addEventListener('keydown', e => {
      if (e.key !== 'Escape') return;
      if (pila.indexOf('sonido') >= 0) cerrarH(sonido, 'sonido');
      else if (pila.indexOf('ajustes') >= 0) cerrarH(ajustes, 'ajustes');
      else if (pila.indexOf('hoja') >= 0) cerrarHoja();
      else if (panelOpen) closePanel();
    });
    window.addEventListener('popstate', () => {
      if (retrocesosPropios > 0) { retrocesosPropios--; return; }
      const ultimo = pila[pila.length - 1];
      if (ultimo === 'sonido') cerrarH(sonido, 'sonido', true);
      else if (ultimo === 'ajustes') cerrarH(ajustes, 'ajustes', true);
      else if (ultimo === 'hoja') cerrarHoja(true);
    });
    window.addEventListener('pageshow', e => {
      if (e.persisted) { pila.slice().forEach(n => cerrarH(hojaDe(n), n, true)); bellBtn.setAttribute('aria-expanded', 'false'); }
    });

    // Tocar un pedido: queda visto y se abre
    hoja.addEventListener('click', e => {
      const a = e.target.closest('a.av-item');
      if (!a) return;
      e.preventDefault();
      const id = a.dataset.id;
      markSeen(id);
      calcular(); render();
      cerrarYLuego(() => { cerrarHoja(true); abrirPedido(id); });
    });
    $('avVerTodosBtn')?.addEventListener('click', e => {
      e.preventDefault();
      const url = e.currentTarget.href;
      cerrarYLuego(() => { window.location.href = url; });
    });
    $('avMarcarBtn')?.addEventListener('click', () => {
      markSeen(...sinVer.map(n => n.id));
      calcular(); render();
    });
  }

  // =========================================================
  // Avisos al celular (Web Push)
  // =========================================================
  const b64u = (buf) => btoa(String.fromCharCode.apply(null, new Uint8Array(buf)))
    .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const deB64u = (s) => {
    s = s.replace(/-/g, '+').replace(/_/g, '/');
    s += '='.repeat((4 - s.length % 4) % 4);
    const r = atob(s), a = new Uint8Array(r.length);
    for (let i = 0; i < r.length; i++) a[i] = r.charCodeAt(i);
    return a;
  };

  const soporta = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;
  const registro = () => Promise.race([
    navigator.serviceWorker.ready,
    new Promise(r => setTimeout(() => r(null), 4000)),
  ]);

  const post = async (accion, datos) => {
    const body = new URLSearchParams(Object.assign({ csrf_token: window.__CSRF__ || '' }, datos || {}));
    const res = await fetch(BASE + '/AdminNotificaciones/' + accion, {
      method: 'POST', body, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' },
    });
    let json = null;
    try { json = await res.json(); } catch {}
    return { http: res.status, json: json || {} };
  };
  const guardarEnServidor = async (sub) => {
    const k = (n) => { const v = sub.getKey(n); return v ? b64u(v) : ''; };
    const r = await post('suscribir', { endpoint: sub.endpoint, p256dh: k('p256dh'), auth: k('auth') });
    return r.http === 200 && r.json.ok === true;
  };

  let claveVapid = '';
  const pedirClave = async () => {
    if (claveVapid) return claveVapid;
    const res = await fetch(BASE + '/AdminNotificaciones/clave', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
    const j = await res.json();
    if (!res.ok || !j.ok || !j.clave) throw new Error(j.error || 'clave');
    claveVapid = j.clave;
    return claveVapid;
  };

  /* En qué estado están los avisos de ESTE celular. */
  const estadoAvisos = async () => {
    if (!soporta()) return { estado: 'nosoporte' };
    if (Notification.permission === 'denied') return { estado: 'bloqueado' };
    const reg = await registro();
    if (!reg) return { estado: 'nosoporte' };
    const sub = await reg.pushManager.getSubscription();
    return { estado: (Notification.permission === 'granted' && sub) ? 'activado' : 'apagado', reg, sub };
  };

  let ultimoEstado = null;
  const pintarAvisos = (e) => {
    ultimoEstado = e;
    $('avActivar').hidden    = e.estado !== 'apagado';
    $('avBloqueado').hidden  = e.estado !== 'bloqueado';
    $('avActivado').hidden   = e.estado !== 'activado';
    const sin = $('avSinSoporte');
    sin.hidden = e.estado !== 'nosoporte';
    if (e.estado === 'nosoporte') {
      const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
      sin.textContent = ios
        ? 'Para recibir avisos en el iPhone, agrega el panel a la pantalla de inicio (Compartir → Agregar a inicio) y ábrelo desde ahí.'
        : 'Este navegador no permite avisos al celular. En Android usa Chrome.';
    }
  };
  const refrescarAvisos = async () => {
    if (!hoja) return;
    try {
      const e = await estadoAvisos();
      pintarAvisos(e);
      if (e.estado === 'apagado') pedirClave().catch(() => {}); // lista para cuando toque «Activar» (el permiso se pide en el toque)
    } catch { pintarAvisos({ estado: 'nosoporte' }); }
  };

  const ayudaActivar = $('avActivarAyuda');
  const textoAyudaActivar = ayudaActivar ? ayudaActivar.textContent : '';
  const activar = async () => {
    const btn = $('avActivarBtn');
    btn.disabled = true;
    ayudaActivar.textContent = textoAyudaActivar;
    ayudaActivar.classList.remove('is-error');
    try {
      const reg = await registro();
      if (!reg) throw new Error('sw');
      const permiso = await Notification.requestPermission();   // aquí Android pregunta
      if (permiso !== 'granted') { await refrescarAvisos(); return; }
      const clave = await pedirClave();
      let sub = await reg.pushManager.getSubscription();
      if (sub) {
        // Si el servidor cambió de clave, la suscripción vieja ya no sirve
        const actual = sub.options && sub.options.applicationServerKey ? b64u(sub.options.applicationServerKey) : '';
        if (actual !== clave) { await sub.unsubscribe(); sub = null; }
      }
      if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: deB64u(clave) });
      if (!(await guardarEnServidor(sub))) throw new Error('servidor');
      window.__pushActivo = true;
      await refrescarAvisos();
    } catch (err) {
      ayudaActivar.textContent = 'No pudimos activar los avisos. Revisa tu conexión e inténtalo de nuevo.';
      ayudaActivar.classList.add('is-error');
    } finally {
      btn.disabled = false;
    }
  };
  $('avActivarBtn')?.addEventListener('click', activar);

  $('avRevisarBtn')?.addEventListener('click', async () => {
    await refrescarAvisos();
    const nota = $('avRevisarNota');
    if (ultimoEstado && ultimoEstado.estado === 'bloqueado') { nota.hidden = false; return; }
    nota.hidden = true;
    if (Notification.permission === 'granted') activar();
  });

  // ---- Hoja «Avisos en este celular»
  const ayudaProbar = $('avProbarAyuda');
  const probarBtn = $('avProbarBtn');
  const TXT_PROBAR = probarBtn ? probarBtn.textContent : '';
  const ajustesAbrir = () => {
    ayudaProbar.textContent = '';
    ayudaProbar.classList.remove('is-error');
    probarBtn.textContent = TXT_PROBAR;
    probarBtn.disabled = false;
    abrirH(ajustes, 'ajustes');
  };
  $('avActivado')?.addEventListener('click', ajustesAbrir);

  const probar = async () => {
    probarBtn.disabled = true;
    ayudaProbar.classList.remove('is-error');
    ayudaProbar.textContent = '';
    try {
      const reg = await registro();
      let sub = reg && await reg.pushManager.getSubscription();
      if (!sub) throw new Error('sin suscripción');
      let r = await post('prueba', { endpoint: sub.endpoint });
      if (r.json.estado === 'caducada') {         // el servidor ya no tenía este celular: se vuelve a registrar y se reintenta
        if (await guardarEnServidor(sub)) r = await post('prueba', { endpoint: sub.endpoint });
      }
      if (r.json.ok) {
        probarBtn.textContent = 'Aviso enviado ✓';
        ayudaProbar.textContent = 'Mira la cortina del celular: debe aparecer en unos segundos.';
      } else {
        throw new Error('envío');
      }
    } catch (err) {
      probarBtn.textContent = TXT_PROBAR;
      ayudaProbar.classList.add('is-error');
      ayudaProbar.textContent = 'No pudimos enviar el aviso. Si sigue igual, desactiva los avisos y vuelve a activarlos.';
    } finally {
      probarBtn.disabled = false;
    }
  };
  probarBtn?.addEventListener('click', probar);

  $('avDesactivarBtn')?.addEventListener('click', async () => {
    try {
      const reg = await registro();
      const sub = reg && await reg.pushManager.getSubscription();
      if (sub) {
        const endpoint = sub.endpoint;
        await sub.unsubscribe();
        await post('desuscribir', { endpoint });
      }
    } catch {}
    window.__pushActivo = false;
    cerrarH(ajustes, 'ajustes');
    await refrescarAvisos();
  });

  // Una vez al día, al abrir el panel con los avisos activados, se le recuerda al servidor este celular
  // (si el navegador renovó sus claves o el servidor lo había borrado, se arregla solo).
  (async () => {
    try {
      if (!soporta() || Notification.permission !== 'granted') return;
      window.__pushActivo = true;
      const ult = Number(localStorage.getItem('tienda_push_sync') || 0);
      if (Date.now() - ult < 12 * 3600 * 1000) return;
      const reg = await registro();
      const sub = reg && await reg.pushManager.getSubscription();
      if (!sub) { window.__pushActivo = false; return; }
      if (await guardarEnServidor(sub)) localStorage.setItem('tienda_push_sync', String(Date.now()));
    } catch {}
  })();

  // =========================================================
  // Lista y avisos dentro de la página
  // =========================================================
  const ringBell = () => {
    bellBtn.classList.remove('notif-bell--ring');
    void bellBtn.offsetWidth;
    bellBtn.classList.add('notif-bell--ring');
    bellBtn.addEventListener('animationend', () => bellBtn.classList.remove('notif-bell--ring'), { once: true });
  };

  // Aviso del navegador con el panel abierto en el PC (en el celular los manda el servidor)
  document.addEventListener('click', () => {
    if (!movil() && 'Notification' in window && Notification.permission === 'default') {
      try { Notification.requestPermission(); } catch {}
    }
  }, { once: true });
  const avisoDelNavegador = (n) => {
    if (movil() || window.__pushActivo || !('Notification' in window) || Notification.permission !== 'granted') return;
    try {
      const x = new Notification('Tienda — Nuevo pedido', {
        body: n === 1 ? 'Se recibió 1 nuevo pedido.' : `Se recibieron ${n} nuevos pedidos.`,
        icon: BASE + '/public/img/logo.png',
      });
      x.onclick = () => { window.focus(); openPanel(); };
    } catch {}
  };

  const poll = async () => {
    try {
      const res = await fetch(URL_LISTA, { headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
      if (!res.ok) return;
      const json = await res.json();
      if (!json || !json.ok || !Array.isArray(json.items)) return;

      const previos = new Set(items.map(i => String(i.id)));
      items = json.items;
      if (primeraVez()) markSeen(...items.map(i => i.id));
      calcular();
      const llegaron = cargado ? sinVer.filter(i => !previos.has(String(i.id))) : [];
      cargado = true;
      render();
      if (llegaron.length) {
        ringBell();
        avisoDelNavegador(llegaron.length);
        // La tabla de Pedidos, si está en pantalla, los trae sola
        window.dispatchEvent(new CustomEvent('pedidos:llegaron', { detail: { ids: llegaron.map(i => String(i.id)) } }));
      }
    } catch { /* red no disponible */ }
  };

  // Para el resto de la página (p. ej. al abrir un pedido desde un aviso)
  window.NotifCampana = {
    marcarVisto(id) { markSeen(id); calcular(); render(); },
    recargar: poll,
  };

  updateBadge();
  setTimeout(poll, 800);
  setInterval(() => { if (document.visibilityState === 'visible') poll(); }, POLL_MS);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') poll(); });
})();

// =========================
// INICIO EN EL CELULAR: "Ver análisis completo"
// En el celular, Inicio muestra solo lo del día (Para hoy, Pedidos Recientes y las cifras de
// ventas). Los gráficos, embudos y tablas llevan .solo-pc y aparecen al tocar este botón.
// =========================
(() => {
  document.addEventListener('click', e => {
    const btn = e.target.closest('.dash-ver-todo');
    if (!btn) return;
    const cont = btn.closest('.material-content');
    if (!cont) return;
    const abierto = cont.classList.toggle('dash-completo');
    btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    btn.querySelector('span').textContent = abierto ? 'Ocultar análisis' : 'Ver análisis completo';
    // Lo que se abre queda ARRIBA del botón: se lleva la vista al primer bloque que apareció.
    // Al cerrar, la página se acorta y el botón queda a la vista.
    const primero = abierto ? cont.querySelector('.solo-pc:not(p)') : btn;
    if (primero) primero.scrollIntoView({ block: 'start', behavior: 'smooth' });
    // Chart.js mide el lienzo al crearlo: los que nacieron ocultos se recalculan al mostrarse.
    if (abierto && window.Chart && Chart.instances) Object.values(Chart.instances).forEach(c => c.resize());
  });
})();

// ── Botones del aviso de Dropi: «Ya pagó: enviar a Dropi» y «Reintentar» ──
document.addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-dropi-enviar]');
  if (!btn) return;
  if (btn.dataset.confirmar && !window.confirm(btn.dataset.confirmar)) return;
  const badge = btn.closest('[data-dropi-badge]');
  btn.disabled = true;
  const txt = btn.textContent;
  btn.textContent = 'Enviando a Dropi…';
  try {
    const base = (window.__BASE_URL__ || document.querySelector('form.status-form')?.action.replace(/\/AdminPedidos\/cambiarEstado.*$/, '') || '');
    const r = await fetch(base + '/AdminPedidos/enviarDropi', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ id: btn.dataset.dropiEnviar, forzar: btn.dataset.forzar || '0', csrf_token: window.__CSRF__ || '' }),
    });
    const d = await r.json();
    if (badge && typeof d.badge === 'string') badge.innerHTML = d.badge;
    else if (d.dropi?.error) { btn.disabled = false; btn.textContent = txt; window.alert(d.dropi.error); }
    // Si se mandó desde el detalle, la fila de la tabla también se entera.
    const fila = document.querySelector('tr[data-pedido-id="' + btn.dataset.dropiEnviar + '"] [data-dropi-badge]');
    if (fila && fila !== badge && typeof d.badge === 'string') fila.innerHTML = d.badge;
  } catch (err) {
    btn.disabled = false;
    btn.textContent = txt;
    window.alert('Error de red. Revisa en Dropi antes de volver a intentar.');
  }
});

// ── «Ya la cancelé en Dropi»: suelta la orden cancelada para corregir el pedido y confirmarlo otra vez ──
document.addEventListener('click', async (e) => {
  const btn = e.target.closest('[data-dropi-rehacer]');
  if (!btn) return;
  const id = btn.dataset.dropiRehacer;
  const txt = btn.textContent;
  btn.disabled = true;
  btn.textContent = 'Revisando en Dropi…';
  const fallo = (msg) => { btn.disabled = false; btn.textContent = txt; window.alert(msg); };
  try {
    const base = (window.__BASE_URL__ || document.querySelector('form.status-form')?.action.replace(/\/AdminPedidos\/cambiarEstado.*$/, '') || '');
    const r = await fetch(base + '/AdminPedidos/rehacerDropi', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ id, csrf_token: window.__CSRF__ || '' }),
    });
    const d = await r.json();
    if (!d.ok) { fallo(d.error || 'No se pudo. Intenta de nuevo.'); return; }
    const fila = document.querySelector('tr[data-pedido-id="' + id + '"]');
    const badge = fila?.querySelector('[data-dropi-badge]');
    if (badge) badge.innerHTML = '';
    window.sincronizarFilaPedido?.(fila, d.estado);
    [window.__PEDIDOS__, window.__PEDIDOS30__].forEach((lista) => {
      const p = Array.isArray(lista) && lista.find(x => String(x.id ?? '') === id);
      if (p) p.estado = d.estado;
    });
    // El detalle se vuelve a pintar: ya deja cambiar el color y el envío
    if (window.abrirPedidoEnHoja) window.abrirPedidoEnHoja(id); else window.location.reload();
  } catch (err) {
    fallo('Error de red. Intenta de nuevo.');
  }
});

// ── Botón de guardar: «Guardando…» y luego un chulito que se dibuja solo ──
window.botonGuardando = function (btn, alVolver) {
  if (!btn) return { listo() {}, fallo() {} };
  if (btn._volver) btn._volver(); // todavía mostraba el «Guardado» de antes
  const html = btn.innerHTML;
  let reloj = null;
  const volver = () => {
    clearTimeout(reloj);
    btn._volver = null;
    btn.innerHTML = html;
    btn.style.minWidth = '';
    btn.disabled = false;
    btn.classList.remove('is-ocupado', 'is-guardado');
    if (alVolver) alVolver();
  };
  btn.style.minWidth = btn.offsetWidth + 'px'; // que no se encoja al cambiar el texto
  btn.disabled = true;
  btn.classList.add('is-ocupado');
  btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Guardando…';
  return {
    listo() {
      btn.classList.add('is-guardado');
      btn.innerHTML = '<svg class="chulito" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg> Guardado';
      btn._volver = volver;
      reloj = setTimeout(volver, 1600);
    },
    fallo: volver,
  };
};
// Un brillo corto sobre el dato que acaba de cambiar
window.brillar = function (el) {
  if (!el) return;
  el.classList.remove('dato-brilla');
  void el.offsetWidth;
  el.classList.add('dato-brilla');
  el.addEventListener('animationend', () => el.classList.remove('dato-brilla'), { once: true });
};

// ── «Cambiar color» en el detalle del pedido ──
// Ajusta los botones − / + y dice cuántas unidades faltan. Devuelve si ya se puede guardar.
function revisarColores(form) {
  const total = parseInt(form.dataset.total, 10);
  const nums = [...form.querySelectorAll('input[type=number]')];
  const van = nums.length
    ? nums.reduce((a, i) => a + (parseInt(i.value, 10) || 0), 0)
    : form.querySelectorAll('[name=color_unico]:checked').length;
  nums.forEach((i) => {
    const n = parseInt(i.value, 10) || 0;
    i.closest('.pd-colores__fila').classList.toggle('is-con', n > 0);
    i.parentNode.querySelector('[data-paso="-1"]').disabled = n <= 0;
    i.parentNode.querySelector('[data-paso="1"]').disabled = van >= total;
  });
  const listo = van === total;
  const msg = form.querySelector('.js-colores-msg');
  form.querySelector('[type=submit]').disabled = !listo;
  msg.classList.remove('is-listo', 'is-error');
  msg.textContent = listo ? 'El precio no cambia.'
    : !nums.length ? 'Toca un color.'
    : van < total ? 'Van ' + van + ' de ' + total + ' unidades.'
    : 'Sobran ' + (van - total) + ': el pedido es de ' + total + '.';
  return listo;
}
document.addEventListener('click', (e) => {
  const paso = e.target.closest('.js-color-paso');
  if (paso) {
    const i = paso.parentNode.querySelector('input');
    i.value = Math.max(0, (parseInt(i.value, 10) || 0) + parseInt(paso.dataset.paso, 10));
    revisarColores(paso.closest('form'));
    return;
  }
  // Al abrir la sección se revisa lo que ya trae el pedido.
  const form = e.target.closest('.pd-colores > summary')?.parentNode.querySelector('.js-colores-form');
  if (form) revisarColores(form);
});
document.addEventListener('input', (e) => {
  const form = e.target.closest('.js-colores-form');
  if (form) revisarColores(form);
});
document.addEventListener('submit', async (e) => {
  const form = e.target.closest('.js-colores-form');
  if (!form) return;
  e.preventDefault();
  const msg = form.querySelector('.js-colores-msg');
  if (!revisarColores(form)) return;
  const datos = new URLSearchParams(new FormData(form));
  // Una sola unidad: el color tocado viaja como «1 de ese color».
  if (datos.has('color_unico')) { datos.set('colores[' + datos.get('color_unico') + ']', '1'); datos.delete('color_unico'); }
  datos.set('csrf_token', window.__CSRF__ || '');
  const base = document.querySelector('form.status-form')?.action.replace(/\/AdminPedidos\/cambiarEstado.*$/, '') || '';
  const decir = (texto, clase) => { msg.textContent = texto; msg.classList.toggle('is-listo', clase === 'is-listo'); msg.classList.toggle('is-error', clase === 'is-error'); };
  // Al volver a la normalidad se revisa otra vez, por si ya movió los colores
  const boton = window.botonGuardando(form.querySelector('[type=submit]'), () => {
    if (!msg.classList.contains('is-listo') && !msg.classList.contains('is-error')) revisarColores(form);
  });
  decir('');
  try {
    const r = await fetch(base + '/AdminPedidos/actualizarColores', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: datos });
    const d = await r.json();
    if (!d.ok) { decir(d.error || 'No se pudo guardar.', 'is-error'); boton.fallo(); return; }
    boton.listo();
    decir('Guardado: ' + d.color, 'is-listo');
    // Refleja el cambio en la fila de la tabla y en el detalle.
    const id = form.querySelector('[name=id]').value;
    const sub = document.querySelector('tr[data-pedido-id="' + id + '"] .ped-producto + .dt-cell-sub');
    if (sub) sub.textContent = sub.textContent.replace(/·.*$/, '· ' + d.color);
    form.closest('.pedido-modal-wrap')?.querySelectorAll('.js-color-valor').forEach((el) => { el.textContent = d.color; window.brillar(el); });
    form.closest('.pedido-modal-wrap')?.querySelectorAll('.mii__extra').forEach((el) => { el.textContent = el.textContent.replace(/· [^·]*$/, '· ' + d.color); });
  } catch (err) {
    decir('Error de red. Intenta de nuevo.', 'is-error');
    boton.fallo();
  }
});

// ── «Envío en Dropi» en el detalle: transportadora, cotización y oficina ──

(function () {
  const baseUrl = () => (window.__BASE_URL__ || document.querySelector('form.status-form')?.action.replace(/\/AdminPedidos\/cambiarEstado.*$/, '') || '');
  const fmt = (n) => '$' + Number(n).toLocaleString('es-CO');
  const post = async (accion, datos) => {
    datos.csrf_token = window.__CSRF__ || '';
    const r = await fetch(baseUrl() + '/AdminPedidos/' + accion, {
      method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(datos),
    });
    return r.json();
  };

  function pintarOficinas(form, oficinas) {
    const lista = form.querySelector('.js-env-oficinas-lista');
    const chips = form.querySelector('.js-env-chips');
    if (!lista || !chips) return;
    lista.innerHTML = '';
    chips.innerHTML = '';
    oficinas.forEach((o) => {
      const opt = document.createElement('option');
      opt.value = o;
      lista.appendChild(opt);
      const chip = document.createElement('span');
      chip.className = 'envio-dropi__chip';
      const usar = document.createElement('button');
      usar.type = 'button'; usar.className = 'envio-dropi__chip-usar'; usar.textContent = o; usar.title = 'Usar esta oficina';
      usar.addEventListener('click', () => { form.querySelector('.js-env-oficina').value = o; });
      const quitar = document.createElement('button');
      quitar.type = 'button'; quitar.className = 'envio-dropi__chip-quitar'; quitar.textContent = '×'; quitar.title = 'Quitar de la lista';
      quitar.setAttribute('aria-label', 'Quitar ' + o + ' de la lista');
      quitar.addEventListener('click', async () => {
        if (!window.confirm('¿Quitar «' + o + '» de las oficinas guardadas?')) return;
        const d = await post('olvidarOficina', { id: form.dataset.id, oficina: o });
        if (d.ok) pintarOficinas(form, d.oficinas || []);
      });
      chip.append(usar, quitar);
      chips.appendChild(chip);
    });
  }

  async function cargar(form) {
    if (form.dataset.cargado) return;
    form.dataset.cargado = '1';
    try {
      const r = await fetch(baseUrl() + '/AdminPedidos/opcionesEnvio?id=' + encodeURIComponent(form.dataset.id));
      const d = await r.json();
      if (!d.ok) {
        form.querySelector('.js-env-msg').textContent = d.error || '';
        precio(form, 'No se pudo cotizar', 'is-error');
        return;
      }
      const sel = form.querySelector('.js-env-trans');
      const actual = String(d.elegida?.transportadora_id || 0);
      [...sel.options].forEach((o) => { if (o.value !== '0') o.remove(); });
      (d.transportadoras || []).forEach((t) => {
        const o = document.createElement('option');
        o.value = t.id; o.textContent = t.nombre;
        sel.appendChild(o);
      });
      if (actual !== '0' && ![...sel.options].some((o) => o.value === actual)) {
        const o = document.createElement('option');
        o.value = actual; o.textContent = d.elegida.transportadora || ('Transportadora ' + actual);
        sel.appendChild(o);
      }
      sel.value = actual;
      if (!d.conectado) {
        form.querySelector('.js-env-msg').textContent = 'Dropi no está conectado: conéctalo en Seguimiento para ver las transportadoras.';
        if (form.dataset.cotizar === '1') precio(form, 'Dropi sin conectar', 'is-error');
      }
      pintarOficinas(form, d.oficinas || []);
      // Pedidos que aún no salen: los precios se piden solos al abrir el detalle.
      if (d.conectado && form.dataset.cotizar === '1') cotizar(form);
    } catch (e) {
      form.querySelector('.js-env-msg').textContent = 'No se pudo consultar Dropi. Cierra el pedido y vuelve a abrirlo.';
      precio(form, 'No se pudo cotizar', 'is-error');
    }
  }

  // El precio se ve sin desplegar «Envío en Dropi», en su encabezado.
  function precio(form, texto, clase) {
    const el = form.closest('.pd-dropi')?.querySelector('.js-env-precio');
    if (!el) return;
    el.textContent = texto;
    el.className = 'pd-dropi__precio js-env-precio' + (clase ? ' ' + clase : '');
  }

  // El de la transportadora elegida; en automática, Interrapidísimo si es a oficina o el más barato si es a domicilio.
  function pintarPrecio(form) {
    const opciones = (form._opciones || []).filter((o) => o.costo != null);
    const sel = form.querySelector('.js-env-trans');
    if (!form._opciones) return;
    if (sel.value !== '0') {
      const op = opciones.find((o) => String(o.id) === sel.value);
      const nombre = sel.options[sel.selectedIndex]?.textContent || '';
      precio(form, op ? op.nombre + ' · ' + fmt(op.costo) : nombre + ' · sin precio', op ? 'is-listo' : 'is-error');
      return;
    }
    const inter = form.dataset.oficina === '1' ? opciones.find((o) => /^inter/i.test(o.nombre)) : null;
    if (inter) precio(form, inter.nombre + ' · ' + fmt(inter.costo), 'is-listo');
    else if (opciones.length) precio(form, 'Desde ' + fmt(opciones[0].costo) + ' · ' + opciones[0].nombre, 'is-listo');
    else precio(form, 'Sin precio', 'is-error');
  }

  document.addEventListener('change', (e) => {
    if (e.target.matches('.js-env-trans')) pintarPrecio(e.target.closest('.js-envio-dropi'));
  });

  // «Cliente en Dropi»: positivo o negativo según su teléfono.
  async function cliente(caja) {
    if (!caja) return;
    caja.dataset.cargado = '1';
    const texto = caja.querySelector('.js-cliente-texto');
    const titulo = caja.querySelector('.js-cliente-nivel');
    const datos = caja.querySelector('.js-cliente-datos');
    const pct = (n) => Number(n).toLocaleString('es-CO', { maximumFractionDigits: 1 }) + ' %';
    const pintar = (nivel, t, nota, d) => {
      caja.dataset.nivel = nivel;
      titulo.textContent = t;
      texto.textContent = nota;
      caja.querySelector('.js-cliente-icono').className = 'js-cliente-icono fas ' + ({ positivo: 'fa-thumbs-up', negativo: 'fa-thumbs-down', verificar: 'fa-hourglass-half', error: 'fa-triangle-exclamation' }[nivel] || 'fa-user');
      const hay = d && d.recibe != null;
      datos.hidden = !hay && nivel !== 'cargando';
      caja.querySelector('.js-cliente-recibe').textContent = hay ? pct(d.recibe) : '–';
      caja.querySelector('.js-cliente-devuelve').textContent = hay ? pct(d.devuelve) : '–';
      caja.querySelector('.js-cliente-barra-si').style.width = (hay ? d.recibe : 0) + '%';
      caja.querySelector('.js-cliente-barra-no').style.width = (hay ? d.devuelve : 0) + '%';
    };
    pintar('cargando', 'Revisando al cliente…', 'Consultando su historial en Dropi');
    try {
      const r = await fetch(baseUrl() + '/AdminPedidos/clienteDropi?id=' + encodeURIComponent(caja.dataset.id));
      const d = await r.json();
      if (d.ok) pintar(d.nivel, d.titulo, d.texto, d);
      else pintar('error', 'No se pudo revisar al cliente', d.error || 'Intenta de nuevo en un momento.');
    } catch (e) {
      pintar('error', 'No se pudo revisar al cliente', 'Cierra el pedido y vuelve a abrirlo.');
    }
  }
  window.consultarClienteDropi = cliente;

  // El detalle llega por Ajax: se carga cuando aparece el formulario.
  new MutationObserver(() => {
    document.querySelectorAll('.js-cliente-dropi:not([data-cargado])').forEach(cliente);
    document.querySelectorAll('.js-envio-dropi:not([data-cargado])').forEach(cargar);
  }).observe(document.body, { childList: true, subtree: true });
  document.querySelectorAll('.js-cliente-dropi:not([data-cargado])').forEach(cliente);
  document.querySelectorAll('.js-envio-dropi:not([data-cargado])').forEach(cargar);

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.js-env-cotizar');
    if (btn) cotizar(btn.closest('.js-envio-dropi'));
  });

  async function cotizar(form) {
    const btn = form.querySelector('.js-env-cotizar');
    if (btn.disabled) return;
    const caja = form.querySelector('.js-env-cotizacion');
    const sel = form.querySelector('.js-env-trans');
    caja.hidden = false;
    caja.textContent = 'Preguntando precios a Dropi…';
    precio(form, 'Cotizando…');
    btn.disabled = true;
    try {
      const d = await post('cotizarEnvio', { id: form.dataset.id });
      caja.innerHTML = '';
      if (!d.ok) {
        caja.textContent = d.error || 'No se pudo cotizar.';
        precio(form, 'No se pudo cotizar', 'is-error');
        form.closest('details')?.setAttribute('open', ''); // que el motivo no quede escondido
        return;
      }
      form._opciones = d.opciones;
      pintarPrecio(form);
      d.opciones.forEach((op) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'envio-dropi__opcion' + (String(op.id) === sel.value ? ' is-elegida' : '');
        const izq = document.createElement('span');
        izq.textContent = op.nombre;
        const extra = [op.servicio, op.trayecto].filter(Boolean).join(' · ');
        if (extra) { const s = document.createElement('small'); s.textContent = ' ' + extra; izq.appendChild(s); }
        const der = document.createElement('strong');
        der.textContent = op.costo != null ? fmt(op.costo) : '—';
        b.append(izq, der);
        b.addEventListener('click', () => {
          if (!op.id) return;
          if (![...sel.options].some((o) => o.value === String(op.id))) {
            const o = document.createElement('option'); o.value = op.id; o.textContent = op.nombre; sel.appendChild(o);
          }
          sel.value = String(op.id);
          pintarPrecio(form);
          caja.querySelectorAll('.envio-dropi__opcion').forEach((x) => x.classList.toggle('is-elegida', x === b));
          guardar(form); // se guarda sola: no hace falta «Guardar envío»
        });
        caja.appendChild(b);
      });
      const nota = document.createElement('small');
      nota.className = 'envio-dropi__ayuda';
      nota.textContent = 'Toca una para elegirla: queda guardada. Luego confirma el pedido y sale por esa.';
      caja.appendChild(nota);
    } catch (err) {
      caja.textContent = 'Error de red. Intenta de nuevo.';
      precio(form, 'No se pudo cotizar', 'is-error');
    } finally {
      btn.disabled = false;
    }
  }

  document.addEventListener('submit', (e) => {
    const form = e.target.closest('.js-envio-dropi');
    if (!form) return;
    e.preventDefault();
    guardar(form);
  });

  async function guardar(form) {
    const msg = form.querySelector('.js-env-msg');
    const sel = form.querySelector('.js-env-trans');
    const ofi = form.querySelector('.js-env-oficina');
    msg.textContent = '';
    const boton = window.botonGuardando(form.querySelector('[type=submit]'));
    try {
      const d = await post('guardarEnvio', {
        id: form.dataset.id,
        transportadora_id: sel.value,
        transportadora: sel.options[sel.selectedIndex]?.textContent || '',
        oficina: ofi ? ofi.value : '',
      });
      if (!d.ok) { msg.textContent = d.error || 'No se pudo guardar.'; boton.fallo(); return; }
      boton.listo();
      msg.textContent = d.mensaje || 'Guardado.';
      if (ofi) pintarOficinas(form, d.oficinas || []);
      const zona = form.querySelector('.js-env-enviar');
      zona.innerHTML = '';
      if (d.enviar) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'dropi-badge__btn';
        b.dataset.dropiEnviar = form.dataset.id;
        b.dataset.forzar = String(d.enviar.forzar || 0);
        b.textContent = 'Enviar a Dropi ahora';
        zona.appendChild(b);
      }
    } catch (err) {
      msg.textContent = 'Error de red. Intenta de nuevo.';
      boton.fallo();
    }
  }
})();
