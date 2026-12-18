/* Tienda del Club. Todo funciona sin este archivo: aquí solo se evita recargar al agregar o cambiar cantidades,
   se filtran los municipios y se cuentan las fotos. Sin build y para navegadores viejos: nada moderno (ES5). */
(function () {
  'use strict';
  var club = document.getElementById('club');
  if (!club) return;
  var munTodos = null;   // copia de todos los municipios: los de otros departamentos se quitan de la lista

  function ponerMunicipios(cambio) {
    var dep = document.getElementById('departamento'), mun = document.getElementById('municipio');
    if (!dep || !mun) return;
    if (!munTodos) munTodos = mun.cloneNode(true);
    var antes = cambio ? '' : mun.value, grupos = munTodos.getElementsByTagName('optgroup'), viejos, i, op;
    viejos = mun.querySelectorAll('optgroup, option:not([value=""])');
    for (i = 0; i < viejos.length; i++) if (viejos[i].parentNode) viejos[i].parentNode.removeChild(viejos[i]);
    mun.options[0].text = dep.value ? '— Escoge tu municipio —' : 'Primero elige el departamento';
    for (i = 0; i < grupos.length; i++) {
      if (grupos[i].label !== dep.value) continue;
      for (op = grupos[i].firstChild; op; op = op.nextSibling) if (op.nodeType === 1) mun.appendChild(op.cloneNode(true));
    }
    mun.value = antes;
    if (mun.selectedIndex < 0) mun.selectedIndex = 0;
  }

  function ponerDireccion() {
    var casa = document.getElementById('casa'), dir = document.getElementById('direccion');
    if (!casa || !dir) return;
    var marcada = club.querySelector('input[name="tipo_entrega"]:checked');
    var enCasa = !!marcada && marcada.value === 'domicilio';
    casa.hidden = !enCasa;
    dir.required = enCasa;
  }

  function ponerFotos() {
    var tira = document.getElementById('fotos'), num = document.getElementById('fotosNum');
    if (!tira || !num) return;
    var total = num.getAttribute('data-total');
    function contar() { num.textContent = (Math.round(tira.scrollLeft / Math.max(1, tira.clientWidth)) + 1) + ' / ' + total + ' fotos'; }
    tira.addEventListener('scroll', contar);
    contar();
  }

  function preparar() { munTodos = null; ponerMunicipios(false); ponerDireccion(); ponerFotos(); }
  preparar();

  club.addEventListener('change', function (e) {
    var t = e.target;
    if (t.id === 'departamento') ponerMunicipios(true);
    if (t.name === 'tipo_entrega') ponerDireccion();
    if (t.name === 'color') {   // lleva las fotos a la del color elegido
      var url = t.getAttribute('data-foto'), tira = document.getElementById('fotos'), i;
      for (i = 0; url && tira && i < tira.children.length; i++) if (tira.children[i].getAttribute('src') === url) tira.scrollLeft = i * tira.clientWidth;
    }
  });

  // Al volver con «atrás» algunos navegadores muestran la página como estaba antes de agregar.
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });

  /* ── Sin recargar: se envía lo mismo que enviaría el formulario y se cambia el contenido por el de la página que responde ── */
  if (!window.fetch || !window.FormData || !window.DOMParser) return;

  function enviar(form, accion, boton, foco, siFalla) {
    var datos = new FormData(form);
    if (boton) datos.append(boton.name, boton.value);
    club.setAttribute('aria-busy', 'true');
    fetch(accion, { method: 'POST', body: datos, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        var nuevo = new DOMParser().parseFromString(html, 'text/html').getElementById('club');
        if (!nuevo) throw new Error('sin contenido');
        club.innerHTML = nuevo.innerHTML;
        club.removeAttribute('aria-busy');
        preparar();
        var el = document.getElementById(foco);
        if (!el || el.disabled) el = club.querySelector('.linea__n button:not([disabled])') || club.querySelector('.pedido .btn');
        if (el) { try { el.focus({ preventScroll: true }); } catch (x) { el.focus(); } }
        var total = club.querySelector('.barra__ver') || club.querySelector('.cuentas .total') || club.querySelector('.vacio');
        document.getElementById('clubAviso').textContent = total ? total.textContent.replace(/\s+/g, ' ') : '';
      })
      .catch(function () { club.removeAttribute('aria-busy'); siFalla(); });   // como si no hubiera JavaScript
  }

  club.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.hasAttribute('data-sin-recargar')) return;
    e.preventDefault();
    if (club.getAttribute('aria-busy') === 'true') return;
    enviar(f, f.action, null, f.getAttribute('data-foco'), function () { f.submit(); });
  });

  club.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-sin-recargar]') : null;
    if (!b || !b.form) return;
    e.preventDefault();
    if (club.getAttribute('aria-busy') === 'true') return;
    enviar(b.form, b.getAttribute('formaction'), b, b.id, function () {
      b.removeAttribute('data-sin-recargar');
      b.click();
    });
  });
})();
