<?php
declare(strict_types=1);

// Baut das Druck-PDF: pro A4-Blatt 5 Faltkarten (170 × 55 mm, gefalzt 85 × 55 mm), doppelseitig,
// Spiegeln an der langen Kante. Ungerade PDF-Seiten = Aussenseite (Rückseite | Titel),
// gerade PDF-Seiten = Innenseite (Botschaft | Gutschein). Alle Masse in mm.
final class PdfBuilder
{
    // 10 mm Rand rundum. Zwischen zwei Karten liegt eine 2 mm breite Fuge, die beim Schneiden wegfällt:
    // Jede Karte hat oben und unten ihren eigenen Schnitt.
    private const W = 85.0;
    private const H = 53.0;
    private const GAP = 2.0;
    private const BLEED = 3.0;      // Beschnitt links und rechts
    private const EDGE = 1.0;       // Beschnitt oben und unten (halbe Fuge)
    private const LEFT = 20.0;      // (210 - 2 × 85) / 2
    private const TOP = 12.0;       // (297 - 5 × 53 - 4 × 2) / 2
    private const BLUE = [40, 50, 65];

    private TCPDF $pdf;

    public function __construct(private readonly Store $store, private readonly string $baseUrl, private readonly array $override = [])
    {
        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->SetMargins(0, 0, 0);
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->setCellPaddings(0, 0, 0, 0);
        $this->pdf->setCellMargins(0, 0, 0, 0);
        $this->pdf->SetCreator('Kontaktkarten');
        $this->pdf->SetTitle('Kontaktkarten – Karten');
        // Der Druckdialog soll nicht verkleinern.
        $this->pdf->setViewerPreferences(['PrintScaling' => 'None', 'Duplex' => 'DuplexFlipLongEdge']);
    }

    // $cards: Liste aus ['number' => ..., 'design' => ...]; $dx/$dy verschieben die Innenseite.
    public function cards(array $cards, float $dx, float $dy, string $footer): string
    {
        $designs = array_replace(designs(), $this->override);
        $sheets = array_chunk($cards, config('cards_per_sheet'));
        foreach ($sheets as $s => $sheet) {
            $label = sprintf('%s · Blatt %d/%d', $footer, $s + 1, count($sheets));

            $this->pdf->AddPage();
            foreach ($sheet as $row => $card) {
                $y = self::TOP + $row * (self::H + self::GAP);
                $design = $designs[$card['design']];
                $this->back($design, self::LEFT, $y);
                $this->front($design, self::LEFT + self::W, $y);
            }
            $this->cutMarks(array_map(fn (array $card): array => $designs[$card['design']], $sheet));
            $this->sideLabel($label . ' · Aussen');

            $this->pdf->AddPage();
            foreach ($sheet as $row => $card) {
                $y = self::TOP + $row * (self::H + self::GAP) + $dy;
                $design = $designs[$card['design']];
                $this->message($design, $card['number'], self::LEFT + $dx, $y);
                $this->voucher($design, $card['number'], self::LEFT + self::W + $dx, $y);
            }
            $this->sideLabel($label . ' · Innen');
        }
        return $this->pdf->Output('contactcards.pdf', 'S');
    }

    // Zwei Seiten mit Rahmen zum Ausmessen, wie weit der Drucker versetzt druckt.
    public function testPage(float $dx, float $dy): string
    {
        foreach ([['VORDERSEITE (Seite 1)', 0.0, 0.0], ['RÜCKSEITE (Seite 2)', $dx, $dy]] as [$title, $x, $y]) {
            $this->pdf->AddPage();
            $line = ['width' => 0.25, 'color' => self::BLUE, 'dash' => 0];
            $this->pdf->Rect(10 + $x, 10 + $y, 190, 277, 'D', ['all' => $line]);
            $this->pdf->Line(95 + $x, 148.5 + $y, 115 + $x, 148.5 + $y, $line);
            $this->pdf->Line(105 + $x, 138.5 + $y, 105 + $x, 158.5 + $y, $line);
            $this->text($title, 30, 40, 150, 5, true, self::BLUE, 'C');
            $this->text(
                "Doppelseitig drucken, «Tatsächliche Grösse» (100 %), Spiegeln an der langen Kante.\n\n"
                . "Auf jeder Seite den Abstand vom Papierrand bis zum Rahmen messen: links, rechts, oben, unten.\n"
                . "Die acht Werte auf der Startseite unter «Drucker justieren» eintragen.\n\n"
                . 'Korrektur auf diesem Ausdruck: seitlich ' . number_format($dx, 1) . ' mm, Höhe ' . number_format($dy, 1) . ' mm',
                35,
                55,
                140,
                3.4,
                false,
                self::BLUE,
                'C',
            );
        }
        return $this->pdf->Output('testseite.pdf', 'S');
    }

