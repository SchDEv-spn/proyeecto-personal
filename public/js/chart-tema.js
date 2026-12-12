/**
 * Tema de los gráficos del panel (Chart.js): tipografía, tinta y tooltips del sistema de diseño «Mercado».
 * Va justo después de chart.umd.min.js y antes de los scripts que dibujan los gráficos. Los colores de cada
 * serie los pone quien dibuja el gráfico (validados contra el fondo blanco con dataviz/validate_palette.js).
 */
(function () {
    'use strict';
    if (typeof Chart === 'undefined' || !Chart.defaults) return;
    var d = Chart.defaults;
    d.font.family = "'Instrument Sans', system-ui, -apple-system, 'Segoe UI', sans-serif";
    d.font.size = 12;
    d.color = '#4F5F56'; // --tx-muted: 6.8:1 sobre blanco
    if (d.plugins && d.plugins.tooltip) {
        d.plugins.tooltip.backgroundColor = '#13201A';
        d.plugins.tooltip.titleColor = '#FFFFFF';
        d.plugins.tooltip.bodyColor = '#E9F0EB';
        d.plugins.tooltip.cornerRadius = 10;
        d.plugins.tooltip.padding = 10;
        d.plugins.tooltip.boxPadding = 4;
        d.plugins.tooltip.usePointStyle = true;
    }
    if (d.plugins && d.plugins.legend && d.plugins.legend.labels) {
        d.plugins.legend.labels.usePointStyle = true;
        d.plugins.legend.labels.pointStyle = 'circle';
    }
})();
