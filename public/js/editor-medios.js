/* Casillas de foto y video del editor de landing (las dibuja app/views/admin/landing/_medio.php):
   etiqueta «Foto / Video», reproducir, arrastrar y soltar, y el tipo de archivo que se ajusta solo. */
(function () {
  'use strict';
  var casillas = document.querySelectorAll('[data-medio]');
  if (!casillas.length) return;
  // Con JavaScript el tipo lo decide el archivo: los <select> de tipo se esconden
  document.documentElement.classList.add('medios-js');

  var marcoDe = function (casilla) { return casilla.querySelector('.medio__marco'); };
  var duracion = function (s) {
    s = Math.round(s);
    return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
  };

  // Pone la etiqueta y el botón de reproducir encima de lo que haya en el marco
  function adornar(casilla) {
    var marco = marcoDe(casilla);
    marco.querySelectorAll('.medio__tipo, .medio__play').forEach(function (e) { e.remove(); });
    casilla.classList.remove('medio--reproduciendo');
    var video = marco.querySelector('video');
    var img = marco.querySelector('img');
    var vacia = !video && !img;
    casilla.classList.toggle('medio--vacio', vacia);
    if (!vacia) casilla.classList.remove('medio--falta');
    casilla.querySelector('.medio__verbo').textContent = vacia ? 'Subir' : 'Cambiar';
    if (vacia) return;

    var tipo = document.createElement('span');
    tipo.className = 'medio__tipo';
    tipo.textContent = video ? 'Video' : (/\.gif($|[?#])/i.test(img.getAttribute('src') || '') ? 'GIF' : 'Foto');
    marco.appendChild(tipo);
    if (!video) return;

    video.controls = false;
    video.muted = true;
    var rotular = function () {
      if (isFinite(video.duration) && video.duration) tipo.textContent = 'Video · ' + duracion(video.duration);
    };
    if (video.readyState >= 1) rotular(); else video.addEventListener('loadedmetadata', rotular, { once: true });

    var play = document.createElement('button');
    play.type = 'button';
    play.className = 'medio__play';
    play.setAttribute('aria-label', 'Reproducir el video');
    play.innerHTML = '<i class="fas fa-play" aria-hidden="true"></i>';
    marco.appendChild(play);
    video.addEventListener('ended', function () { parar(casilla, video); });
  }

  function parar(casilla, video) {
    video.pause();
    video.controls = false;
    casilla.classList.remove('medio--reproduciendo');
  }

  // El <select> de tipo sigue en el formulario: aquí se pone el que corresponde al archivo
  function ajustarTipo(casilla, mime) {
    var id = casilla.getAttribute('data-tipo');
    var select = id && document.getElementById(id);
    if (!select) return;
    var tiene = function (v) { return !!select.querySelector('option[value="' + v + '"]'); };
    var valor = /^video\//.test(mime) ? 'video'
      : (mime === 'image/gif' && tiene('gif')) ? 'gif'
      : tiene('imagen') ? 'imagen' : 'image';
    select.value = valor;
    if (id === 'hero_media_type') {
      var portada = document.getElementById('hero-poster-group');
      if (portada) portada.style.display = valor === 'video' ? '' : 'none';
    }
  }

  casillas.forEach(function (casilla) {
    var marco = marcoDe(casilla);
    var input = casilla.querySelector('.medio__input');
    adornar(casilla);

    marco.addEventListener('click', function (e) {
      var video = marco.querySelector('video');
      if (!video) { input.click(); return; }
      if (casilla.classList.contains('medio--reproduciendo')) return; // ya tiene sus controles
      e.preventDefault();
      casilla.classList.add('medio--reproduciendo');
      video.controls = true;
      video.play();
    });

    ['dragenter', 'dragover'].forEach(function (tipo) {
      casilla.addEventListener(tipo, function (e) { e.preventDefault(); casilla.classList.add('medio--sobre'); });
    });
    casilla.addEventListener('dragleave', function (e) {
      if (!casilla.contains(e.relatedTarget)) casilla.classList.remove('medio--sobre');
    });
    casilla.addEventListener('drop', function (e) {
      e.preventDefault();
      casilla.classList.remove('medio--sobre');
      if (!e.dataTransfer.files.length) return;
      try { input.files = e.dataTransfer.files; } catch (err) { return; }
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  // Corre después del validador de peso y de la vista previa del editor (que están en el propio input)
  document.addEventListener('change', function (e) {
    var input = e.target;
    if (!input.classList || !input.classList.contains('medio__input')) return;
    var casilla = input.closest('[data-medio]');
    var nota = casilla.querySelector('.medio__nuevo');
    var archivo = input.files && input.files[0];
    if (!archivo) { nota.hidden = true; return; } // el validador lo rechazó
    ajustarTipo(casilla, archivo.type);
    adornar(casilla);
    nota.textContent = 'Nuevo: ' + archivo.name + ' (' + (archivo.size / 1024 / 1024).toFixed(1) + ' MB). Se guarda con «Guardar».';
    nota.hidden = false;
  });

  // La imagen generada con IA entra sin archivo: el generador avisa con este evento
  document.addEventListener('medio:ia', function (e) {
    var casilla = e.target.closest('[data-medio]');
    if (!casilla) return;
    casilla.querySelector('.medio__nuevo').hidden = true;
    ajustarTipo(casilla, 'image/jpeg');
    adornar(casilla);
  });
})();
