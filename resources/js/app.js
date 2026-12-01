import './bootstrap';

// 1. Importar jQuery
import jQuery from 'jquery';

//------global
window.$ = jQuery;
window.jQuery = jQuery;
globalThis.$ = jQuery;
globalThis.jQuery = jQuery;

import Swal from 'sweetalert2';
window.Swal = Swal;

//------------------renovación automática del token CSRF (error 419)-----------------
//---Si la pestaña quedó abierta mucho tiempo (o se inició sesión en otra pestaña)
function obtenerTokenCsrfNuevo() {
    return jQuery
        .ajax({ url: '/csrf-token', method: 'GET', cache: false, __sinReintentoCsrf: true })
        .then((resp) => {
            const token = resp && resp.token;
            if (token) {
                jQuery('meta[name="csrf-token"]').attr('content', token);
                jQuery('input[name="_token"]').val(token);
            }
            return token;
        });
}

function reemplazarTokenEnDatos(data, token) {
    if (!data) return data;
    if (data instanceof FormData) {
        if (data.has('_token')) data.set('_token', token);
        return data;
    }
    if (typeof data === 'string') {
        return data.replace(/(^|&)_token=[^&]*/, '$1_token=' + encodeURIComponent(token));
    }
    if (typeof data === 'object' && '_token' in data) {
        return Object.assign({}, data, { _token: token });
    }
    return data;
}

jQuery.ajaxPrefilter(function (options, originalOptions, jqXHR) {
    if (options.__sinReintentoCsrf) return;
    const complete = options.complete;
    options.complete = null;
    const ctx = options.context || options;

    const dfd = jQuery.Deferred();
    const terminar = (exito, args, xhrFinal) => {
        if (exito) dfd.resolveWith(ctx, args);
        else dfd.rejectWith(ctx, args);
        if (complete) {
            [].concat(complete).forEach((fn) => typeof fn === 'function' && fn.call(ctx, xhrFinal, args[1]));
        }
    };

    jqXHR.done(function (data, status, xhr) {
        terminar(true, arguments, xhr);
    });
    jqXHR.fail(function (xhr) {
        const argsFallo = arguments;
        if (xhr.status !== 419) {
            terminar(false, argsFallo, xhr);
            return;
        }
        obtenerTokenCsrfNuevo()
            .then((token) => {
                if (!token) return terminar(false, argsFallo, xhr);

                const nuevasOpciones = jQuery.extend(true, {}, originalOptions, {
                    __sinReintentoCsrf: true,
                    headers: { 'X-CSRF-TOKEN': token },
                });
                //---los callbacks ya están en el dfd: el reintento no debe volver a llamarlos
                delete nuevasOpciones.success;
                delete nuevasOpciones.error;
                delete nuevasOpciones.complete;
                nuevasOpciones.data = reemplazarTokenEnDatos(originalOptions.data, token);

                jQuery
                    .ajax(nuevasOpciones)
                    .done(function (data, status, xhr2) {
                        terminar(true, arguments, xhr2);
                    })
                    .fail(function (xhr2) {
                        terminar(false, arguments, xhr2);
                    });
            })
            .fail(() => terminar(false, argsFallo, xhr));
    });
    dfd.promise(jqXHR);
});

//------------------sesión vencida en una petición AJAX: llevar al login-----------------
jQuery(document).ajaxError(function (_e, xhr, settings) {
    const sesionVencida = xhr.status === 401 || (xhr.status === 419 && settings.__sinReintentoCsrf);
    if (!sesionVencida || window.__redirigiendoLogin) return;
    window.__redirigiendoLogin = true;
    if (Swal.isVisible()) Swal.close();
    Swal.fire({
        title: 'Tu sesión expiró',
        text: 'Vuelve a iniciar sesión para continuar.',
        icon: 'info',
        iconColor: '#84cc16',
        confirmButtonColor: '#84cc16',
        confirmButtonText: 'Iniciar sesión',
        allowOutsideClick: false,
        allowEscapeKey: false,
        customClass: {
            popup: 'rounded-3xl',
        },
    }).then(() => {
        window.location.href = '/login';
    });
});

//------------------envio de alertas--------------------------------
function mostrarFlashMessages(customFlash = null) {
    //---si viene con un objeto  ajax
    const flash = customFlash || window.__flashMessages || {};
    
    const validationTitle = flash.validationTitle || 'No se pudo actualizar';
    const errorTitle = flash.errorTitle || 'Operación denegada';
    const successTitle = flash.successTitle || '¡Acción Exitosa!';

    //---manejo de errores de validacion
    if (flash.validationErrors && flash.validationErrors.length) {
        Swal.fire({
            title: validationTitle,
            html: Array.isArray(flash.validationErrors) 
                ? flash.validationErrors.join('<br>') 
                : flash.validationErrors,
            icon: 'error',
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Corregir',
            customClass: {
                popup: 'rounded-3xl',
                confirmButton: 'px-10 py-3.5 rounded-2xl font-black uppercase tracking-widest text-xs'
            }
        });
        return;
    }

    //---manejo de errores generales
    if (flash.error) {
        Swal.fire({
            title: errorTitle,
            html: flash.error,
            icon: 'error',
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Entendido',
            customClass: {
                popup: 'rounded-3xl',
                confirmButton: 'px-10 py-3.5 rounded-2xl font-black uppercase tracking-widest text-md'
            }
        });
        return;
    }

    //----manejo de exito
    if (flash.success) {
        const popup = Swal.fire({
            title: successTitle,
            text: flash.success,
            icon: 'success',
            iconColor: '#84cc16',
            timer: 3000,
            showConfirmButton: false,
            customClass: {
                popup: 'rounded-3xl'
            }
        });

        if (flash.redirectTo) {
            popup.then(() => {
                window.location.href = flash.redirectTo;
            });
        }
    }
}

//------------------------cargar los mensajes--------------------
window.mostrarFlashMessages = mostrarFlashMessages;

document.addEventListener('DOMContentLoaded', () => {
    window.setTimeout(() => {
        if (window.Swal) {
            mostrarFlashMessages();
        }
    }, 100);
});

import DataTable from 'datatables.net';
window.DataTable = DataTable;

DataTable.use(jQuery);

import './echo';