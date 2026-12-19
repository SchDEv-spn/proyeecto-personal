/* Club de clientes: pestañas, filtros y cambios sin recargar. El servidor devuelve el contenido ya pintado;
   si algo falla se usa el envío normal del navegador. */
(function () {
    var caja = document.getElementById('clubContenido');
    var avisos = document.getElementById('clubAvisos');
    if (!caja || !window.fetch || !window.FormData) return;
    var turno = 0, reloj = null, relojAviso = null;

    function aviso(texto, error) {
        clearTimeout(relojAviso);
        avisos.textContent = '';
        if (!texto) return;
        var d = document.createElement('div');
        d.className = error ? 'admin-alert-error' : 'admin-alert-success';
        d.setAttribute('role', error ? 'alert' : 'status');
        var i = document.createElement('i'), s = document.createElement('span');
        i.className = 'fas ' + (error ? 'fa-triangle-exclamation' : 'fa-circle-check');
        i.setAttribute('aria-hidden', 'true');
        s.textContent = texto;
        d.appendChild(i); d.appendChild(s);
        avisos.appendChild(d);
        if (error) avisos.scrollIntoView({ block: 'center' });
        else relojAviso = setTimeout(function () { avisos.textContent = ''; }, 3000);
    }

    // opciones.url queda en la barra de direcciones; opciones.respaldo se usa si fetch falla
    function pedir(url, init, opciones) {
        var mio = ++turno;
        clearTimeout(reloj);
        init.credentials = 'same-origin';
        init.headers = { 'X-Requested-With': 'fetch', 'Accept': 'application/json' };
        caja.setAttribute('aria-busy', 'true');
        window.fetch(url, init).then(function (r) {
            if (r.status === 401 || r.status === 403) { window.location.reload(); throw null; }
            if (!r.ok) throw new Error('estado ' + r.status);
            return r.json();
        }).then(function (j) {
            if (mio !== turno) return; // ya se pidió otra cosa después
            caja.removeAttribute('aria-busy');
            if (j.error) { // el contenido no cambia: se conserva lo que se estaba escribiendo
                aviso(j.error, true);
                if (opciones.alFinal) opciones.alFinal();
                return;
            }
            var foco = document.activeElement && caja.contains(document.activeElement) ? document.activeElement : null;
            var id = opciones.foco || (foco ? foco.id : ''), escrito = foco && foco.id === 'clubQ' ? foco.value : null;
            caja.innerHTML = j.html;
            var nuevo = id ? document.getElementById(id) : null;
            if (nuevo && nuevo.disabled) nuevo = nuevo.closest('.club-fila__orden').querySelector('button:not(:disabled)');
            if (nuevo) {
                nuevo.focus({ preventScroll: true });
                if (escrito !== null) { nuevo.value = escrito; nuevo.setSelectionRange(escrito.length, escrito.length); }
            }
            if (opciones.ver && nuevo) nuevo.scrollIntoView({ block: 'start' });
            aviso(j.mensaje, false);
            catalogo();
            if (opciones.url) {
                if (opciones.reemplazar) history.replaceState({ club: 1 }, '', opciones.url);
                else history.pushState({ club: 1 }, '', opciones.url);
            }
        }).catch(function (e) {
            if (e === null || mio !== turno) return;
            caja.removeAttribute('aria-busy');
            opciones.respaldo();
        });
    }
    function ir(url, opciones) {
        opciones = opciones || {};
        pedir(url, {}, {
            url: opciones.sinHistorial ? '' : url, reemplazar: opciones.reemplazar, foco: opciones.foco, ver: opciones.ver,
            respaldo: function () { window.location.href = url; }
        });
    }

    caja.addEventListener('click', function (ev) {
        var a = ev.target.closest('a[data-club-ir]');
        if (a && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && ev.button === 0) {
            ev.preventDefault();
            a.focus({ preventScroll: true });
            if (a.hasAttribute('data-club-hallar')) { girar(a); ir(a.href, { foco: 'clubHallado', ver: true }); }
            else ir(a.href);
            return;
        }
        var mas = ev.target.closest('a[data-club-mas]');
        if (mas && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && ev.button === 0) {
            ev.preventDefault();
            masFilas(mas);
            return;
        }
        var c = ev.target.closest('[data-club-copiar]');
        if (c) copiar(c);
    });

    function copiar(b) {
        var texto = b.getAttribute('data-club-copiar');
        function listo() {
            if (b.getAttribute('data-copiado')) return;
            var antes = b.innerHTML;
            b.setAttribute('data-copiado', '1');
            b.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i> Copiado';
            setTimeout(function () { b.innerHTML = antes; b.removeAttribute('data-copiado'); }, 2000);
        }
        function manual() {
            var t = document.createElement('textarea');
            t.value = texto; t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (x) {}
            document.body.removeChild(t);
            if (ok) listo(); else aviso('No se pudo copiar. El enlace es: ' + texto, true);
        }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(texto).then(listo, manual);
        else manual();
    }

    caja.addEventListener('submit', function (ev) {
        var f = ev.target;
        if (f.hasAttribute('data-club-buscar')) { ev.preventDefault(); buscar(f); return; }
        if (f.hasAttribute('data-club-hallar')) { // en Dropi: tarda, y lo que se quiere ver es el resultado
            ev.preventDefault();
            if (caja.getAttribute('aria-busy') === 'true') return;
            girar(f.querySelector('button'));
            ir(f.getAttribute('action') + '?' + new URLSearchParams(new FormData(f)).toString(), { foco: 'clubHallado', ver: true });
            return;
        }
        if (f.hasAttribute('data-club-catbuscar')) { ev.preventDefault(); catalogo(f.elements.cq.value.trim()); return; }
        if (f.hasAttribute('data-club-traer')) { // abre «Crear producto»: aquí sí se cambia de página
            if (f.getAttribute('data-enviado')) { ev.preventDefault(); return; }
            f.setAttribute('data-enviado', '1');
            var t = f.querySelector('button');
            t.setAttribute('data-antes', t.innerHTML);
            t.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Trayendo…';
            return;
        }
        if (!f.hasAttribute('data-club')) return;
        ev.preventDefault();
        var pregunta = f.getAttribute('data-club-confirmar');
        if (pregunta && !window.confirm(pregunta)) return;
        if (caja.getAttribute('aria-busy') === 'true') return; // doble clic
        var b = f.querySelector('button[type="submit"]'), antes = b ? b.innerHTML : '', espera = f.getAttribute('data-club-espera');
        var datos = new FormData(f);
        function soltar() { if (b) { b.disabled = false; b.innerHTML = antes; } }
        if (b && espera) { b.disabled = true; b.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> '; b.appendChild(document.createTextNode(espera)); }
        // Sin respaldo de reenvío: si la respuesta se perdió, el cambio pudo hacerse; se recarga y se ve cómo quedó.
        pedir(f.getAttribute('action'), { method: 'POST', body: datos }, { foco: b ? b.id : '', url: f.getAttribute('data-club-url') || '', reemplazar: true, alFinal: soltar, respaldo: function () { soltar(); aviso('No hubo conexión. Revisa si el cambio quedó hecho y vuelve a intentarlo.', true); } });
    });

    /* Productos de Dropi. Los del proveedor se piden aparte, porque Dropi tarda, y se guardan mientras la página
       siga abierta: prender o mover un producto vuelve a pintar la pestaña y no hay que pedirlos otra vez. */
    var guardado = { prov: '', q: '', html: '' };
    var BUSCANDO = '<p class="club-nota club-espera" role="status"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Buscando en Dropi…</p>';
    function girar(b) {
        var i = b && b.querySelector('i');
        if (i) i.className = 'fas fa-spinner fa-spin';
    }
    function filas(consulta) {
        return window.fetch(caja.getAttribute('data-dropi') + '?' + consulta, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) {
            if (r.status === 401) { window.location.reload(); throw null; }
            if (!r.ok) throw new Error('estado ' + r.status);
            return r.text();
        });
    }
    // Sin q: al pintar la pestaña (repone lo guardado o lo pide). Con q: al buscar.
    function catalogo(q) {
        var el = document.getElementById('clubCatalogo');
        if (!el || (q === undefined && el.hasAttribute('data-listo'))) return;
        var prov = el.getAttribute('data-prov'), campo = document.getElementById('clubCq');
        if (q === undefined) q = guardado.prov === prov ? guardado.q : '';
        if (campo) campo.value = q;
        if (guardado.prov === prov && guardado.q === q && guardado.html) { el.innerHTML = guardado.html; return; }
        el.innerHTML = BUSCANDO;
        if (guardado.prov === prov && guardado.q === q && guardado.pidiendo) return; // ya viene en camino
        var mio = guardado = { prov: prov, q: q, html: '', pidiendo: true };
        function poner(html) {
            mio.pidiendo = false;
            if (guardado !== mio) return; // ya se buscó otra cosa
            var ahora = document.getElementById('clubCatalogo');
            if (ahora && ahora.getAttribute('data-prov') === prov) ahora.innerHTML = html;
        }
        filas('modo=catalogo&q=' + encodeURIComponent(q)).then(function (html) {
            if (html.indexOf('<article') > -1) mio.html = html; // un error no se guarda: se vuelve a pedir
            poner(html);
        }).catch(function (e) {
            if (e !== null) poner('<p class="club-nota">No hubo conexión con Dropi.</p><a class="btn-detail" href="#" data-club-mas="modo=catalogo&amp;q=' + encodeURIComponent(q) + '&amp;desde=0">Intentar otra vez</a>');
        });
    }
    function masFilas(a) {
        if (a.getAttribute('aria-busy')) return;
        var lista = a.closest('.club-ds'), antes = a.innerHTML, consulta = a.getAttribute('data-club-mas'), deCero = /desde=0$/.test(consulta), mio = guardado;
        a.setAttribute('aria-busy', 'true');
        a.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Buscando…';
        filas(consulta).then(function (html) {
            if (!document.body.contains(a)) return;
            var foco = document.activeElement === a, cuantas = deCero ? 0 : lista.querySelectorAll('article').length;
            if (deCero) lista.innerHTML = html;
            else {
                a.insertAdjacentHTML('beforebegin', html);
                a.parentNode.removeChild(a);
            }
            var n = lista.querySelectorAll('article')[cuantas], b = n && n.querySelector('a, button');
            if (foco && b) b.focus({ preventScroll: true });
            if (lista.id === 'clubCatalogo' && mio === guardado && n) guardado.html = lista.innerHTML;
        }).catch(function (e) {
            if (e === null) return;
            a.removeAttribute('aria-busy');
            a.innerHTML = antes;
            aviso('No hubo conexión con Dropi. Intenta otra vez.', true);
        });
    }
    window.addEventListener('pageshow', function (ev) { // volvió con «Atrás» desde «Crear producto»
        if (!ev.persisted) return;
        Array.prototype.forEach.call(caja.querySelectorAll('[data-enviado]'), function (f) {
            var b = f.querySelector('button');
            f.removeAttribute('data-enviado');
            b.innerHTML = b.getAttribute('data-antes');
        });
    });

    /* Buscar mientras se escribe */
    function buscar(f) {
        ir(f.getAttribute('action') + '?' + new URLSearchParams(new FormData(f)).toString(), { reemplazar: true });
    }
    caja.addEventListener('input', function (ev) {
        if (ev.target.id === 'clubQ') {
            clearTimeout(reloj);
            var f = ev.target.form;
            reloj = setTimeout(function () { buscar(f); }, 350);
        } else if (ev.target.form && ev.target.form.id === 'clubReglas') {
            ejemplo();
        }
    });

    /* «Así le queda al cliente» sigue lo que se escribe (mismo cálculo que Club::descuento) */
    function numero(id) { return parseInt((document.getElementById(id).value || '').replace(/\D/g, ''), 10) || 0; }
    function pesos(n) { return '$' + String(n).replace(/\B(?=(\d{3})+$)/g, '.'); }
    function ejemplo() {
        var regalo = numero('club-regalo'), extra = numero('club-extra'), tope = numero('club-extra_max');
        var maximo = regalo + extra * tope;
        document.getElementById('clubMaximo').textContent = pesos(maximo);
        Array.prototype.forEach.call(caja.querySelectorAll('[data-articulos]'), function (el) {
            var d = regalo + extra * Math.min(parseInt(el.getAttribute('data-articulos'), 10) - 1, tope);
            el.querySelector('b').textContent = (d ? '−' : '') + pesos(d);
            el.querySelector('.club-ej__barra span').style.width = (maximo ? d / maximo * 100 : 0) + '%';
        });
    }

    catalogo();

    /* Atrás y adelante del navegador (las entradas sin estado propio son de la hoja «Más») */
    history.replaceState({ club: 1 }, '');
    var vista = window.location.href;
    window.addEventListener('popstate', function () {
        if (window.location.href === vista) return;
        vista = window.location.href;
        ir(window.location.href, { sinHistorial: true });
    });
    ['pushState', 'replaceState'].forEach(function (m) {
        var original = history[m];
        history[m] = function () { var r = original.apply(history, arguments); vista = window.location.href; return r; };
    });
})();
