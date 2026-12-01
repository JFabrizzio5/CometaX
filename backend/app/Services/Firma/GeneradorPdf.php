<?php

namespace App\Services\Firma;

use App\Models\Contract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Arma los PDF de la contratación:
 *
 * - fuente de fichas y órdenes de servicio (el contrato usa la plantilla ya
 *   firmada por los prestadores);
 * - ejemplares: vista previa, firmado por el cliente y final (aceptado).
 *
 * Cada hoja de un ejemplar firmado lleva al margen la rúbrica del cliente, un
 * pie con folio, «hoja X de N» y un código de hoja, y un QR a /verificar. Al
 * final se anexa la constancia de firma y todo el archivo se sella con el
 * certificado de CometaX, así que cambiar o intercalar hojas se nota tres veces:
 * el lector de PDF marca la firma como alterada, el SHA-256 deja de coincidir
 * con el registrado y los códigos de hoja no cuadran con el folio.
 */
class GeneradorPdf
{
    private const FUENTE = 'dejavusans';

    public function __construct(private SelloCometax $sello) {}

    // ------------------------------------------------------------------ fuente

    /**
     * PDF de una ficha de proyecto u orden de servicio a partir de sus datos.
     *
     * @return array{pdf: string, paginas: int, firma_box: array}
     */
    public function fichaFuente(Contract $c): array
    {
        $pdf = $this->nuevo();
        $pdf->SetMargins(50, 50, 50);
        $pdf->SetAutoPageBreak(true, 70);
        $pdf->AddPage();

        $d = $c->data ?? [];
        $e = fn ($k) => nl2br(e((string) ($d[$k] ?? '')));
        $filas = [];
        foreach ([
            'proyecto' => 'Proyecto o módulo',
            'objetivo' => 'Objetivo',
            'entregables' => 'Entregables',
            'fuera_alcance' => 'Lo que queda fuera',
            'tamano' => 'Tamaño',
            'etapas' => 'Etapas y fechas',
            'fecha_inicio' => 'Inicio',
            'fecha_entrega' => 'Entrega estimada',
            'criterios' => 'Criterios de aceptación',
            'precio' => 'Precio',
            'anticipo' => 'Anticipo',
            'notas' => 'Notas',
        ] as $k => $label) {
            if (filled($d[$k] ?? null)) {
                $filas[] = '<tr><td width="32%" style="color:#666;font-size:8.5pt;">'.e($label).'</td><td width="68%" style="font-size:9.5pt;">'.$e($k).'</td></tr>';
            }
        }

        $marco = $c->kind === 'orden_servicio'
            ? 'Servicio extra: el precio no incluye IVA, que se agrega. Se paga con 50 % de anticipo al firmar esta orden y el resto contra entregas, salvo landing pages (una sola exhibición).'
            : 'Proyecto dentro del cupo del plan contratado.';

        $html = $this->cabeceraHtml($c->kindLabel(), $c->folio)
            .'<p style="font-size:9pt;color:#444;">Cliente: <b>'.e($c->client->name).'</b>'
            .($c->dato('contrato_folio') ? ' · Contrato: <b>'.e($c->dato('contrato_folio')).'</b>' : '').'</p>'
            .'<table cellpadding="5" border="0" style="border-top:1px solid #ddd;">'.implode('', $filas).'</table>'
            .'<p style="font-size:8.5pt;color:#555;">'.e($marco).' Este documento forma parte del contrato de prestación de servicios entre las partes y se rige por él y por los Términos y condiciones vigentes. Lo que no esté aquí queda fuera de alcance; cualquier cambio de enfoque es un proyecto nuevo.</p>';

        $pdf->SetFont(self::FUENTE, '', 9);
        $pdf->writeHTML($html, true, false, true, false, '');

        // Bloque de firmas dibujado a mano para conocer la posición exacta.
        if ($pdf->GetY() > $pdf->getPageHeight() - 190) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY() + 20;
        $pdf->SetFont(self::FUENTE, 'B', 10);
        $pdf->Text(50, $y, 'FIRMAS');
        $y += 20;
        $box = [$pdf->getPage(), 55, $y, 215, 60];

        $pdf->SetDrawColor(60, 60, 60);
        $pdf->Line(50, $y + 64, 280, $y + 64);
        $pdf->Line(332, $y + 64, 562, $y + 64);
        $pdf->SetFont(self::FUENTE, 'B', 9);
        $pdf->Text(50, $y + 70, 'EL CLIENTE');
        $pdf->Text(332, $y + 70, 'COMETAX');
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->Text(50, $y + 82, 'Firma electrónica en el portal (ver constancia)');
        $pdf->Text(332, $y + 82, 'Aceptación electrónica de LOS PRESTADORES (ver constancia)');

        // Output() destruye el objeto: contar hojas antes.
        $paginas = $pdf->getNumPages();

        return ['pdf' => $pdf->Output('', 'S'), 'paginas' => $paginas, 'firma_box' => $box];
    }

    // --------------------------------------------------------------- ejemplares