    private function front(array $d, float $x, float $y): void
    {
        $this->fill($x, $y - self::EDGE, self::W + self::BLEED, self::EDGE + self::H + self::EDGE, $d['bg']);

        // Foto oben, auf die Fläche zugeschnitten (Ausschnitt eher oben, damit Gesichter bleiben).
        $file = photoPath($d['photo']);
        [$iw, $ih] = getimagesize($file);
        $boxW = self::W + self::BLEED;
        $boxH = 31.2 + self::EDGE;
        $w = max($boxW, $boxH * $iw / $ih);
        $h = $w * $ih / $iw;
        $this->pdf->StartTransform();
        $this->pdf->Rect($x, $y - self::EDGE, $boxW, $boxH, 'CNZ');
        $this->pdf->Image($file, $x - ($w - $boxW) / 2, $y - self::EDGE - ($h - $boxH) * (float) $d['focus'], $w, $h, 'JPG', '', '', false, 300);
        $this->pdf->StopTransform();

        $this->textBox($d['head'], $x + 4, $y + 31.2, 52, 21.8, 3.9, $d['fg']);
        $this->logo($d['logo'], $x + 59, $y + 37.9, 22);
    }

    private function back(array $d, float $x, float $y): void
    {
        $this->fill($x - self::BLEED, $y - self::EDGE, self::W + self::BLEED, self::EDGE + self::H + self::EDGE, $d['bg']);
        $this->text(texts($d['lang'])['backLabel'], $x + 6.5, $y + 5.5, 72, 1.8, true, $d['fg']);
        $size = mb_strlen($d['verse']) > 100 ? 3.5 : 3.9;
        $end = $this->text($d['verse'], $x + 6.5, $y + 13, 72, $size, true, $d['fg']);
        $this->text($d['ref'], $x + 6.5, $end + 2, 72, 2.2, false, $d['fg']);
        $this->logo($d['logo'], $x + 6.5, $y + 40.8, 18);
    }

    private function message(array $d, string $number, float $x, float $y): void
    {
        $this->fill($x - self::BLEED, $y - self::EDGE, self::W + self::BLEED, self::EDGE + 1.6, $d['bg']);
        $green = [175, 205, 70];
        $labelColor = $d['bg'] === $green ? self::BLUE : $d['bg'];
        $this->text(mb_strtoupper($d['label']), $x + 4.6, $y + 5.2, 76, 1.8, true, $labelColor);
        $this->text($d['text'], $x + 4.6, $y + 9.6, 76, empty($d['big']) ? 2.7 : 3.0, false, self::BLUE);

        $url = $this->baseUrl . '/welcome?cardnumber=' . $number;
        $this->qr($url, $x + 4.6, $y + 32, 17.5);
        $end = $this->text($d['next'], $x + 25, $y + 35.5, 56, 2.2, true, self::BLUE);
        $this->text(texts($d['lang'])['address'], $x + 25, $end + 1, 56, 1.7, false, [90, 98, 110]);
    }

