/**
 * Archivo: admin.js
 * Modulo: Administrador
 * Responsable: Josué Azofeifa
 * Descripcion: Solicita confirmación antes de las acciones del panel.
 */

document.addEventListener('submit', function (evento) {
    const mensaje = evento.submitter?.dataset.confirmar
        ?? evento.target.dataset.confirmar;

    if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();
    }
});