    /**
     * @param  'vista_previa'|'para_firmar'|'firmado'|'final'  $modo
     * @return array{pdf: string, paginas: int, codigos: array<int, string>}
     */
    public function ejemplar(Contract $c, string $modo, array $bitacora = []): array
    {
        $pdf = $this->nuevo();
        $pdf->SetAutoPageBreak(false, 0);

        $fuente = Storage::disk('local')->get($c->source_path);
        $hojasFuente = $pdf->setSourceFile(StreamReader::createByString($fuente));
        $layout = $c->kind === 'contrato' ? $c->template?->layoutMap() : null;
        $firmaBox = $layout['firma_cliente'] ?? $c->dato('_firma_box');
        $firmaPng = in_array($modo, ['firmado', 'final'], true) && $c->signature_path ? Storage::disk('local')->get($c->signature_path) : null;
        $valores = $layout ? $this->valoresDeCampos($c, $modo) : [];

        for ($i = 1; $i <= $hojasFuente; $i++) {
            $tpl = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);

            if ($layout) {
                // Los campos vacíos se cancelan con «---» para que nadie los llene después (también en
                // la vista previa, así el cliente ve cómo queda). La fecha de firma se llena al firmar.
                $cancelar = in_array($modo, ['firmado', 'final'], true) ? [] : ['fecha_firma'];
                $this->estamparCampos($pdf, $layout['campos'], $valores, $i, $cancelar);
            }
            if ($firmaPng && $firmaBox && (int) $firmaBox[0] === $i) {
                [, $x, $y, $w, $h] = $firmaBox;
                $pdf->Image('@'.$firmaPng, $x, $y, $w, $h, 'PNG', '', '', true, 300, '', false, false, 0, 'CM');
            }
            $notaPago = $layout['nota_pago'] ?? null;
            if ($notaPago && $notaPago[0] === $i && $c->dato('metodo') === 'transferencia') {
                $pdf->SetFont(self::FUENTE, 'I', 5.6);
                $pdf->SetTextColor(90, 30, 30);
                $pdf->SetXY($notaPago[1], $notaPago[2]);
                $nota = $c->dato('cobra') === 'ambos'
                    ? 'Pagos a las cuentas de los dos prestadores ('.$c->dato('reparto', '50 % a cada uno').'); factura quien recibe cada pago. Cambios de cuenta: solo por correo de '.config('cometax.buzon').', nunca por WhatsApp.'
                    : 'Si la cuenta cambia, se informa solo por correo desde '.config('cometax.buzon').' con copia a los dos prestadores. Cambios por WhatsApp o llamada no son válidos.';
                $pdf->Cell($notaPago[3], $notaPago[4], $nota, 0, 0, 'L', false, '', 1);
                $pdf->SetTextColor(0, 0, 0);
            }
            $this->estamparTestigo($pdf, $c, $modo, $layout, $i);
            $nombreBox = $layout['firma_cliente_nombre'] ?? null;
            if (in_array($modo, ['firmado', 'final'], true) && $nombreBox && $nombreBox[0] === $i) {
                $pdf->SetFont(self::FUENTE, '', 7);
                $pdf->SetTextColor(15, 23, 80);
                $pdf->SetXY($nombreBox[1], $nombreBox[2]);
                $pdf->Cell($nombreBox[3], $nombreBox[4], implode(' · ', array_filter([$c->signer_name, $c->dato('cli_cargo'), $c->dato('cli_nombre')])), 0, 0, 'C', false, '', 1);
                $pdf->SetTextColor(0, 0, 0);
            }
        }

        // Contrato con plantilla sin mapa de campos: los datos van en una hoja anexa.
        if ($c->kind === 'contrato' && ! $layout) {
            $this->hojaDeDatos($pdf, $c);
        }

        // Anexo G: los términos vigentes van dentro del documento y se rubrican al margen
        // como el resto de las hojas (la vista previa no los lleva: se leen en su propio paso).
        if ($modo !== 'vista_previa') {
            $this->anexarCatalogos($pdf, $c);
            $this->anexarTerminos($pdf, $c);
        }

        if (in_array($modo, ['firmado', 'final'], true)) {
            $this->constancia($pdf, $c, $modo, $bitacora, $firmaPng);
        }

        $codigos = $this->estamparHojas($pdf, $c, $modo, $firmaPng);

        $pdf->SetTitle($c->kindLabel().' '.$c->folio);
        $pdf->SetSubject($modo === 'final' ? 'Ejemplar final firmado y aceptado' : ($modo === 'firmado' ? 'Ejemplar firmado por el cliente' : 'Vista previa'));

        if (in_array($modo, ['firmado', 'final'], true) && $this->sello->disponible()) {
            $cred = $this->sello->credenciales();
            $pdf->setSignature($cred['cert'], $cred['key'], $cred['password'], '', 2, [
                'Name' => 'CometaX',
                'Location' => 'cometax.click',
                'Reason' => 'Integridad del documento '.$c->folio,
                'ContactInfo' => config('cometax.buzon'),
            ]);
        }

