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

    'horario' => 'lunes a viernes de 12:00 a 19:00, hora de la Ciudad de México',

    'whatsapp' => [
        ['nombre' => 'Joseph Fabrizzio Hernández González', 'numero' => '+52 55 3665 5266'],
        ['nombre' => 'José Ángel Soriano Aguilar', 'numero' => '+52 55 3235 1392'],
    ],

    'prestadores' => [
        'joseph' => 'Joseph Fabrizzio Hernández González',
        'jose' => 'José Ángel Soriano Aguilar',
    ],

    // Valores por defecto de los campos que llena CometaX en el contrato.
    'contrato_defaults' => [
        'ciudad_firma' => env('COMETAX_CIUDAD_FIRMA', 'Ciudad de México'),
        // Solo el RFC de cada prestador (pedido por Joseph el 2026-12-01): régimen fiscal e
        // identificación van vacíos a propósito; las copias de identificación son el Anexo H.
        'p1_rfc' => env('COMETAX_P1_RFC', 'HEGJ050523IS9'),
        'p1_regimen' => env('COMETAX_P1_REGIMEN', ''),
        'p1_id' => env('COMETAX_P1_ID', ''),
        'p2_rfc' => env('COMETAX_P2_RFC', 'SOAA051118T78'),
        'p2_regimen' => env('COMETAX_P2_REGIMEN', ''),
        'p2_id' => env('COMETAX_P2_ID', ''),
        'p_domicilio' => env('COMETAX_DOMICILIO', ''),
    ],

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

    'firma' => [
        // Vigencia del código que se manda al correo para confirmar la firma.
        'otp_minutos' => 15,
        'otp_intentos' => 5,
        // Certificado con el que CometaX sella cada PDF (php artisan cometax:certificado).
        'certificado' => 'firma/cometax-sello.crt',
        'llave' => 'firma/cometax-sello.key',
        'llave_password' => env('COMETAX_SELLO_PASSWORD', ''),
    ],
];
