<?php

/*
 * Datos de negocio de CometaX que usan la contratación en línea, los correos
 * y el portal. Los precios salen del catálogo de planes 2026 (IVA incluido).
 */

return [

    // Buzón oficial: todo lo formal (firmas, solicitudes, avisos) termina aquí.
    'buzon' => env('COMETAX_BUZON', 'contact@cometax.click'),

    // Copias ocultas de cada correo del proceso (separadas por coma). Según los
    // términos: contact@ con copia a los dos prestadores.
    'copias' => array_values(array_filter(array_map('trim', explode(',', (string) env('COMETAX_COPIAS', ''))))),

    'aviso_privacidad' => ['version' => '1.0', 'fecha' => '1 de diciembre de 2026'],

    'horario' => 'lunes a viernes de 12:00 a 19:00, hora de la Ciudad de México',

    'whatsapp' => [
        ['nombre' => 'Joseph Fabrizzio Hernández González', 'numero' => '+52 55 3665 5266'],
        ['nombre' => 'José Ángel Soriano Aguilar', 'numero' => '+52 55 3235 1392'],
    ],

    'prestadores' => [
        'joseph' => 'Joseph Fabrizzio Hernández González',
        'jose' => 'José Ángel Soriano Aguilar',
    ],

    // Cuenta para transferencias (SPEI) de cada prestador. La CLABE va en el .env (el repo es
    // público). Al crear un contrato con transferencia se usa la de quien cobra; si cambia, se
    // informa solo por correo desde el buzón con copia a los dos («Enviar datos de pago»).
    'cuentas' => [
        'joseph' => ['clabe' => env('COMETAX_CLABE_JOSEPH', ''), 'banco' => env('COMETAX_BANCO_JOSEPH', 'Nubank')],
        'jose' => ['clabe' => env('COMETAX_CLABE_JOSE', ''), 'banco' => env('COMETAX_BANCO_JOSE', 'Nubank')],
    ],

    // Valores por defecto de los campos que llena CometaX en el contrato.
    'contrato_defaults' => [
        'ciudad_firma' => env('COMETAX_CIUDAD_FIRMA', 'Ciudad de México'),
        // RFC de cada prestador y RESICO para José Ángel (pedido por Joseph el 2026-12-01).
        // La clave de elector va en COMETAX_P1_ID / COMETAX_P2_ID del .env: el repo es público.
        // Lo que quede vacío sale cancelado con «---» en el documento firmado.
        'p1_rfc' => env('COMETAX_P1_RFC', 'HEGJ050523IS9'),
        'p1_regimen' => env('COMETAX_P1_REGIMEN', ''),
        'p1_id' => env('COMETAX_P1_ID', ''),
        'p2_rfc' => env('COMETAX_P2_RFC', 'SOAA051118T78'),
        'p2_regimen' => env('COMETAX_P2_REGIMEN', 'Régimen Simplificado de Confianza (RESICO)'),
        'p2_id' => env('COMETAX_P2_ID', ''),
        'p_domicilio' => env('COMETAX_DOMICILIO', ''),
    ],

    // Opciones cerradas de los anexos D, E e I del contrato (valor => texto en el formulario).
    'opciones_anexos' => [
        'autoriza' => [
            'T' => 'T · Todo', 'C' => 'C · Cambios y prioridades', 'P' => 'P · Pagos', 'A' => 'A · Accesos', 'D' => 'D · Datos e información',
            'C,P' => 'C,P · Cambios y pagos', 'C,A' => 'C,A · Cambios y accesos', 'C,P,A' => 'C,P,A · Cambios, pagos y accesos',
        ],
        'entornos' => ['P' => 'P · Producción', 'P+Q' => 'P+Q · Producción y pruebas', 'P+Q+D' => 'P+Q+D · y desarrollo'],
        'criticidad' => ['Alta' => 'Alta', 'Media' => 'Media', 'Baja' => 'Baja'],
        'prioridad' => ['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5'],
        'estado' => ['Nuevo' => 'Nuevo', 'Con otro proveedor' => 'En curso con otro proveedor', 'Detenido' => 'Detenido'],
    ],

    // Tribunales competentes del contrato: fijo, el cliente no lo elige ni lo cambia.
    'jurisdiccion' => 'Ciudad de México',

    // Mensualidad con IVA incluido: [precio congelado 6 meses, mes a mes].
    'planes' => [
        'essential' => ['nombre' => 'Essential', 'congelado' => 20000, 'mesames' => 23500],
        'growth' => ['nombre' => 'Growth', 'congelado' => 43000, 'mesames' => 50500],
        'enterprise' => ['nombre' => 'Enterprise', 'congelado' => 61000, 'mesames' => 72000],
    ],

    // Frente de la INE de cada prestador (solo frente). Viven en storage/app/private, no en git;
    // se suben desde el panel (Contratos y firmas). Se mandan con la leyenda del folio al aceptar.
    'ine_prestadores' => [
        'joseph' => 'prestadores/ine-frente-joseph.jpg',
        'jose' => 'prestadores/ine-frente-jose.jpg',
    ],

    // Anexo A: catálogos vigentes. Se suben desde el panel; al enviar cada documento se
    // congela una copia dentro de su carpeta, así un catálogo nuevo no cambia lo ya firmado.
    // 'para' indica en qué documentos va.
    'anexos_catalogo' => [
        'planes' => ['letra' => 'A', 'nombre' => 'Catálogo de planes', 'ruta' => 'anexos/catalogo-planes.pdf', 'para' => ['contrato']],
        'extra' => ['letra' => 'A', 'nombre' => 'Catálogo de servicios extra', 'ruta' => 'anexos/catalogo-servicios-extra.pdf', 'para' => ['contrato', 'orden_servicio']],
    ],

    // Recordatorios automáticos (php artisan cometax:recordatorios, diario a las 10:00 CDMX).
    'recordatorios' => [
        'activos' => (bool) env('COMETAX_RECORDATORIOS', true),
        'cada_dias' => 3,          // espera entre recordatorios al mismo cliente
        'maximo' => 3,             // por documento
        'vencimiento_dias' => 21,  // aviso interno a CometaX antes del fin del plazo
    ],

    'firma' => [
        // Vigencia del código que se manda al correo para confirmar la firma.
        'otp_minutos' => 15,
        'otp_intentos' => 5,
        'otp_fallos_dia' => 10,
        // Certificado con el que CometaX sella cada PDF (php artisan cometax:certificado).
        'certificado' => 'firma/cometax-sello.crt',
        'llave' => 'firma/cometax-sello.key',
        'llave_password' => env('COMETAX_SELLO_PASSWORD', ''),
    ],
];
