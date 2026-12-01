<?php

namespace App\Services\Firma;

use App\Models\Contract;
use TCPDF;

/**
 * PDF de ejemplo para que el cliente vea cómo mandar su INE: para qué se pide, cómo
 * ponerle la leyenda y cómo se ve el correo. Las credenciales que dibuja son genéricas
 * (no imitan el diseño del INE ni traen datos reales) y van marcadas como EJEMPLO.
 */
class EjemploIne
{
    private const FUENTE = 'dejavusans';

    private const AZUL = [30, 42, 120];

    public function pdf(Contract $c): string
    {
        $pdf = new TCPDF('P', 'pt', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('CometaX · cometax.click');
        $pdf->SetAuthor('CometaX');
        $pdf->SetTitle('Ejemplo: cómo enviar tu INE · '.$c->folio);
        $pdf->setFontSubsetting(true);
        $pdf->SetMargins(45, 40, 45);
        $pdf->SetAutoPageBreak(false);

        $leyenda = 'Copia exclusiva para el contrato CometaX núm. '.$c->folio.' — fecha '.now('America/Mexico_City')->format('d/m/Y');
        $correo = $c->correoIne('Nombre Apellido Ejemplo');

        // ------------------------------------------------------------------ hoja 1
        $pdf->AddPage();
        $this->encabezado($pdf, $c);

        $pdf->SetY(118);
        $pdf->SetFont(self::FUENTE, 'B', 12);
        $pdf->Cell(0, 16, 'Para qué te pedimos tu INE (y solo para eso)', 0, 1);
        $pdf->SetFont(self::FUENTE, '', 8.6);
        $pdf->writeHTML(
            '<ol style="line-height:1.35;">'
            .'<li><b>Acceso a tus datos solo para quien corresponde.</b> Confirma quién firma y que tiene facultades, para que los accesos a tus sistemas, datos y credenciales se entreguen únicamente a esa persona o a los contactos que autorice (Anexo D).</li>'
            .'<li><b>Propiedad del código.</b> Lo que desarrollamos para ti es tuyo una vez pagado (cláusula Decimosexta). La identificación deja claro, legalmente, a nombre de quién queda y a quién se le entrega.</li>'
            .'<li><b>Integridad del código y de la entrega.</b> Al terminar entregamos íntegros el código fuente, las credenciales, el inventario y la documentación (cláusula Vigésima) a quien acredita ser el titular, y nadie más puede reclamarlos.</li>'
            .'<li><b>Validez de la firma.</b> La firma de tu INE se compara con la del contrato (cláusula Vigésima Segunda).</li>'
            .'</ol>'
            .'<p style="line-height:1.35;color:#444;">No se usa para ningún otro fin: no se sube ni se guarda en el portal, solo queda en el correo del contrato, y la leyenda impide que esa copia sirva para otra cosa (cláusula Decimoquinta, puntos 3 y 4). Nosotros te mandamos también el frente de las INE de los dos prestadores con la misma leyenda.</p>',
            true, false, true, false, ''
        );

        $y = max($pdf->GetY() + 8, 330);
        $pdf->SetFont(self::FUENTE, 'B', 12);
        $pdf->SetXY(45, $y);
        $pdf->Cell(0, 16, 'Así se ve: frente y reverso con la leyenda', 0, 1);
        $pdf->SetFont(self::FUENTE, '', 8.4);
        $pdf->SetTextColor(70, 70, 70);
        $pdf->MultiCell(0, 0, 'Escríbela a mano o en tu editor de fotos, sobre una parte libre de la credencial, sin tapar la foto, la firma ni los datos. Que se lean completos.', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $y += 48;
        $this->credencial($pdf, 45, $y, 250, 158, 'frente', $leyenda);
        $this->credencial($pdf, 317, $y, 250, 158, 'reverso', $leyenda);
        $pdf->SetFont(self::FUENTE, '', 7.5);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetXY(45, $y + 163);
        $pdf->Cell(250, 10, 'Frente: la leyenda va abajo, en la franja libre.', 0, 0, 'C');
        $pdf->SetXY(317, $y + 163);
        $pdf->Cell(250, 10, 'Reverso: la misma leyenda, también sin tapar datos.', 0, 0, 'C');
        $pdf->SetTextColor(0, 0, 0);

        $y += 192;
        $pdf->SetXY(45, $y);
        $pdf->SetFont(self::FUENTE, 'B', 12);
        $pdf->Cell(0, 16, 'Pasos', 0, 1);
        $pdf->SetFont(self::FUENTE, '', 8.6);
        $pdf->writeHTML(
            '<ol style="line-height:1.4;">'
            .'<li>Toma foto o escanea tu INE <b>vigente</b> por ambos lados, completa, nítida y sin reflejos.</li>'
            .'<li>Escríbele encima la leyenda: <b>«'.e($leyenda).'»</b>.</li>'
            .'<li>Mándala a <b>'.e(config('cometax.buzon')).'</b> con el asunto <b>«'.e($correo['asunto']).'»</b>.</li>'
            .'<li>En el cuerpo del correo escribe <b>textualmente</b> la frase de la hoja siguiente.</li>'
            .'</ol>',
            true, false, true, false, ''
        );
        $this->pie($pdf, 1);

        // ------------------------------------------------------------------ hoja 2
        $pdf->AddPage();
        $this->encabezado($pdf, $c);

        $pdf->SetXY(45, 118);
        $pdf->SetFont(self::FUENTE, 'B', 12);
        $pdf->Cell(0, 16, 'Así sí y así no', 0, 1);

        $y = 142;
        $w = 122;
        $h = 77;
        $casos = [
            ['ok', true, 'Leyenda en la franja libre, todo legible.'],
            ['tapa', false, 'La leyenda tapa la foto o los datos.'],
            ['sin', false, 'Sin leyenda: esa copia podría usarse para otra cosa.'],
            ['cortada', false, 'Cortada, borrosa o con reflejos.'],
        ];
        foreach ($casos as $n => [$tipo, $bien, $texto]) {
            $x = 45 + $n * ($w + 8.6);
            $this->credencial($pdf, $x, $y, $w, $h, 'frente', $tipo === 'sin' ? null : $leyenda, $tipo);
            $pdf->SetFont(self::FUENTE, 'B', 9);
            $pdf->SetTextColor(...($bien ? [22, 130, 70] : [190, 40, 40]));
            $pdf->SetXY($x, $y + $h + 5);
            $pdf->Cell($w, 12, $bien ? '✓ Así sí' : '✕ Así no', 0, 0, 'L');
            $pdf->SetFont(self::FUENTE, '', 7.2);
            $pdf->SetTextColor(70, 70, 70);
            $pdf->SetXY($x, $y + $h + 18);
            $pdf->MultiCell($w, 0, $texto, 0, 'L');
        }
        $pdf->SetTextColor(0, 0, 0);

        $y = 290;
        $pdf->SetXY(45, $y);
        $pdf->SetFont(self::FUENTE, 'B', 12);
        $pdf->Cell(0, 16, 'Así se ve el correo', 0, 1);

        $y += 22;
        $pdf->SetDrawColor(200, 200, 210);
        $pdf->SetFillColor(250, 250, 252);
        $pdf->RoundedRect(45, $y, 522, 250, 8, '1111', 'DF');
        $fila = function (string $k, string $v, float $yy) use ($pdf) {
            $pdf->SetFont(self::FUENTE, '', 8);
            $pdf->SetTextColor(120, 120, 130);
            $pdf->SetXY(60, $yy);
            $pdf->Cell(60, 14, $k, 0, 0);
            $pdf->SetFont(self::FUENTE, 'B', 8.4);
            $pdf->SetTextColor(20, 20, 30);
            $pdf->SetXY(120, $yy);
            $pdf->Cell(430, 14, $v, 0, 0, 'L', false, '', 1);
            $pdf->Line(60, $yy + 17, 552, $yy + 17);
        };
        $fila('Para', config('cometax.buzon'), $y + 10);
        $fila('Asunto', $correo['asunto'], $y + 30);
        $fila('Adjuntos', 'ine-frente.jpg · ine-reverso.jpg (con la leyenda escrita)', $y + 50);

        $pdf->SetXY(60, $y + 76);
        $pdf->SetFont(self::FUENTE, '', 8.6);
        $pdf->SetTextColor(20, 20, 30);
        $pdf->SetFillColor(237, 233, 254);
        $pdf->MultiCell(492, 0, '«'.$c->fraseIne().'»', 0, 'L', true, 1, 60, $y + 76, true, 0, false, true, 0, 'T', false);
        $pdf->SetFont(self::FUENTE, '', 7.2);
        $pdf->SetTextColor(124, 58, 237);
        $pdf->SetX(60);
        $pdf->Cell(492, 12, 'Esta frase va textual, al inicio del correo. Es tu confirmación por escrito, desde tu correo, ligada a este folio.', 0, 1);

        $pdf->SetTextColor(20, 20, 30);
        $pdf->SetFont(self::FUENTE, '', 8.4);
        $pdf->SetX(60);
        $resto = substr($correo['cuerpo'], strlen($c->fraseIne()));
        $pdf->MultiCell(492, 0, trim($resto), 0, 'L', false, 1, 60, $pdf->GetY() + 8);

        $pdf->SetXY(45, $y + 262);
        $pdf->SetFont(self::FUENTE, '', 8);
        $pdf->SetTextColor(70, 70, 70);
        $pdf->MultiCell(522, 0, 'En el portal, el botón «Abrir el correo ya escrito» arma este correo por ti: solo adjunta las fotos y envíalo. Al recibirla lo marcamos en tu expediente, aceptamos el contrato y te llega el ejemplar final con las INE de los dos prestadores.', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $this->pie($pdf, 2);

        return $pdf->Output('', 'S');
    }

    private function encabezado(TCPDF $pdf, Contract $c): void
    {
        $pdf->SetFont(self::FUENTE, 'B', 15);
        $pdf->SetXY(45, 38);
        $pdf->Cell(250, 18, 'COMETAX', 0, 0);
        $pdf->SetFont(self::FUENTE, '', 8);
        $pdf->SetTextColor(100, 100, 110);
        $pdf->SetXY(300, 38);
        $pdf->Cell(267, 10, 'Ejemplo: cómo enviar tu INE · Anexo H', 0, 2, 'R');
        $pdf->Cell(267, 10, 'Contrato '.$c->folio, 0, 0, 'R');
        $pdf->SetDrawColor(30, 30, 30);
        $pdf->Line(45, 64, 567, 64);

        // Aviso: es un ejemplo, no una identificación.
        $pdf->SetFillColor(254, 226, 226);
        $pdf->SetDrawColor(220, 120, 120);
        $pdf->RoundedRect(45, 74, 522, 30, 6, '1111', 'DF');
        $pdf->SetFont(self::FUENTE, 'B', 8.4);
        $pdf->SetTextColor(150, 30, 30);
        $pdf->SetXY(55, 79);
        $pdf->MultiCell(502, 0, 'EJEMPLO ILUSTRATIVO. Las credenciales de este documento son ficticias, no son una identificación real y no tienen validez. No envíes este archivo: manda las fotos de tu propia INE.', 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
    }

    private function pie(TCPDF $pdf, int $hoja): void
    {
        $pdf->SetFont(self::FUENTE, '', 7);
        $pdf->SetTextColor(130, 130, 140);
        $pdf->SetXY(45, 760);
        $pdf->Cell(400, 10, 'CometaX · cometax.click · '.config('cometax.buzon').' · Ejemplo ilustrativo sin validez', 0, 0);
        $pdf->Cell(122, 10, 'Hoja '.$hoja.' de 2', 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Credencial genérica. $caso: ok | tapa (leyenda sobre la foto) | sin | cortada.
     */
    private function credencial(TCPDF $pdf, float $x, float $y, float $w, float $h, string $lado, ?string $leyenda, string $caso = 'ok'): void
    {
        $k = $w / 250; // escala respecto al tamaño grande
        $pdf->StartTransform();
        if ($caso === 'cortada') {
            // Encuadre mal hecho: se sale de la foto por la derecha.
            $pdf->Rect($x, $y, $w, $h, 'CNZ');
            $x += $w * 0.28;
            $y += $h * 0.08;
        }

        $pdf->SetDrawColor(170, 175, 190);
        $pdf->SetFillColor(232, 236, 244);
        $pdf->RoundedRect($x, $y, $w, $h, 9 * $k, '1111', 'DF');
        $pdf->SetFillColor(196, 204, 222);
        $pdf->RoundedRect($x, $y, $w, 22 * $k, 9 * $k, '1100', 'F');
        $pdf->SetFont(self::FUENTE, 'B', 7 * $k);
        $pdf->SetTextColor(60, 66, 90);
        $pdf->SetXY($x + 8 * $k, $y + 5 * $k);
        $pdf->Cell($w - 16 * $k, 12 * $k, $lado === 'frente' ? 'IDENTIFICACIÓN OFICIAL · EJEMPLO' : 'REVERSO · EJEMPLO', 0, 0, 'L');

        if ($lado === 'frente') {
            // Foto genérica (silueta) y datos de muestra.
            $fx = $x + 10 * $k;
            $fy = $y + 30 * $k;
            $pdf->SetFillColor(205, 210, 222);
            $pdf->Rect($fx, $fy, 62 * $k, 76 * $k, 'F');
            $pdf->SetFillColor(160, 168, 188);
            $pdf->Circle($fx + 31 * $k, $fy + 28 * $k, 13 * $k, 0, 360, 'F');
            $pdf->Ellipse($fx + 31 * $k, $fy + 70 * $k, 25 * $k, 20 * $k, 0, 180, 360, 'F');

            $dato = function (string $etq, string $val, float $yy) use ($pdf, $x, $k) {
                $pdf->SetFont(self::FUENTE, '', 5.2 * $k);
                $pdf->SetTextColor(110, 115, 135);
                $pdf->SetXY($x + 82 * $k, $yy);
                $pdf->Cell(160 * $k, 7 * $k, $etq, 0, 0);
                $pdf->SetFont(self::FUENTE, 'B', 7 * $k);
                $pdf->SetTextColor(40, 44, 60);
                $pdf->SetXY($x + 82 * $k, $yy + 7 * $k);
                $pdf->Cell(160 * $k, 9 * $k, $val, 0, 0);
            };
            $dato('NOMBRE', 'NOMBRE APELLIDO EJEMPLO', $y + 30 * $k);
            $dato('DOMICILIO', 'CALLE EJEMPLO 000, COL. CENTRO', $y + 50 * $k);
            $dato('CLAVE DE ELECTOR', 'XXXXXX00000000X000', $y + 70 * $k);
            $dato('VIGENCIA', '20XX', $y + 90 * $k);
            // Firma de muestra
            $pdf->SetDrawColor(...self::AZUL);
            $pdf->SetLineWidth(0.7 * $k);
            $pdf->Curve($x + 150 * $k, $y + 112 * $k, $x + 165 * $k, $y + 95 * $k, $x + 175 * $k, $y + 120 * $k, $x + 195 * $k, $y + 104 * $k);
            $pdf->SetLineWidth(0.2);
        } else {
            // Reverso: franjas tipo código y renglones de lectura automática, genéricos.
            $pdf->SetFillColor(70, 74, 92);
            for ($i = 0; $i < 30; $i++) {
                $pdf->Rect($x + 12 * $k + $i * 4.2 * $k, $y + 32 * $k, ($i % 3 === 0 ? 2.2 : 1.1) * $k, 34 * $k, 'F');
            }
            $pdf->SetFillColor(205, 210, 222);
            $pdf->Rect($x + 160 * $k, $y + 30 * $k, 70 * $k, 50 * $k, 'F');
            $pdf->SetFont('courier', '', 7 * $k);
            $pdf->SetTextColor(60, 64, 80);
            foreach (['IDMEX<<EJEMPLO<<<<<<<<<<<<<<<<', '000000X0000000MEX<<<<<<<<<<<<<', 'APELLIDO<<NOMBRE<EJEMPLO<<<<<<'] as $n => $linea) {
                $pdf->SetXY($x + 12 * $k, $y + 84 * $k + $n * 9 * $k);
                $pdf->Cell($w - 24 * $k, 8 * $k, $linea, 0, 0);
            }
        }

        // Marca de agua: EJEMPLO
        $pdf->SetAlpha(0.13);
        $pdf->SetFont(self::FUENTE, 'B', 34 * $k);
        $pdf->SetTextColor(200, 30, 30);
        $pdf->StartTransform();
        $pdf->Rotate(18, $x + $w / 2, $y + $h / 2);
        $pdf->SetXY($x, $y + $h / 2 - 20 * $k);
        $pdf->Cell($w, 40 * $k, 'EJEMPLO', 0, 0, 'C');
        $pdf->StopTransform();
        $pdf->SetAlpha(1);

        // Leyenda escrita a mano: en la franja libre de abajo, o mal puesta encima de la foto.
        if ($leyenda) {
            $pdf->SetFont(self::FUENTE, 'I', 6.1 * $k);
            $pdf->SetTextColor(...self::AZUL);
            $pdf->StartTransform();
            if ($caso === 'tapa') {
                $pdf->Rotate(-12, $x + 40 * $k, $y + 70 * $k);
                $pdf->SetXY($x + 4 * $k, $y + 52 * $k);
                $pdf->MultiCell(150 * $k, 0, $leyenda, 0, 'L');
            } else {
                $pdf->Rotate(2, $x + $w / 2, $y + $h - 18 * $k);
                $pdf->SetXY($x + 10 * $k, $y + $h - 30 * $k);
                $pdf->MultiCell($w - 20 * $k, 0, $leyenda, 0, 'C');
            }
            $pdf->StopTransform();
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->StopTransform();
    }
}