    // Gutschein: Foto rechts hinter einem Bogen, unten ein dunkler Streifen mit Datum, Nummer und Prüf-Code.
    private function voucher(array $d, string $number, float $x, float $y): void
    {
        $t = texts($d['lang']);
        $beige = [243, 234, 221];
        $white = [255, 255, 255];
        $band = 38.5;               // Oberkante des unteren Streifens
        $this->fill($x, $y - self::EDGE, self::W + self::BLEED, self::EDGE + $band, $beige);

        // Foto bis in den rechten Beschnitt, links davon deckt der Bogen ab
        $photoX = $x + 46.6;
        $photoY = $y - self::EDGE;
        $photoW = self::W + self::BLEED - 46.6;
        $this->pdf->Image(APP_DIR . '/assets/photos/voucher.jpg', $photoX, $photoY, $photoW, $photoW * 520 / 520, 'JPG', '', '', false, 300);
        $curve = $this->curve($x + 52.7, $photoY, $y + $band);
        $this->pdf->Polygon([$photoX - 0.1, $photoY, ...$curve, $photoX - 0.1, $y + $band], 'F', [], $beige);

        $this->logo('blau', $x + 4.2, $y + 3, 21);
        // Der Schriftzug ist ein Bild und darum nur auf deutschen Karten
        $claim = brandFile('photos/voucher-claim.png');
        if ($d['lang'] === 'de' && $claim !== null) {
            $this->pdf->Image($claim, $x + 28.5, $y + 2, 23, 23 * 480 / 1400, 'PNG');
        }
        $this->text($t['voucherTitle'], $x + 4.3, $y + 10.6, 56, 7.0, true, self::BLUE);

        // Balken, rechts entlang des Bogens abgeschlossen
        $top = $y + 20.0;
        $end = $y + 28.0;
        $stripe = [$x + 2.8, $top, $this->curveAt($curve, $top), $top];
        foreach (array_chunk($curve, 2) as [$cx, $cy]) {
            if ($cy > $top && $cy < $end) {
                array_push($stripe, $cx, $cy);
            }
        }
        array_push($stripe, $this->curveAt($curve, $end), $end, $x + 2.8, $end);
        $this->pdf->Polygon($stripe, 'F', [], self::BLUE);
        $this->text($t['offer'], $x + 5.2, $y + 21.5, 54, 3.9, true, $white);

        $this->text(
            $t['redeem'],
            $x + 4.3,
            $y + 29,
            50,
            2.25,
            false,
            self::BLUE,
        );

        $this->fill($x, $y + $band, self::W + self::BLEED, self::H - $band + self::EDGE, self::BLUE);
        $until = date('d.m.Y', (int) strtotime(Store::validUntil($number)));
        $this->icon('calendar', $x + 4.4, $y + 41.2, 3.4);
        $this->text($t['validUntil'] . ' ' . $until, $x + 9.8, $y + 41.6, 30, 2.3, false, $white);
        $this->icon('ticket', $x + 4.4, $y + 46.4, 3.4);
        $this->text($t['numberPrefix'] . ' ' . $number . '-' . Store::checkDigit($number), $x + 9.8, $y + 46.8, 30, 2.3, false, $white);

        $this->pdf->Line($x + 39.5, $y + 41, $x + 39.5, $y + 50.5, ['width' => 0.25, 'color' => [140, 148, 160], 'dash' => 0]);
        $url = $this->baseUrl . '/vouchercheck?cardnumber=' . $number . '&c=' . $this->store->code($number);
        $this->fill($x + 43, $y + 39.2, 12.8, 12.8, $white);
        // Geringe Fehlerkorrektur: weniger, dafür grössere Punkte
        $this->qr($url, $x + 43.8, $y + 40, 11.2, 'L');
        $this->text(
            $t['checkHint'],
            $x + 58.5,
            $y + 41.2,
            25,
            2.2,
            false,
            $white,
        );
    }

    // x-Position des Bogens auf der Höhe $y
    private function curveAt(array $curve, float $y): float
    {
        foreach (array_chunk($curve, 2) as [$x, $cy]) {
            if ($cy >= $y) {
                return $x;
            }
        }
        return $curve[count($curve) - 2];
    }

    // Punkte des Bogens von oben nach unten: oben bei $x0, bauchig nach rechts, unten wieder einwärts.
    private function curve(float $x0, float $top, float $bottom): array
    {
        $points = [];
        $height = $bottom - $top;
        for ($i = 0; $i <= 40; $i++) {
            $t = $i / 40;
            $u = 1 - $t;
            // Kubische Bézierkurve
            array_push(
                $points,
                $u ** 3 * $x0 + 3 * $u * $u * $t * ($x0 + 2.5) + 3 * $u * $t * $t * ($x0 + 7) + $t ** 3 * ($x0 + 1),
                $top + $height * (3 * $u * $u * $t * 0.22 + 3 * $u * $t * $t * 0.62 + $t ** 3),
            );
        }
        return $points;
    }

    private function icon(string $name, float $x, float $y, float $width): void
    {
        $file = APP_DIR . "/assets/icons/$name.svg";
        // Seitenverhältnis aus der viewBox der Datei
        preg_match('/viewBox="0 0 (\d+) (\d+)"/', (string) file_get_contents($file), $box);
        $this->pdf->ImageSVG($file, $x, $y, $width, $width * $box[2] / $box[1]);
    }

    private function qr(string $data, float $x, float $y, float $size, string $level = 'M'): void
    {
        $this->pdf->write2DBarcode($data, 'QRCODE,' . $level, $x, $y, $size, $size, [
            'border' => false,
            'padding' => 0,
            'fgcolor' => self::BLUE,
            'bgcolor' => [255, 255, 255],
        ]);
    }

