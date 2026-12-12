/* =========================================================
   admin-landing-mapa.js — editor de landing: mapa de la página
   Se enlaza DESPUÉS de ux-improvements.js (que arma los acordeones).

   Qué hace:
   - Muestra UNA sección a la vez (las demás siguen en el formulario, ocultas:
     un solo <form id="formLanding">, así el guardado y el PHP no cambian).
   - Los interruptores del mapa ESPEJAN los checkbox reales del formulario por
     nombre (data-show): el mapa no guarda nada por su cuenta.
   - Reordena las secciones del cuerpo escribiendo section_order (arrastrando,
     con flechas del teclado o con los botones subir/bajar en celular).
   - En celular alterna entre la lista de secciones y la sección elegida.
   Sin build: nada de ES2020 (este panel también se abre desde navegadores
   de otras apps).
   ========================================================= */
(function () {
  'use strict';

  var layout = document.querySelector('.landing-editor-layout');
  var mapa   = document.querySelector('.landing-map');
  var nav    = document.getElementById('landingToc');
  var form   = document.getElementById('formLanding');
  if (!layout || !mapa || !nav || !form) return;

  var pidInput = form.querySelector('input[name="producto_id"]');
  var CLAVE_SEC = 'landing_mapa_' + (pidInput ? pidInput.value : '0');
  var actual = null;

  function esMovil() { return window.innerWidth < 1200; }
  function qsa(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function bloque(id) { return document.getElementById(id); }
  function fila(id) { return nav.querySelector('.map-row[data-sec="' + id + '"]'); }
  function filasNavegables() { return qsa('.map-row[data-sec]', nav); }

  /* ── Checkbox reales por nombre ───────────────────────────── */
  function reales(nombre) {
    return qsa('input[type="checkbox"][name="' + nombre + '"]', form);
  }
  function estaOn(nombre) {
    var r = reales(nombre);
    return r.length ? r[0].checked : true;
  }
  function pintarFila(cb) {
    var f = cb.closest('.map-row');
    if (f) f.classList.toggle('is-off', !cb.checked);
  }

  /* ── Banner "sección oculta" (el del formulario) ──────────── */
  function actualizarBanner() {
    var banner = document.getElementById('cmsDisabledBannerEl');
    if (!banner) return;
    var f = actual ? fila(actual) : null;
    var cb = f ? f.querySelector('.map-cb') : null;
    var apagada = !!(cb && !cb.checked);
    banner.classList.toggle('is-visible', apagada);
    banner.dataset.key = apagada ? cb.dataset.show : '';
  }

  /* ── Elegir una sección ───────────────────────────────────── */
  function elegir(id, opciones) {
    opciones = opciones || {};
    var b = bloque(id);
    if (!b || !fila(id)) return;
    actual = id;

    qsa('.section-block').forEach(function (s) {
      s.classList.toggle('is-current', s.id === id);
    });
    if (typeof b._uxToggle === 'function') b._uxToggle(true);

    qsa('.map-row', nav).forEach(function (f) {
      var activa = f.getAttribute('data-sec') === id;
      f.classList.toggle('is-active', activa);
      var a = f.querySelector('a.map-link');
      if (a) { if (activa) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); }
    });

    layout.setAttribute('data-screen', 'sec');
    actualizarBanner();
    actualizarPager();
    aplicarFiltro();
    verFilaActiva();

    /* En escritorio: si la página estaba scrolleada, vuelve al inicio de la sección. */
    if (!opciones.silencioso) {
      var main = layout.querySelector('.landing-editor-main');
      if (esMovil()) {
        window.scrollTo(0, 0);
      } else if (main) {
        var cab = document.querySelector('.material-header');
        var desfase = (cab ? cab.getBoundingClientRect().height : 0) + 16;
        var y = window.scrollY + main.getBoundingClientRect().top - desfase;
        if (window.scrollY > y) window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
      }
    }
    try { sessionStorage.setItem(CLAVE_SEC, id); } catch (e) { /* modo privado */ }
  }

  function verLista() {
    layout.setAttribute('data-screen', 'list');
    window.scrollTo(0, 0);
  }

  /* Que la fila activa quede a la vista dentro del mapa (que tiene su propio scroll). */
  function verFilaActiva() {
    var f = actual ? fila(actual) : null;
    if (!f || esMovil()) return;
    var cont = nav;
    var r = f.getBoundingClientRect(), c = cont.getBoundingClientRect();
    if (r.top < c.top + 8) cont.scrollTop -= (c.top + 8 - r.top);
    else if (r.bottom > c.bottom - 8) cont.scrollTop += (r.bottom - c.bottom + 8);
  }

  /* ── Anterior / siguiente ─────────────────────────────────── */
  var pager = null;
  function montarPager() {
    var cuerpo = form.parentNode;
    pager = document.createElement('nav');
    pager.className = 'map-pager';
    pager.setAttribute('aria-label', 'Sección anterior y siguiente');
    pager.innerHTML =
      '<button type="button" data-dir="-1"><i class="fas fa-chevron-left" aria-hidden="true"></i>' +
        '<span><small>Anterior</small><b></b></span></button>' +
      '<button type="button" data-dir="1"><span><small>Siguiente</small><b></b></span>' +
        '<i class="fas fa-chevron-right" aria-hidden="true"></i></button>';
    cuerpo.insertBefore(pager, form.nextSibling);
    pager.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-dir]');
      if (!btn || btn.disabled) return;
      var lista = filasNavegables();
      var i = lista.indexOf(fila(actual));
      var destino = lista[i + parseInt(btn.dataset.dir, 10)];
      if (destino) elegir(destino.getAttribute('data-sec'));
    });
  }
  function actualizarPager() {
    if (!pager) return;
    var lista = filasNavegables();
    var i = lista.indexOf(fila(actual));
    var botones = pager.querySelectorAll('button');
    [-1, 1].forEach(function (d, k) {
      var f = lista[i + d];
      botones[k].disabled = !f;
      botones[k].querySelector('b').textContent = f ? f.querySelector('.map-name').textContent : '';
    });
  }

  /* ── Interruptores: mapa ⇄ checkbox reales ────────────────── */
  function iniciarInterruptores() {
    qsa('.map-cb', nav).forEach(function (cb) {
      cb.checked = estaOn(cb.dataset.show);   // la verdad vive en el formulario
      pintarFila(cb);
    });
    nav.addEventListener('change', function (e) {
      var cb = e.target.closest('.map-cb');
      if (!cb) return;
      reales(cb.dataset.show).forEach(function (r) {
        if (r.checked !== cb.checked) {
          r.checked = cb.checked;
          r.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
      pintarFila(cb);
      actualizarBanner();
      aplicarFiltro();
    });
    /* Cambios hechos DENTRO de la sección (p. ej. «Activar combo») se reflejan en el mapa. */
    form.addEventListener('change', function (e) {
      var t = e.target;
      if (!t || t.type !== 'checkbox' || !t.name) return;
      qsa('.map-cb[data-show="' + t.name + '"]', nav).forEach(function (cb) {
        if (cb.checked !== t.checked) cb.checked = t.checked;
        pintarFila(cb);
      });
      actualizarBanner();
    });
    var activar = document.getElementById('cmsActivateSection');
    if (activar) {
      activar.addEventListener('click', function () {
        var f = actual ? fila(actual) : null;
        var cb = f ? f.querySelector('.map-cb') : null;
        if (!cb) return;
        cb.checked = true;
        cb.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }
  }

  /* ── Reordenar el cuerpo de la página ─────────────────────── */
  function iniciarOrden() {
    var cont = nav.querySelector('.map-grp--cuerpo .map-rows');
    var inputOrden = document.getElementById('section_order_input');
    if (!cont || !inputOrden) return;
    var arrastrada = null;

    function guardarOrden() {
      var claves = qsa('.map-row[data-order-key]', cont).map(function (f) { return f.getAttribute('data-order-key'); });
      var valor = claves.join(',');
      if (inputOrden.value !== valor) {
        inputOrden.value = valor;
        inputOrden.dispatchEvent(new Event('input', { bubbles: true }));   // marca "cambios sin guardar"
      }
      /* Mantiene en el mismo orden la lista oculta del formulario (coherencia si se usa sin mapa). */
      var grid = document.querySelector('.sections-toggle-grid');
      if (grid) {
        claves.forEach(function (k) {
          var it = grid.querySelector('.section-toggle-item[data-key="' + k + '"]');
          if (it) grid.appendChild(it);
        });
        qsa('.section-toggle-item[data-key]', grid).forEach(function (it, i) {
          var pos = it.querySelector('.section-toggle-pos');
          if (pos) pos.textContent = i + 1;
        });
      }
    }

    function mover(f, dir) {
      var hermanas = qsa('.map-row[data-order-key]', cont);
      var i = hermanas.indexOf(f);
      if (dir < 0 && i > 0) cont.insertBefore(f, hermanas[i - 1]);
      else if (dir > 0 && i < hermanas.length - 1) cont.insertBefore(hermanas[i + 1], f);
      else return false;
      guardarOrden();
      actualizarPager();
      return true;
    }

    cont.addEventListener('dragstart', function (e) {
      var f = e.target.closest('.map-row[data-order-key]');
      if (!f) return;
      arrastrada = f;
      try { e.dataTransfer.setData('text/plain', f.getAttribute('data-order-key')); } catch (err) { /* IE/Edge viejo */ }
      e.dataTransfer.effectAllowed = 'move';
      setTimeout(function () { f.classList.add('is-dragging'); }, 0);
    });
    cont.addEventListener('dragend', function () {
      if (arrastrada) arrastrada.classList.remove('is-dragging');
      qsa('.drop-arriba, .drop-abajo', cont).forEach(function (x) { x.classList.remove('drop-arriba', 'drop-abajo'); });
      arrastrada = null;
    });
    cont.addEventListener('dragover', function (e) {
      var f = e.target.closest('.map-row[data-order-key]');
      if (!arrastrada || !f) return;
      e.preventDefault();
      qsa('.drop-arriba, .drop-abajo', cont).forEach(function (x) { x.classList.remove('drop-arriba', 'drop-abajo'); });
      if (f === arrastrada) return;
      var r = f.getBoundingClientRect();
      f.classList.add(e.clientY < r.top + r.height / 2 ? 'drop-arriba' : 'drop-abajo');
    });
    cont.addEventListener('drop', function (e) {
      var f = e.target.closest('.map-row[data-order-key]');
      if (!arrastrada || !f || f === arrastrada) return;
      e.preventDefault();
      var r = f.getBoundingClientRect();
      if (e.clientY < r.top + r.height / 2) cont.insertBefore(arrastrada, f);
      else cont.insertBefore(arrastrada, f.nextSibling);
      guardarOrden();
      actualizarPager();
    });

    /* Teclado: flechas arriba/abajo sobre el asa. */
    cont.addEventListener('keydown', function (e) {
      var asa = e.target.closest('.map-grip');
      if (!asa || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      e.preventDefault();
      var f = asa.closest('.map-row');
      if (mover(f, e.key === 'ArrowUp' ? -1 : 1)) asa.focus();
    });

    /* Celular: botones subir/bajar (el arrastre no existe con el dedo). */
    cont.addEventListener('click', function (e) {
      var b = e.target.closest('.map-mv button');
      if (!b) return;
      var f = b.closest('.map-row');
      mover(f, parseInt(b.dataset.dir, 10));
      var otra = f.querySelector('.map-mv button[data-dir="' + b.dataset.dir + '"]');
      if (otra) otra.focus();
    });

    var reord = nav.querySelector('.map-reord');
    if (reord) {
      reord.addEventListener('click', function () {
        var on = !mapa.classList.contains('is-ordenando');
        mapa.classList.toggle('is-ordenando', on);
        reord.setAttribute('aria-pressed', String(on));
        reord.textContent = on ? 'Listo' : 'Reordenar';
      });
    }
  }

  /* ── Filtro "Por completar" ───────────────────────────────── */
  function iniciarFiltro() {
    var grupo = mapa.querySelector('.map-filter');
    if (!grupo) return;
    grupo.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-f]');
      if (!b) return;
      qsa('button', grupo).forEach(function (x) {
        var on = x === b;
        x.classList.toggle('is-on', on);
        x.setAttribute('aria-pressed', String(on));
      });
      mapa.setAttribute('data-filter', b.dataset.f);
      aplicarFiltro();
    });
  }
  /* Con «Por completar» solo quedan las secciones activas a las que les faltan datos
     (más la que se está editando, para que no desaparezca bajo los dedos). */
  function aplicarFiltro() {
    var todo = mapa.getAttribute('data-filter') === 'todo';
    var algunaVisible = false;
    qsa('.map-row', nav).forEach(function (f) {
      var pendiente = !f.classList.contains('is-off') && !f.classList.contains('map-row--sin-estado') &&
                      !f.classList.contains('map-row--estatica') &&
                      (f.getAttribute('data-status') === 'partial' || f.getAttribute('data-status') === 'empty');
      var ver = !todo || pendiente || f.classList.contains('is-active');
      f.hidden = !ver;
      if (todo && pendiente) algunaVisible = true;
    });
    qsa('.map-grp', nav).forEach(function (g) {
      g.hidden = !qsa('.map-row', g).some(function (f) { return !f.hidden; });
    });
    var vacio = nav.querySelector('.map-vacio');
    if (vacio) vacio.hidden = !(todo && !algunaVisible);
  }

  /* ── Clics del mapa ───────────────────────────────────────── */
  nav.addEventListener('click', function (e) {
    var a = e.target.closest('a.map-link[data-target]');
    if (!a) return;
    e.preventDefault();
    elegir(a.getAttribute('data-target'));
  });
  document.addEventListener('click', function (e) {
    qsa('.ed-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  var volver = document.getElementById('mapBack');
  if (volver) volver.addEventListener('click', verLista);

  /* Al guardar, la página se recarga: recordar en qué sección se estaba (y en celular, seguir en ella). */
  form.addEventListener('submit', function () {
    try { if (actual) sessionStorage.setItem(CLAVE_SEC, actual); sessionStorage.setItem(CLAVE_SEC + '_volver', '1'); } catch (e) { /* nada */ }
  });

  /* Los puntos de estado cambian al escribir: mantener al día el filtro. */
  document.addEventListener('input', function () { setTimeout(aplicarFiltro, 80); });

  /* ── Arranque ─────────────────────────────────────────────── */
  function arrancar() {
    document.body.classList.add('landing-map-mode');
    mapa.setAttribute('data-filter', 'all');
    montarPager();
    iniciarInterruptores();
    iniciarOrden();
    iniciarFiltro();

    var inicial = null, vuelve = false;
    var hash = (location.hash || '').replace('#', '');
    if (hash && fila(hash)) inicial = hash;
    try {
      var guardada = sessionStorage.getItem(CLAVE_SEC);
      vuelve = sessionStorage.getItem(CLAVE_SEC + '_volver') === '1';
      sessionStorage.removeItem(CLAVE_SEC + '_volver');
      if (!inicial && guardada && fila(guardada)) inicial = guardada;
    } catch (e) { /* nada */ }

    elegir(inicial || 'sec-hero', { silencioso: true });
    /* En celular se empieza por la lista, salvo que se venga de guardar o de un enlace directo. */
    if (esMovil() && !(vuelve || hash)) layout.setAttribute('data-screen', 'list');
    setTimeout(aplicarFiltro, 150);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar);
  else arrancar();

  /* API mínima para otros scripts (recomendaciones de IA, enlaces desde Estadísticas). */
  window.landingMapa = { elegir: elegir, verLista: verLista };
})();