        $paginas = $pdf->getNumPages(); // Output() destruye el objeto

        return ['pdf' => $pdf->Output('', 'S'), 'paginas' => $paginas, 'codigos' => $codigos];
    }

    /**
     * Línea «TESTIGO (OPCIONAL)»: con testigo lleva su firma y su nombre; sin testigo se cancela
     * en el ejemplar firmado para que nadie la llene después. En la vista previa queda en blanco.
     */
    private function estamparTestigo(Fpdi $pdf, Contract $c, string $modo, ?array $layout, int $pagina): void
    {
        $box = $layout['firma_testigo'] ?? null;
        $nombreBox = $layout['firma_testigo_nombre'] ?? null;
        // Con PDF subido, el testigo (si lo hubo) firmó en papel: se respeta lo que trae ese PDF.
        if (! $box || (int) $box[0] !== $pagina || ! in_array($modo, ['firmado', 'final'], true) || $c->signature_method === 'pdf') {
            return;
        }
        $testigo = $c->dato('_testigo');
        $png = ! empty($testigo['path']) && Storage::disk('local')->exists($testigo['path']) ? Storage::disk('local')->get($testigo['path']) : null;
        [, $x, $y, $w, $h] = $box;

        if ($png) {
            $pdf->Image('@'.$png, $x, $y, $w, $h, 'PNG', '', '', true, 300, '', false, false, 0, 'CM');
        } else {
            $pdf->SetFont(self::FUENTE, '', 9);
            $pdf->SetTextColor(110, 110, 110);
            $pdf->SetXY($x, $y + $h - 16);
            $pdf->Cell($w, 14, '-------------------- Sin testigo --------------------', 0, 0, 'C');
        }
        if ($nombreBox) {
            $pdf->SetFont(self::FUENTE, '', 7);
            $pdf->SetTextColor(15, 23, 80);
            $pdf->SetXY($nombreBox[1], $nombreBox[2]);
            $pdf->Cell($nombreBox[3], $nombreBox[4], $png ? (string) $testigo['nombre'] : '---', 0, 0, 'C', false, '', 1);
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Rótulo del anexo arriba de la hoja, sobre fondo blanco para que se lea en cualquier diseño. */
    private function rotuloAnexo(Fpdi $pdf, string $texto): void
    {
        $pdf->SetFont(self::FUENTE, 'B', 6.5);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(36, 4, $pdf->GetStringWidth($texto) + 8, 11, 'F');
        $pdf->SetTextColor(124, 58, 237);
        $pdf->Text(40, 12, $texto);
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Anexo A: copias congeladas de los catálogos, con su rótulo en cada hoja. */
    private function anexarCatalogos(Fpdi $pdf, Contract $c): void
    {
        foreach ((array) $c->dato('_anexos', []) as $a) {
            if (! Storage::disk('local')->exists($a['path'])) {
                continue;
            }
            try {
                $n = $pdf->setSourceFile(StreamReader::createByString(Storage::disk('local')->get($a['path'])));
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            for ($i = 1; $i <= $n; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                $this->rotuloAnexo($pdf, 'ANEXO '.$a['letra'].' del '.mb_strtolower($c->kindLabel()).' '.$c->folio.' · '.$a['nombre'].' · hoja '.$i.' de '.$n);
            }
        }
    }

    /** Términos y condiciones del documento, página por página, con su rótulo de anexo. */
    private function anexarTerminos(Fpdi $pdf, Contract $c): void
    {
        $t = $c->termsVersion;
        if (! $t || ! Storage::disk('local')->exists($t->file_path)) {
            return;
        }

        try {
            $n = $pdf->setSourceFile(StreamReader::createByString(Storage::disk('local')->get($t->file_path)));
        } catch (\Throwable $e) {
            report($e); // un PDF que FPDI no lea no debe impedir firmar; la huella va en la constancia

            return;
        }

        for ($i = 1; $i <= $n; $i++) {
            $tpl = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);
            $this->rotuloAnexo($pdf, 'ANEXO G del '.mb_strtolower($c->kindLabel()).' '.$c->folio.' · Términos y condiciones v'.$t->version.' · hoja '.$i.' de '.$n);
        }
    }

    /**
     * Anexo H de LOS PRESTADORES: el frente de la INE de cada uno con la leyenda
     * «Copia exclusiva para el contrato…» escrita encima sin tapar foto ni datos.
     * Devuelve null si falta alguna de las imágenes.
     */
    public function identificacionesPrestadores(Contract $c): ?string
    {
        $rutas = config('cometax.ine_prestadores');
        foreach ($rutas as $r) {
            if (! Storage::disk('local')->exists($r)) {
                return null;
            }
        }

        $pdf = $this->nuevo();
        $pdf->SetMargins(50, 45, 50);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();
        $leyenda = 'Copia exclusiva para el contrato CometaX núm. '.$c->folio.' — fecha '.now('America/Mexico_City')->format('d/m/Y');

        $pdf->SetFont(self::FUENTE, 'B', 15);
        $pdf->Text(50, 45, 'ANEXO H · IDENTIFICACIONES DE LOS PRESTADORES');
        $pdf->SetFont(self::FUENTE, '', 8.5);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->Text(50, 66, $c->kindLabel().' '.$c->folio.' · '.$c->client->name.' · Solo el frente de cada credencial.');
        $pdf->SetTextColor(0, 0, 0);

        $y = 95;
        foreach (config('cometax.prestadores') as $clave => $nombre) {
            $img = Storage::disk('local')->get($rutas[$clave]);
            [$w, $h] = getimagesizefromstring($img);
            $ancho = 330;
            $alto = $ancho * $h / $w;

            $pdf->SetFont(self::FUENTE, 'B', 10);
            $pdf->Text(50, $y, $nombre);
            $pdf->Image('@'.$img, 50, $y + 16, $ancho, $alto, '', '', '', true, 300);

            // Leyenda en diagonal, tenue, encima de la copia (no tapa la lectura de los datos).
            $pdf->StartTransform();
            $pdf->SetAlpha(0.24);
            $pdf->Rotate(14, 50 + $ancho / 2, $y + 16 + $alto / 2);
            $pdf->SetFont(self::FUENTE, 'B', 7.2);
            $pdf->SetTextColor(200, 30, 30);
            $pdf->SetXY(50, $y + 16 + $alto / 2 - 8);
            $pdf->Cell($ancho, 16, $leyenda, 0, 0, 'C');
            $pdf->StopTransform();
            $pdf->SetAlpha(1);

            // Y completa debajo de la imagen.
            $pdf->SetFont(self::FUENTE, 'B', 8.5);
            $pdf->SetTextColor(200, 30, 30);
            $pdf->Text(50, $y + 22 + $alto, '«'.$leyenda.'»');
            $pdf->SetTextColor(0, 0, 0);

            $y += $alto + 60;
        }

        $pdf->SetFont(self::FUENTE, '', 6.5);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Text(50, $pdf->getPageHeight() - 30, 'Estas copias solo sirven para identificar a LOS PRESTADORES en el contrato '.$c->folio.'. Cualquier otro uso no está autorizado.');
        $pdf->SetTitle('Anexo H · Identificaciones de los prestadores · '.$c->folio);

        if ($this->sello->disponible()) {
            $cred = $this->sello->credenciales();
            $pdf->setSignature($cred['cert'], $cred['key'], $cred['password'], '', 2, ['Name' => 'CometaX', 'Reason' => 'Anexo H del contrato '.$c->folio]);
        }

        return $pdf->Output('', 'S');
    }

    /** Código de una hoja: amarra folio, número de hoja, total y la firma usada. */
    public static function codigoHoja(Contract $c, string $modo, int $hoja, int $total): string
    {
        $base = implode('|', [$c->folio, $modo, $hoja, $total, $c->source_sha256, $c->signature_sha256 ?? $c->uploaded_pdf_sha256]);
        $h = strtoupper(substr(hash_hmac('sha256', $base, (string) config('app.key')), 0, 10));

        return substr($h, 0, 5).'-'.substr($h, 5);
    }

    // ------------------------------------------------------------------ piezas

    private function nuevo(): Fpdi
    {
        $pdf = new Fpdi('P', 'pt', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('CometaX · cometax.click');
        $pdf->SetAuthor('CometaX');
        $pdf->setFontSubsetting(true);

        return $pdf;
    }

    private function cabeceraHtml(string $titulo, string $folio): string
    {
        return '<table cellpadding="0" border="0"><tr>'
            .'<td width="60%"><span style="font-size:17pt;font-weight:bold;letter-spacing:2px;">COMETAX</span><br><span style="font-size:8pt;color:#777;">cometax.click</span></td>'
            .'<td width="40%" align="right" style="font-size:8pt;color:#777;">Folio <b style="color:#111;">'.e($folio).'</b></td>'
            .'</tr></table><hr style="color:#ccc;"><h2 style="font-size:15pt;">'.e(mb_strtoupper($titulo)).'</h2>';
    }

    /** @return array<string, string|bool> */
    private function valoresDeCampos(Contract $c, string $modo): array
    {
        $d = $c->data ?? [];
        $v = [];

        foreach ($d as $k => $val) {
            if (is_scalar($val) && ! str_starts_with($k, '_')) {
                $v[$k] = (string) $val;
            }
        }

        $v['contrato_num'] = $c->folio;
        $v['jurisdiccion'] = config('cometax.jurisdiccion'); // fijo en todo contrato, sin importar lo guardado
        $v['fecha_firma'] = $c->signed_at ? $c->signed_at->timezone('America/Mexico_City')->format('d/m/Y') : '';
        if (filled($d['plan_mensualidad'] ?? null)) {
            $v['plan_mensualidad'] = '$'.number_format((float) $d['plan_mensualidad'], 2).' '.($d['moneda'] ?? 'MXN');
        }
        if (filled($d['extra_precio'] ?? null) && is_numeric($d['extra_precio'])) {
            $v['extra_precio'] = '$'.number_format((float) $d['extra_precio'], 2).' '.($d['moneda'] ?? 'MXN').' + IVA';
        }
        foreach (['plan_inicio', 'plan_hasta', 'cli_escritura_fecha'] as $f) {
            if (filled($d[$f] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d[$f])) {
                $v[$f] = Carbon::parse($d[$f])->format('d/m/Y');
            }
        }

        $casillas = [
            'cli_tipo' => ['moral' => 'cli_moral', 'fisica' => 'cli_fisica'],
            'plan' => ['essential' => 'plan_essential', 'growth' => 'plan_growth', 'enterprise' => 'plan_enterprise'],
            'modalidad' => ['congelado' => 'mod_congelado', 'mesames' => 'mod_mesames'],
            'pago' => ['prepago' => 'pago_prepago', '30' => 'pago_30'],
            'cobra' => ['joseph' => 'cobra_joseph', 'jose' => 'cobra_jose'],
            'metodo' => ['transferencia' => 'metodo_transferencia', 'efectivo' => 'metodo_efectivo', 'otro' => 'metodo_otro'],
            'factura' => ['si' => 'factura_si', 'no' => 'factura_no'],
            'portafolio' => ['si' => 'portafolio_si', 'no' => 'portafolio_no'],
            'anexo_f' => ['si' => 'anexo_f_si', 'no' => 'anexo_f_no'],
            'sensibles' => ['si' => 'sensibles_si', 'no' => 'sensibles_no', 'nosabe' => 'sensibles_nosabe'],
        ];
        foreach ($casillas as $campo => $opciones) {
            foreach ($opciones as $valor => $nombre) {
                $v[$nombre] = (string) ($d[$campo] ?? '') === (string) $valor;
            }
        }
        // Transferencia sin cuenta fija todavía: se remite al correo formal (nunca WhatsApp).
        if (($d['metodo'] ?? '') === 'transferencia' && blank($d['pago_clabe'] ?? null)) {
            $v['pago_clabe'] = 'Se notifica por correo tras la firma';
            $v['pago_banco'] = 'Solo por correo de contact@ (no WhatsApp)';
        }

        if (($d['cobra'] ?? '') === 'ambos') {
            $v['cobra_joseph'] = true;
            $v['cobra_jose'] = true;
        }

        $contrata = (string) ($d['contrata'] ?? '');
        $v['contrata_plan'] = in_array($contrata, ['plan', 'ambos'], true);
        $v['contrata_extra'] = in_array($contrata, ['extra', 'ambos'], true);

        $metodoFirma = in_array($modo, ['firmado', 'final'], true) ? $c->signature_method : null;
        $v['firma_plataforma'] = $metodoFirma === 'trazo';
        $v['firma_escaneada'] = $metodoFirma === 'pdf';

        return $v;
    }

    /**
     * @param  array<int, string>|null  $cancelarVacios  null = no cancelar; lista = cancelar todos menos esos
     */
    private function estamparCampos(Fpdi $pdf, array $campos, array $valores, int $pagina, ?array $cancelarVacios = null): void
    {
        $pdf->SetTextColor(15, 23, 80);

        foreach ($campos as $nombre => [$p, $x, $y, $w, $h, $tipo]) {
            if ($p !== $pagina) {
                continue;
            }
            $vacio = $tipo === 't' && trim((string) ($valores[$nombre] ?? '')) === '';
            if ($vacio && $cancelarVacios !== null && ! in_array($nombre, $cancelarVacios, true)) {
                $pdf->SetFont(self::FUENTE, '', 8);
                $pdf->SetTextColor(110, 110, 110);
                $pdf->SetXY($x + 2, $y);
                $pdf->Cell($w - 4, min($h, 18), '---', 0, 0, 'L', false, '', 0, false, 'T', 'C');
                $pdf->SetTextColor(15, 23, 80);

                continue;
            }
            if (! array_key_exists($nombre, $valores)) {
                continue;
            }
            $val = $valores[$nombre];

            if ($tipo === 'c') {
                if ($val === true) {
                    $pdf->SetFont(self::FUENTE, 'B', 8);
                    $pdf->SetXY($x - 0.5, $y - 1);
                    $pdf->Cell($w + 1, $h + 1, '✕', 0, 0, 'C');
                }

                continue;
            }

            $texto = trim((string) $val);
            if ($texto === '') {
                continue;
            }

            if ($h > 30) { // texto largo (condiciones particulares)
                $pdf->SetFont(self::FUENTE, '', 7.5);
                $pdf->SetXY($x + 2, $y + 2);
                $pdf->MultiCell($w - 4, $h - 4, $texto, 0, 'L', false, 1, '', '', true, 0, false, true, $h - 4, 'T', true);

                continue;
            }

            $size = 8.5;
            $pdf->SetFont(self::FUENTE, '', $size);
            while ($pdf->GetStringWidth($texto) > $w - 5 && $size > 5) {
                $size -= 0.5;
                $pdf->SetFont(self::FUENTE, '', $size);
            }
            $pdf->SetXY($x + 2, $y);
            $pdf->Cell($w - 4, $h, $texto, 0, 0, 'L', false, '', 1, false, 'T', 'C');
        }

        $pdf->SetTextColor(0, 0, 0);
    }

    private function hojaDeDatos(Fpdi $pdf, Contract $c): void
    {
        $pdf->SetMargins(50, 50, 50);
        $pdf->AddPage('P', 'LETTER');
        $filas = '';
        foreach (($c->data ?? []) as $k => $v) {
            if (is_scalar($v) && filled($v) && ! str_starts_with($k, '_')) {
                $filas .= '<tr><td width="35%" style="color:#666;">'.e(str_replace('_', ' ', $k)).'</td><td width="65%">'.e((string) $v).'</td></tr>';
            }
        }
        $pdf->SetFont(self::FUENTE, '', 8.5);
        $pdf->writeHTML($this->cabeceraHtml('Datos de la carátula', $c->folio)
            .'<p style="font-size:8.5pt;color:#555;">Datos capturados por EL CLIENTE en el portal. Forman parte de la Carátula del contrato.</p>'
            .'<table cellpadding="4" border="0">'.$filas.'</table>', true, false, true, false, '');
    }

    private function constancia(Fpdi $pdf, Contract $c, string $modo, array $bitacora, ?string $firmaPng): void
    {
        $tz = 'America/Mexico_City';
        $f = fn ($dt) => $dt ? $dt->copy()->timezone($tz)->format('d/m/Y H:i:s').' (CDMX) · '.$dt->copy()->utc()->format('Y-m-d H:i:s').' UTC' : '—';
        $fila = fn ($k, $v) => '<tr><td width="30%" style="color:#666;">'.e($k).'</td><td width="70%">'.$v.'</td></tr>';
        $mono = fn ($v) => '<span style="font-family:courier;font-size:7pt;">'.e((string) $v).'</span>';

        $pdf->SetMargins(45, 45, 45);
        $pdf->SetAutoPageBreak(true, 60);
        $pdf->AddPage('P', 'LETTER');

        $ids = collect($c->identity_files ?? [])->map(fn ($i) => e($i['nombre']).'<br>'.$mono('SHA-256 '.$i['sha256']))->implode('<br>');
        // Desde dic-2026 la INE no se sube: se captura la clave y la copia viaja por correo.
        $evento = fn (string $nombre) => collect($bitacora)->firstWhere('event', $nombre);
        if ($ids === '' && $c->dato('cli_id')) {
            $recibida = $evento('ine_del_cliente_recibida_por_correo');
            $ids = e($c->dato('cli_id')).'<br><span style="font-size:7.5pt;color:#555;">Copia entregada por correo a '.e(config('cometax.buzon')).' (no se guarda en el portal)'
                .($recibida ? '; recepción confirmada por '.e($recibida->actor_name).' el '.$f($recibida->created_at) : '; pendiente de confirmar por CometaX').'.</span>';
        }
        $enviada = $evento('ine_de_prestadores_enviada_por_correo');
        $terms = $c->termsVersion;
        $verificar = route('verify.show', ['folio' => $c->folio]);

        $qr = (new \TCPDF2DBarcode($c->urlVerificacion(), 'QRCODE,M'))->getBarcodePngData(4, 4, [0, 0, 0]);
        $html = $this->cabeceraHtml('Constancia de firma electrónica', $c->folio)
            .'<table cellpadding="4"><tr><td width="78%"><p style="font-size:8.5pt;color:#444;">Esta constancia es parte integrante del documento y registra cómo, cuándo y por quién se firmó. Se genera automáticamente en el portal de CometaX.</p>'
            .'<p style="font-size:8.5pt;"><b>QR del contrato completo:</b> lleva a la página que muestra su estado, sus anexos, las huellas SHA-256 registradas y si la bitácora está íntegra. Cada hoja trae además su propio QR.</p></td>'
            .'<td width="22%" align="right"><img src="@'.base64_encode($qr).'" width="90" height="90"></td></tr></table>'

            .'<h4>1. Documento</h4><table cellpadding="3" style="font-size:8.5pt;">'
            .$fila('Tipo', e($c->kindLabel()))
            .$fila('Título', e($c->title))
            .$fila('Hojas del documento enviado', (string) $c->source_pages)
            .$fila('Huella del documento enviado', $mono('SHA-256 '.$c->source_sha256))
            .($terms ? $fila('Términos y condiciones', 'Versión '.e($terms->version).' · incluidos como Anexo G de este documento'
                .(($leidos = $evento('terminos_leidos')) ? '<br>Leídos completos y aceptados por el firmante antes de capturar sus datos, el '.$f($leidos->created_at).' ('.(int) ($leidos->details['segundos_leyendo'] ?? 0).' s de lectura)' : '')
                .'<br>'.$mono('SHA-256 '.$terms->sha256)) : '')
            .collect((array) $c->dato('_anexos', []))->map(fn ($a) => $fila('Anexo '.$a['letra'].' · '.$a['nombre'], 'Incluido en este documento<br>'.$mono('SHA-256 '.$a['sha256'])))->implode('')
            .$fila('Enviado al cliente', $f($c->sent_at))
            .'</table>'

            .'<h4>2. Firmante</h4><table cellpadding="3" style="font-size:8.5pt;">'
            .$fila('Nombre', e($c->signer_name))
            .$fila('Cargo', e((string) $c->dato('cli_cargo', '—')))
            .$fila('Cliente', e((string) $c->dato('cli_nombre', $c->client->name)).($c->dato('cli_rfc') ? ' · RFC '.e($c->dato('cli_rfc')) : ''))
            .$fila('Correo de la cuenta', e($c->signer_email).($c->signer?->email_verified_at ? ' · verificado el '.$c->signer->email_verified_at->timezone($tz)->format('d/m/Y') : ''))
            .$fila('Identificación', $ids ?: '—')
            .'</table>'

            .'<h4>3. Firma</h4><table cellpadding="3" style="font-size:8.5pt;">'
            .$fila('Método', $c->signature_method === 'trazo' ? 'Firma autógrafa trazada en el portal (mouse, trackpad o pantalla táctil)' : 'PDF firmado por el cliente y subido al portal')
            .($c->signature_sha256 ? $fila('Huella de la firma', $mono('SHA-256 '.$c->signature_sha256)) : '')
            .($c->uploaded_pdf_sha256 ? $fila('Huella del PDF subido', $mono('SHA-256 '.$c->uploaded_pdf_sha256)) : '')
            .$fila('Código al correo', 'Enviado '.$f($c->otp_sent_at).'<br>Confirmado '.$f($c->otp_verified_at))
            .$fila('Firmado', $f($c->signed_at))
            .$fila('Dirección IP', e((string) $c->signer_ip))
            .$fila('Navegador', '<span style="font-size:7pt;">'.e((string) $c->signer_user_agent).'</span>')
            .'</table>';

        if ($firmaPng) {
            $html .= '<p style="font-size:8pt;color:#666;">Firma registrada:</p><img src="@'.base64_encode($firmaPng).'" height="55">';
        }
        $testigo = $c->dato('_testigo');
        if (isset($c->template?->layoutMap()['firma_testigo']) && $c->kind === 'contrato') {
            $html .= '<table cellpadding="3" style="font-size:8.5pt;">'
                .$fila('Testigo', match (true) {
                    ! empty($testigo['nombre']) => e($testigo['nombre']).' · firmó en el mismo acto, en el portal, junto al firmante<br>'.$mono('SHA-256 '.$testigo['sha256']),
                    $c->signature_method === 'pdf' => 'El que aparezca firmado en el PDF que subió el cliente, si lo hay',
                    default => 'Sin testigo (es opcional; la línea quedó cancelada)',
                })
                .'</table>';
        }

        $html .= '<h4>4. Consentimiento</h4><p style="font-size:8pt;">'.nl2br(e((string) $c->dato('_consentimiento', '—'))).'</p>'

            .'<h4>5. Aceptación de CometaX</h4><table cellpadding="3" style="font-size:8.5pt;">'
            .($modo === 'final' && $c->accepted_at
                ? $fila('Aceptado por', e($c->acceptedBy?->name ?? 'CometaX').' en nombre de LOS PRESTADORES').$fila('Fecha', $f($c->accepted_at)).$fila('Dirección IP', e((string) $c->accepted_ip))
                    .($enviada ? $fila('Identificaciones de LOS PRESTADORES', (! empty($enviada->details['sha256'])
                        ? 'Frente de ambas INE con la leyenda del folio, adjunto al correo de aceptación a '.e((string) ($enviada->details['a'] ?? $c->signer_email)).'<br>'.$mono('SHA-256 '.$enviada->details['sha256'])
                        : 'Copia enviada por correo a '.e((string) ($enviada->details['a'] ?? $c->signer_email)).' el '.$f($enviada->created_at))) : '')
                : $fila('Estado', 'Pendiente de revisión y aceptación por CometaX'))
            .'</table>';

        if ($bitacora) {
            $html .= '<h4>6. Bitácora</h4><table cellpadding="2" style="font-size:7pt;"><tr style="color:#666;"><td width="24%">Fecha (UTC)</td><td width="22%">Evento</td><td width="22%">Quién · IP</td><td width="32%">Hash encadenado</td></tr>';
            foreach ($bitacora as $ev) {
                $html .= '<tr><td>'.e($ev->created_at->copy()->utc()->format('Y-m-d H:i:s')).'</td><td>'.e(str_replace('_', ' ', $ev->event)).'</td><td>'.e(($ev->actor_name ?? $ev->actor_type).' · '.($ev->ip ?? '—')).'</td><td>'.$mono(substr($ev->hash, 0, 32)).'</td></tr>';
            }
            $html .= '</table>';
        }

        $huella = $this->sello->huella();
        $html .= '<h4>7. Cómo verificar este documento</h4><p style="font-size:8pt;">'
            .'a) Cada hoja lleva al pie el folio, su número, el total de hojas y un código de hoja; los códigos se validan en <b>'.e($verificar).'</b> o con el QR de cada hoja. Una hoja cambiada o intercalada no tiene código válido o rompe la numeración.<br>'
            .'b) El archivo completo se puede subir en esa misma página: su huella SHA-256 debe coincidir exactamente con la registrada. Cualquier cambio, por mínimo que sea, cambia la huella.<br>'
            .'c) El PDF está sellado digitalmente por CometaX'.($huella ? ' (certificado con huella SHA-256 '.$mono($huella).')' : '').'. Abierto en Adobe Acrobat Reader, el panel de firmas avisa si el documento se modificó después del sello.<br>'
            .'d) La huella del ejemplar y el último hash de la bitácora se enviaron por correo al firmante y al buzón de CometaX en el momento de la firma.</p>'
            .'<p style="font-size:7.5pt;color:#666;">Firma electrónica (no avanzada) acordada por las partes. Fundamento: artículos 89, 89 bis, 90, 90 bis, 93 y 93 bis del Código de Comercio (mensajes de datos, atribución, forma escrita e integridad); 1803 y 1834 bis del Código Civil Federal (consentimiento expreso por medios electrónicos); y la cláusula de firma e identificación de los firmantes del contrato. Las partes conservan este mensaje de datos en los términos del artículo 49 del Código de Comercio.</p>';

        $pdf->SetFont(self::FUENTE, '', 8.5);
        $pdf->writeHTML($html, true, false, true, false, '');
        // Sin QR grande aquí: cada hoja ya trae el suyo y este caía solo en una hoja nueva.

        $pdf->SetAutoPageBreak(false, 0);
    }

    /** Pie, código y QR de cada hoja; rúbrica al margen si hay firma trazada. */
    private function estamparHojas(Fpdi $pdf, Contract $c, string $modo, ?string $firmaPng): array
    {
        $total = $pdf->getNumPages();
        $codigos = [];

        for ($i = 1; $i <= $total; $i++) {
            $pdf->setPage($i);
            // setPage() restaura márgenes y salto automático de esa hoja: sin esto
            // el QR del pie abre hojas en blanco al final del documento.
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetMargins(0, 0, 0);
            $w = $pdf->getPageWidth();
            $h = $pdf->getPageHeight();

            if ($modo === 'para_firmar') {
                $pdf->SetFont(self::FUENTE, '', 6);
                $pdf->SetTextColor(70, 70, 70);
                $pdf->Text(40, $h - 15, $c->folio.' · Hoja '.$i.' de '.$total.' · Para firma de EL CLIENTE · Huella del original '.substr((string) $c->source_sha256, 0, 16).'…');
                $pdf->SetTextColor(0, 0, 0);

                continue;
            }

            if ($modo === 'vista_previa') {
                $pdf->SetAlpha(0.12);
                $pdf->StartTransform();
                $pdf->Rotate(35, $w / 2, $h / 2);
                $pdf->SetFont(self::FUENTE, 'B', 64);
                $pdf->SetTextColor(124, 58, 237);
                $pdf->Text($w / 2 - 230, $h / 2 - 30, 'VISTA PREVIA');
                $pdf->StopTransform();
                $pdf->SetAlpha(1);
                $pdf->SetTextColor(124, 58, 237);
                $pdf->SetFont(self::FUENTE, 'B', 6.5);
                $pdf->Text(40, $h - 14, 'VISTA PREVIA SIN VALOR · '.$c->folio.' · Hoja '.$i.' de '.$total.' · Aún no está firmada por el cliente');
                $pdf->SetTextColor(0, 0, 0);

                continue;
            }

            $codigo = self::codigoHoja($c, $modo, $i, $total);
            $codigos[$i] = $codigo;
            $url = route('verify.show', ['folio' => $c->folio, 'codigo' => $codigo]);

            $pdf->SetFont(self::FUENTE, '', 6);
            $pdf->SetTextColor(70, 70, 70);
            $pdf->Text(40, $h - 15, $c->folio.' · Hoja '.$i.' de '.$total.' · Código de hoja '.$codigo.' · '.($modo === 'final' ? 'Ejemplar final' : 'Firmado por el cliente').' · Verifica en '.route('verify.show'));
            $pdf->SetTextColor(0, 0, 0);
            $pdf->write2DBarcode($url, 'QRCODE,L', $w - 40, $h - 44, 34, 34, ['border' => false, 'padding' => 0, 'fgcolor' => [40, 40, 40], 'bgcolor' => false], 'N');

            if ($firmaPng) {
                $pdf->Image('@'.$firmaPng, $w - 40, $h - 102, 34, 22, 'PNG', '', '', true, 150, '', false, false, 0, 'CM');
                $pdf->SetFont(self::FUENTE, '', 4.5);
                $pdf->Text($w - 39, $h - 79, 'Rúbrica cliente');
            }
        }

        return $codigos;
    }
}
