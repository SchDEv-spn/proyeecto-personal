/* Club de clientes: pestañas, filtros y cambios sin recargar. El servidor devuelve el contenido ya pintado;
   si algo falla se usa el envío normal del navegador. */
(function () {
    var caja = document.getElementById('clubContenido');
    var avisos = document.getElementById('clubAvisos');
    if (!caja || !window.fetch || !window.FormData) return;
    var turno = 0, reloj = null, relojAviso = null, subiendo = false;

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
            pintar(j, opciones);
        }).catch(function (e) {
            if (e === null || mio !== turno) return;
            caja.removeAttribute('aria-busy');
            opciones.respaldo();
        });
    }
    function pintar(j, opciones) {
        if (j.error) { // el contenido no cambia: se conserva lo que se estaba escribiendo
            aviso(j.error, true);
            if (opciones.alFinal) opciones.alFinal();
            return;
        }
        var foco = document.activeElement && caja.contains(document.activeElement) ? document.activeElement : null;
        var texto = caja.querySelector('[data-club-solo]'), borrador = texto ? texto.value : '';
        var id = opciones.foco || (foco ? foco.id : ''), escrito = foco && foco.id === 'clubQ' ? foco.value : null;
        if (texto) guardarTexto(texto);
        caja.innerHTML = j.html;
        var sigue = texto && caja.querySelector('[data-club-solo]');
        if (sigue && sigue.form.elements.id.value === texto.form.elements.id.value) sigue.value = borrador; // al subir una foto se repinta: lo escrito no se pierde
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
            if (subiendo) { aviso('Espera a que termine de subir.', true); return; }
            a.focus({ preventScroll: true });
            var foco = a.getAttribute('data-club-foco');
            if (foco) ir(a.href, { foco: foco, ver: true });
            else if (a.hasAttribute('data-club-hallar')) { girar(a); ir(a.href, { foco: 'clubHallado', ver: true }); }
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
        if (subiendo || caja.getAttribute('aria-busy') === 'true') return; // doble clic
        var b = f.querySelector('button[type="submit"]'), antes = b ? b.innerHTML : '', espera = f.getAttribute('data-club-espera');
        var datos = new FormData(f);
        function soltar() { if (b) { b.disabled = false; b.innerHTML = antes; } }
        if (b && espera) { b.disabled = true; b.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> '; b.appendChild(document.createTextNode(espera)); }
        // Sin respaldo de reenvío: si la respuesta se perdió, el cambio pudo hacerse; se recarga y se ve cómo quedó.
        pedir(f.getAttribute('action'), { method: 'POST', body: datos }, { foco: f.getAttribute('data-club-foco') || (b ? b.id : ''), url: f.getAttribute('data-club-url') || '', reemplazar: true, alFinal: soltar, respaldo: function () { soltar(); aviso('No hubo conexión. Revisa si el cambio quedó hecho y vuelve a intentarlo.', true); } });
    });

    /* La descripción se guarda sola: al dejar de escribir y al salir del campo. No repinta nada. */
    var relojTexto = null, cola = Promise.resolve();
    function guardarTexto(t) {
        clearTimeout(relojTexto);
        var valor = t.value, f = t.form, antes = t.getAttribute('data-guardado');
        if (valor === (antes === null ? t.defaultValue : antes)) return;
        t.setAttribute('data-guardado', valor);
        var datos = new FormData(f);
        function decir(x) { var va = document.getElementById('clubDescVa'); if (va) va.textContent = x; }
        decir('Guardando…');
        cola = cola.then(function () { // en orden: que un guardado viejo no pise al nuevo
            return window.fetch(f.getAttribute('action'), { method: 'POST', body: datos, credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'fetch' } });
        }).then(function (r) {
            if (r.status === 401 || r.status === 403) throw new Error('Tu sesión se cerró. Copia el texto, vuelve a entrar y pégalo.');
            if (!r.ok) throw new Error('');
            return r.json();
        }).then(function (j) {
            if (j.error) throw new Error(j.error);
            if (t.value === valor) decir('Guardada');
        }).catch(function (e) {
            t.setAttribute('data-guardado', antes === null ? t.defaultValue : antes);
            decir('Sin guardar');
            aviso(/sesión|No se pudo/.test(e.message) ? e.message : 'La descripción no se guardó. Revisa la conexión y toca fuera del cuadro para intentar otra vez.', true);
        });
    }
    caja.addEventListener('input', function (ev) {
        if (!ev.target.hasAttribute('data-club-solo')) return;
        clearTimeout(relojTexto);
        relojTexto = setTimeout(function () { guardarTexto(ev.target); }, 1200);
    });
    caja.addEventListener('focusout', function (ev) { if (ev.target.hasAttribute('data-club-solo')) guardarTexto(ev.target); });
    window.addEventListener('pagehide', function () { var t = caja.querySelector('[data-club-solo]'); if (t) guardarTexto(t); });

    /* Fotos y video: se suben al escogerlos. La foto se achica aquí (gasta menos datos y sube más rápido) y del video
       se saca un cuadro para la portada; si el navegador no puede hacerlo, se sube tal cual. */
    caja.addEventListener('change', function (ev) {
        var campo = ev.target, f = campo.form;
        if (campo.type !== 'file' || !f || !f.hasAttribute('data-club-subir')) return;
        var archivo = campo.files[0], video = f.getAttribute('data-club-subir') === 'video', tope = +f.getAttribute('data-tope');
        if (!archivo) return;
        if (subiendo) { campo.value = ''; aviso('Espera a que termine de subir.', true); return; }
        subiendo = true;
        aviso('');
        var va = document.createElement('div');
        va.className = 'club-medio__sube';
        va.setAttribute('role', 'status');
        va.innerHTML = '<b>Preparando…</b><span><span></span></span>';
        f.closest('.club-medio').appendChild(va);
        function soltar() {
            subiendo = false;
            campo.value = '';
            if (va.parentNode) va.parentNode.removeChild(va);
        }
        function falla(texto) { soltar(); aviso(texto, true); }

        (video ? mirarVideo : achicar)(archivo, function (r) {
            if (r.error) return falla(r.error);
            if (r.archivo.size > tope) return falla((video ? 'El video pesa ' : 'La foto pesa ') + megas(r.archivo.size) + ' y puede pesar hasta ' + megas(tope) + (video ? '. Recórtalo en tu celular y vuelve a subirlo.' : '.'));
            var datos = new FormData(f);
            datos.set('archivo', r.archivo, r.archivo.name || 'foto.jpg');
            if (r.portada) datos.append('portada', r.portada, 'portada.jpg');
            if (r.segundos) datos.append('segundos', r.segundos);
            var x = new XMLHttpRequest(); // fetch no dice cuánto va subido
            x.open('POST', f.getAttribute('action'));
            x.setRequestHeader('X-Requested-With', 'fetch');
            x.upload.onprogress = function (e) {
                if (!e.lengthComputable) return;
                var p = Math.round(e.loaded / e.total * 100);
                va.firstChild.textContent = p < 100 ? 'Subiendo ' + p + ' %' : 'Guardando…';
                va.querySelector('span span').style.width = p + '%';
            };
            x.onerror = function () { falla('Se cortó la conexión. Intenta otra vez.'); };
            x.onload = function () {
                var j = null;
                if (x.status === 401 || x.status === 403) { subiendo = false; window.location.reload(); return; }
                if (x.status === 413) return falla('El archivo pesa demasiado para este servidor.');
                try { j = JSON.parse(x.responseText); } catch (e) {}
                if (x.status !== 200 || !j) return falla('No se pudo guardar. Intenta otra vez.');
                soltar();
                pintar(j, { foco: campo.id });
            };
            x.send(datos);
        });
    });
    window.addEventListener('beforeunload', function (ev) { if (subiendo) { ev.preventDefault(); ev.returnValue = ''; } });

    function megas(n) { return (n / 1048576).toFixed(1).replace('.0', '').replace('.', ',') + ' MB'; }
    function aJpg(de, ancho, alto, lado, listo) {
        var k = Math.min(1, lado / Math.max(ancho, alto)), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(ancho * k));
        c.height = Math.max(1, Math.round(alto * k));
        try {
            var t = c.getContext('2d');
            t.fillStyle = '#fff'; // un PNG transparente quedaría negro
            t.fillRect(0, 0, c.width, c.height);
            t.drawImage(de, 0, 0, c.width, c.height);
            c.toBlob(listo, 'image/jpeg', .85);
        } catch (e) { listo(null); }
    }
    function achicar(archivo, listo) {
        var url = URL.createObjectURL(archivo), img = new Image();
        function fin(r) { URL.revokeObjectURL(url); listo(r); }
        img.onload = function () {
            if (Math.max(img.naturalWidth, img.naturalHeight) <= 1200 && archivo.size <= 400 * 1024) return fin({ archivo: archivo });
            aJpg(img, img.naturalWidth, img.naturalHeight, 1200, function (b) { fin({ archivo: b && b.size < archivo.size ? b : archivo }); });
        };
        img.onerror = function () { fin({ error: 'Esa foto no se puede usar. Debe ser JPG, PNG o WEBP.' }); };
        img.src = url;
    }
    function mirarVideo(archivo, listo) {
        var url = URL.createObjectURL(archivo), v = document.createElement('video'), hecho = false;
        var espera = setTimeout(function () { fin({}); }, 8000); // algún celular no lo abre sin tocarlo: se sube sin portada
        function fin(r) {
            if (hecho) return;
            hecho = true;
            clearTimeout(espera);
            r.archivo = archivo;
            if (isFinite(v.duration) && v.duration > 0) r.segundos = Math.max(1, Math.round(v.duration));
            v.removeAttribute('src');
            v.load();
            URL.revokeObjectURL(url);
            listo(r);
        }
        function noSirve() { fin({ error: 'Ese video no se puede ver en todos los celulares. Guárdalo como MP4 y vuelve a subirlo.' }); }
        v.muted = true;
        v.playsInline = true;
        v.preload = 'auto';
        v.onerror = noSirve;
        v.onloadeddata = function () {
            if (!v.videoWidth) return noSirve(); // solo se oye: no se entiende la imagen
            v.onseeked = function () { aJpg(v, v.videoWidth, v.videoHeight, 1000, function (b) { fin({ portada: b }); }); };
            v.currentTime = Math.min(1, (isFinite(v.duration) ? v.duration : 1) / 3);
        };
        v.src = url;
    }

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