    // Schnittmarken auf der Aussenseite.
    // Waagrecht: je Karte zwei Striche im linken und rechten Rand (vor und nach der Fuge).
    // Senkrecht: Nach den waagrechten Schnitten sind die Marken am Blattrand weg. Darum liegen auf jedem
    // Streifen Quadrate im seitlichen Beschnitt. Vor dem Schnitt sieht man an der Klinge, ob sie ganz wegfallen.
    private function cutMarks(array $rows): void
    {
        $line = ['width' => 0.15, 'color' => [0, 0, 0], 'dash' => 0];
        $left = self::LEFT;
        $right = self::LEFT + 2 * self::W;
        foreach ($rows as $row => $design) {
            $y = self::TOP + $row * (self::H + self::GAP);
            foreach ([$y, $y + self::H] as $cut) {
                $this->pdf->Line(10, $cut, $left - self::BLEED - 1, $cut, $line);
                $this->pdf->Line($right + self::BLEED + 1, $cut, 200, $cut, $line);
            }
            // Quadrate zuoberst und zuunterst, ihre innere Kante liegt genau auf der senkrechten Schnittlinie
            foreach ([$y, $y + self::H - 2] as $at) {
                $this->fill($left - 2, $at, 2, 2, $design['fg']);
                $this->fill($right, $at, 2, 2, $design['fg']);
            }
            // Oben rechts liegt das Foto: weiss mit dunklem Kern ist auf hell und dunkel zu sehen
            $this->fill($right, $y, 2, 2, [255, 255, 255]);
            $this->fill($right + 0.5, $y + 0.5, 1, 1, self::BLUE);
        }
        $bottom = self::TOP + count($rows) * (self::H + self::GAP) - self::GAP + self::EDGE;
        foreach ([$left, $right] as $x) {
            $this->pdf->Line($x, 5, $x, self::TOP - self::EDGE - 0.5, $line);
            $this->pdf->Line($x, $bottom + 0.5, $x, $bottom + 5, $line);
        }
        // Falzmarken in der Mitte
        $fold = ['width' => 0.15, 'color' => [0, 0, 0], 'dash' => '1,1'];
        $this->pdf->Line(105, 5, 105, self::TOP - self::EDGE - 0.5, $fold);
        $this->pdf->Line(105, $bottom + 0.5, 105, $bottom + 5, $fold);
    }

    // Blattbezeichnung hochkant im linken Rand, damit sie sicher gedruckt wird.
    private function sideLabel(string $label): void
    {
        $this->pdf->StartTransform();
        $this->pdf->Rotate(90, 11, 170);
        $this->text($label, 11, 170, 50, 1.8, false, [110, 110, 110], 'L', false);
        $this->pdf->StopTransform();
    }

    private function fill(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->pdf->Rect($x, $y, $w, $h, 'F', [], $color);
    }

    private function logo(string $variant, float $x, float $y, float $width): void
    {
        $file = brandFile("logos/$variant.svg");
        if ($file !== null) {
            $this->pdf->ImageSVG($file, $x, $y, $width, $width * 215.24 / 510.24);
        }
    }

    private function font(float $sizeMm, bool $bold, array $color): void
    {
        $this->pdf->SetFont('montserrat', $bold ? 'B' : '', $sizeMm * 72 / 25.4);
        $this->pdf->SetTextColor(...$color);
    }

    // Schreibt Text und gibt die Unterkante zurück.
    private function text(string $text, float $x, float $y, float $w, float $sizeMm, bool $bold, array $color, string $align = 'L', bool $wrap = true): float
    {
        $this->font($sizeMm, $bold, $color);
        $this->pdf->setCellHeightRatio(1.3);
        if (!$wrap) {
            // Mikroschrift: eine Zeile, am Rand abgeschnitten
            $this->pdf->StartTransform();
            $this->pdf->Rect($x, $y - 0.5, $w, $sizeMm * 2 + 1, 'CNZ');
            $this->pdf->Text($x, $y, $text);
            $this->pdf->StopTransform();
            return $y + $sizeMm * 1.3;
        }
        $lines = $this->pdf->getNumLines($text, $w);
        $this->pdf->MultiCell($w, 0, $text, 0, $align, false, 1, $x, $y);
        return $y + $lines * $sizeMm * 1.3;
    }

    // Fetter Text, senkrecht in einer Box zentriert.
    private function textBox(string $text, float $x, float $y, float $w, float $h, float $sizeMm, array $color): void
    {
        $this->font($sizeMm, true, $color);
        $this->pdf->setCellHeightRatio(1.25);
        $height = $this->pdf->getNumLines($text, $w) * $sizeMm * 1.25;
        $this->pdf->MultiCell($w, 0, $text, 0, 'L', false, 1, $x, $y + max(0, ($h - $height) / 2));
    }
}
