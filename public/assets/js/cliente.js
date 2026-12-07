/**
 * Archivo: cliente.js
 * Modulo: Cliente
 * Responsable: Esteban Montero
 * Descripcion: Validaciones de los formularios del modulo cliente y del
 *              contacto (lado cliente) y pequenas interacciones de la interfaz.
 *              La validacion definitiva siempre ocurre tambien en el servidor
 *              (ClienteController.php).
 */

$(function () {

    // Valida que el correo tenga un formato basico correcto
    function correoValido(valor) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valor);
    }

    // Marca un campo como invalido o valido; retorna true si es valido
    function marcarCampo($campo, esValido) {
        $campo.toggleClass('is-invalid', !esValido);
        return esValido;
    }

    // Retorna la fecha de hoy en formato AAAA-MM-DD segun la hora local
    function fechaHoy() {
        const hoy = new Date();
        const mes = String(hoy.getMonth() + 1).padStart(2, '0');
        const dia = String(hoy.getDate()).padStart(2, '0');
        return hoy.getFullYear() + '-' + mes + '-' + dia;
    }

    // Evita el doble envio: la primera vez desactiva el boton y muestra "Enviando...";
    // si el formulario ya se estaba enviando, cancela el segundo envio
    function bloquearEnvio($form, e) {
        if ($form.data('enviando')) {
            e.preventDefault();
            return;
        }
        $form.data('enviando', true);
        const $boton = $form.find('button[type="submit"]');
        $boton.data('texto', $boton.text()).prop('disabled', true).text('Enviando...');
    }

    // Si el navegador muestra la pagina desde su cache (boton Atras), reactiva los botones
    $(window).on('pageshow', function () {
        $('form').each(function () {
            const $boton = $(this).removeData('enviando').find('button[type="submit"]');
            if ($boton.data('texto')) {
                $boton.prop('disabled', false).text($boton.data('texto'));
            }
        });
    });

    /* ---------- Cotizar: zonas segun las tarifas de la empresa ---------- */

    const $empresa = $('#id_empresa');
    const $origen  = $('#zona_origen');
    const $destino = $('#zona_destino');

    // Copia de todas las zonas tal como las dibujo el servidor (con su provincia)
    const todasLasZonas = $origen.find('option[value!=""]').map(function () {
        return {
            id: parseInt(this.value, 10),
            nombre: $(this).text(),
            provincia: $(this).parent('optgroup').attr('label') || ''
        };
    }).get();

    // Retorna las rutas [[origen, destino], ...] de la empresa elegida, o null si no hay empresa
    function rutasDeEmpresa() {
        const rutas = $empresa.find('option:selected').data('rutas');
        return $empresa.val() !== '' && Array.isArray(rutas) ? rutas : null;
    }

    // Vuelve a llenar un select solo con las zonas indicadas, agrupadas por provincia,
    // y conserva la zona elegida si sigue disponible
    function llenarZonas($select, ids, textoVacio) {
        const elegida = parseInt($select.val(), 10);
        $select.empty().append($('<option>', { value: '', text: textoVacio }));

        let $grupo = null;
        todasLasZonas.forEach(function (z) {
            if (ids !== null && ids.indexOf(z.id) === -1) return;
            if (!$grupo || $grupo.attr('label') !== z.provincia) {
                $grupo = $('<optgroup>', { label: z.provincia }).appendTo($select);
            }
            $grupo.append($('<option>', { value: z.id, text: z.nombre }));
        });

        const disponible = ids === null || ids.indexOf(elegida) !== -1;
        $select.val(disponible && elegida ? String(elegida) : '');
        $select.prop('disabled', ids !== null && ids.length === 0);
    }

    // Destino: solo los destinos de la empresa para el origen elegido
    function actualizarDestino() {
        const rutas = rutasDeEmpresa();
        if (rutas === null) {
            llenarZonas($destino, null, 'Elige una zona');
            return;
        }
        const origen = parseInt($origen.val(), 10);
        if (!origen) {
            llenarZonas($destino, [], 'Elige primero el origen');
            return;
        }
        const destinos = rutas.filter(function (r) { return r[0] === origen; })
                              .map(function (r) { return r[1]; });
        llenarZonas($destino, destinos, 'Elige una zona');
    }

    // Origen: solo los origenes de las tarifas activas de la empresa
    function actualizarOrigen() {
        const rutas = rutasDeEmpresa();
        if (rutas === null) {
            llenarZonas($origen, null, 'Elige una zona');
        } else if (rutas.length === 0) {
            llenarZonas($origen, [], 'Esta empresa no tiene rutas con tarifa');
        } else {
            const origenes = rutas.map(function (r) { return r[0]; })
                                  .filter(function (id, i, lista) { return lista.indexOf(id) === i; });
            llenarZonas($origen, origenes, 'Elige una zona');
        }
        actualizarDestino();
    }

    if ($('#formProforma').length) {
        $empresa.on('change', actualizarOrigen);
        $origen.on('change', actualizarDestino);
        actualizarOrigen(); // al cargar, respeta la empresa y zonas que vienen en la URL
    }

    // Valida el formulario de proforma: empresa, origen y destino obligatorios
    $('#formProforma').on('submit', function (e) {
        let valido = true;
        valido = marcarCampo($('#id_empresa'), $('#id_empresa').val() !== '') && valido;
        valido = marcarCampo($('#zona_origen'), $('#zona_origen').val() !== '') && valido;
        valido = marcarCampo($('#zona_destino'), $('#zona_destino').val() !== '') && valido;
        if (!valido) {
            e.preventDefault();
            return;
        }
        bloquearEnvio($(this), e);
    });

    // Valida la busqueda por ruta: ambas zonas son obligatorias
    $('#formRuta').on('submit', function (e) {
        let valido = true;
        valido = marcarCampo($('#origen'), $('#origen').val() !== '') && valido;
        valido = marcarCampo($('#destino'), $('#destino').val() !== '') && valido;
        if (!valido) e.preventDefault();
    });

    // Valida el formulario de solicitud: direcciones y fecha no anterior a hoy
    $('#fecha_mudanza').attr('min', fechaHoy());
    $('#formSolicitud').on('submit', function (e) {
        let valido = true;
        const fecha = $('#fecha_mudanza').val();
        valido = marcarCampo($('#direccion_origen'), $.trim($('#direccion_origen').val()) !== '') && valido;
        valido = marcarCampo($('#direccion_destino'), $.trim($('#direccion_destino').val()) !== '') && valido;
        valido = marcarCampo($('#fecha_mudanza'), fecha !== '' && fecha >= fechaHoy()) && valido;
        if (!valido) {
            e.preventDefault();
            return;
        }
        bloquearEnvio($(this), e);
    });

    // Pide confirmacion antes de cancelar una solicitud
    $('.form-cancelar').on('submit', function (e) {
        const numero = $(this).data('solicitud');
        if (!confirm('¿Cancelar la solicitud #' + numero + '? La empresa recibirá un aviso y no se puede deshacer.')) {
            e.preventDefault();
        }
    });

    // Muestra el texto de la calificacion elegida junto a las estrellas
    const textosEstrellas = {
        1: 'Muy mala', 2: 'Mala', 3: 'Regular', 4: 'Buena', 5: 'Excelente'
    };
    $('.selector-estrellas input').on('change', function () {
        $('.selector-estrellas').removeClass('is-invalid');
        $('#errorEstrellas').addClass('d-none');
        $('#textoEstrellas').text(textosEstrellas[$(this).val()] || '');
    });

    // Valida la resena: calificacion obligatoria y comentario de maximo 500 caracteres
    $('#formResena').on('submit', function (e) {
        let valido = true;
        if ($('.selector-estrellas input:checked').length === 0) {
            $('.selector-estrellas').addClass('is-invalid');
            $('#errorEstrellas').removeClass('d-none');
            valido = false;
        }
        valido = marcarCampo($('#comentario'), $('#comentario').val().length <= 500) && valido;
        if (!valido) e.preventDefault();
    });

    // Cuenta los caracteres usados en los campos que tienen limite
    $('[data-contador]').each(function () {
        const $campo = $(this);
        const $salida = $('#' + $campo.data('contador'));
        const maximo = parseInt($campo.attr('maxlength'), 10);
        function actualizar() {
            $salida.text($campo.val().length + ' / ' + maximo);
        }
        $campo.on('input', actualizar);
        actualizar();
    });

    // Valida el formulario de contacto a soporte
    $('#formContacto').on('submit', function (e) {
        let valido = true;
        const mensaje = $.trim($('#mensaje').val());
        valido = marcarCampo($('#nombre'), $.trim($('#nombre').val()) !== '') && valido;
        valido = marcarCampo($('#correo'), correoValido($('#correo').val())) && valido;
        valido = marcarCampo($('#asunto'), $.trim($('#asunto').val()) !== '') && valido;
        valido = marcarCampo($('#mensaje'), mensaje.length >= 10) && valido;
        if (!valido) e.preventDefault();
    });

    // Quita la marca de error en cuanto el usuario corrige el campo
    $('form').on('input change', '.is-invalid', function () {
        $(this).removeClass('is-invalid');
    });

});
