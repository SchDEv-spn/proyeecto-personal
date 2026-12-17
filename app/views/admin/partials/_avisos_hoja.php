<?php
/* Campana del celular (fase 5): al tocarla sube esta hoja con los pedidos nuevos y, arriba, el
   lugar donde se activan los avisos al celular. El PC sigue con el desplegable de siempre.
   Lo llena y lo maneja funciones.js (módulo «Campana de notificaciones»). */
?>
<div class="mas-sheet av-hoja" id="avHoja" aria-hidden="true">
    <div class="mas-sheet__fondo" data-av-cerrar></div>
    <div class="mas-sheet__panel av-panel" role="dialog" aria-modal="true" aria-labelledby="avTitulo">
        <span class="mas-sheet__asa" aria-hidden="true"></span>
        <div class="av-cab">
            <div class="av-cab__txt">
                <h2 id="avTitulo">Pedidos nuevos</h2>
                <p id="avSub" class="av-cab__sub">&nbsp;</p>
            </div>
            <button type="button" class="mas-sheet__cerrar" data-av-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>

        <div class="av-cuerpo">
            <section class="av-activar" id="avActivar" aria-label="Activar avisos" hidden>
                <div class="av-activar__fila">
                    <span class="av-activar__ico"><i class="fas fa-bell" aria-hidden="true"></i></span>
                    <div class="av-activar__txt">
                        <p class="av-activar__tit">Recibe un aviso cuando entre un pedido</p>
                        <p>Te llega al celular aunque tengas el panel cerrado. Solo pedidos nuevos.</p>
                    </div>
                </div>
                <button type="button" class="av-btn av-btn--verde" id="avActivarBtn">Activar avisos en este celular</button>
                <p class="av-activar__ayuda" id="avActivarAyuda">Android te va a preguntar si permites notificaciones: toca Permitir.</p>
            </section>

            <section class="av-bloqueado" id="avBloqueado" aria-label="Avisos bloqueados" hidden>
                <span class="av-bloqueado__tit">Android tiene los avisos bloqueados</span>
                <p>Abre Ajustes del celular, busca Panel Admin, entra a Notificaciones y toca Permitir. Luego vuelve aquí.</p>
                <button type="button" class="av-btn av-btn--ambar" id="avRevisarBtn">Ya los permití · Revisar</button>
                <p class="av-bloqueado__nota" id="avRevisarNota" role="status" hidden>Android todavía los tiene bloqueados. Revisa que Notificaciones esté en Permitir.</p>
            </section>

            <button type="button" class="av-activado" id="avActivado" aria-haspopup="dialog" hidden>
                <span class="av-activado__ok"><i class="fas fa-check" aria-hidden="true"></i></span>
                <span class="av-activado__txt">Avisos activados en este celular</span>
                <i class="fas fa-chevron-right av-activado__flecha" aria-hidden="true"></i>
            </button>

            <p class="av-sinsoporte" id="avSinSoporte" hidden></p>

            <div id="avSinVerBloque" hidden>
                <p class="av-sec">Sin ver</p>
                <div class="av-lista" id="avListaSinVer"></div>
            </div>

            <div class="av-todo" id="avTodo" hidden>
                <span class="av-todo__ico"><i class="fas fa-check" aria-hidden="true"></i></span>
                <p class="av-todo__tit">Todo al día</p>
                <p>Cuando entre un pedido nuevo, aparece aquí.</p>
            </div>

            <div id="avAntesBloque" hidden>
                <p class="av-sec">Antes</p>
                <div class="av-lista" id="avListaAntes"></div>
            </div>
        </div>

        <div class="av-pie">
            <button type="button" class="av-btn av-btn--borde" id="avMarcarBtn" hidden>Marcar todos como vistos</button>
            <a class="av-btn av-btn--borde" id="avVerTodosBtn" href="<?= BASE_URL ?>/AdminPedidos/index?vista=pedidos&amp;rango=semana" hidden>Ver todos los pedidos</a>
        </div>
    </div>
</div>

<div class="mas-sheet av-hoja av-ajustes" id="avAjustes" aria-hidden="true">
    <div class="mas-sheet__fondo" data-av-cerrar-ajustes></div>
    <div class="mas-sheet__panel av-panel" role="dialog" aria-modal="true" aria-labelledby="avAjustesTitulo">
        <span class="mas-sheet__asa" aria-hidden="true"></span>
        <div class="av-cab">
            <div class="av-cab__txt"><h2 id="avAjustesTitulo">Avisos en este celular</h2></div>
            <button type="button" class="mas-sheet__cerrar" data-av-cerrar-ajustes aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="av-ajustes__cuerpo">
            <div class="av-ajustes__tarjeta">
                <div class="av-ajustes__estado"><span class="av-ajustes__punto" aria-hidden="true"></span><span>Activados en este celular</span></div>
                <p class="av-ajustes__txt">Te avisamos solo cuando entre un pedido nuevo.</p>
                <button type="button" class="av-btn av-btn--borde" id="avProbarBtn">Enviar aviso de prueba</button>
                <p class="av-ajustes__ayuda" id="avProbarAyuda" role="status"></p>
                <button type="button" class="av-btn av-btn--peligro" id="avDesactivarBtn">Desactivar en este celular</button>
            </div>
        </div>
    </div>
</div>
