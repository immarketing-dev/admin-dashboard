<?php
/**
 * PDFs fuer Dokumente: Inhalt, Signaturseite, Audit-Seite.
 *
 * Zwei Faelle (siehe Plan, "Grundsatzentscheidung"):
 *   - Im Editor geschrieben: ein PDF mit dem Inhalt; nach dem Abschluss
 *     ein finales PDF aus Inhalt + Signaturseite + Audit-Seite.
 *   - Hochgeladen: das Original bleibt bytegenau, wie es ist. FPDF kann
 *     ein fremdes PDF nicht einlesen; der Abschluss erzeugt deshalb ein
 *     eigenes Signaturprotokoll, das ueber den SHA-256 des Originals fest
 *     an dieses gebunden ist.
 *
 * FPDF kennt mit seinen Kernschriften nur Windows-1252. Jeder Text geht
 * deshalb durch dok_pdf_text(); ohne das kaemen Umlaute, „“ und € als
 * Zeichensalat heraus.
 */

require_once __DIR__ . '/doc_markup.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/mail_templates.php';
if (!class_exists('FPDF')) {
    require_once __DIR__ . '/../vendor/setasign/fpdf/fpdf.php';
}

/** UTF-8 nach Windows-1252, Unbekanntes so nah wie moeglich umschrieben. */
function dok_pdf_text(string $s): string
{
    $aus = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
    if ($aus === false) {
        // Ungueltiges UTF-8: lieber Fragezeichen als ein leeres PDF.
        $aus = (string) mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }
    return $aus;
}

class DokumentPDF extends FPDF
{
    /** @var string Links in der Kopfzeile */
    public $kopf_links = '';
    /** @var string Rechts in der Kopfzeile */
    public $kopf_rechts = '';
    /** @var string Fusszeile vor der Seitenzahl */
    public $fuss = '';
    /** @var array{0:int,1:int,2:int} */
    public $farbe = [20, 157, 221];

    public function Header()
    {
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(120, 120, 120);
        $this->SetY(10);
        $this->Cell(95, 5, dok_pdf_text($this->kopf_links), 0, 0, 'L');
        $this->Cell(0, 5, dok_pdf_text($this->kopf_rechts), 0, 1, 'R');
        $this->SetDrawColor($this->farbe[0], $this->farbe[1], $this->farbe[2]);
        $this->Line(20, 16, 190, 16);
        $this->SetY(22);
        $this->SetTextColor(0, 0, 0);
    }

    public function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(130, 130, 130);
        $this->Cell(140, 4, dok_pdf_text($this->fuss), 0, 0, 'L');
        $this->Cell(0, 4, dok_pdf_text(t('Seite %s von %s', (string) $this->PageNo(), '{nb}')), 0, 0, 'R');
    }

    /** Eine Zeile mit Auszeichnungen, umbrechend. */
    public function inlineZeile(string $text, float $groesse, float $hoehe): void
    {
        foreach (doc_markup_inline($text) as $t) {
            $stil = ($t['fett'] ? 'B' : '') . ($t['kursiv'] ? 'I' : '');
            $this->SetFont('Helvetica', $stil, $groesse);
            $this->Write($hoehe, dok_pdf_text($t['text']));
        }
    }

    /** Setzt den Inhalt aus dem Editor-Format. */
    public function markup(string $quelle): void
    {
        $l = $this->lMargin;
        foreach (doc_markup_bloecke($quelle) as $b) {
            switch ($b['typ']) {
                case 'h1':
                    $this->Ln(2);
                    $this->SetTextColor($this->farbe[0], $this->farbe[1], $this->farbe[2]);
                    $this->SetFont('Helvetica', 'B', 16);
                    $this->MultiCell(0, 8, dok_pdf_text(doc_markup_klartext($b['zeilen'][0])), 0, 'L');
                    $this->SetTextColor(0, 0, 0);
                    $this->Ln(3);
                    break;
                case 'h2':
                case 'h3':
                    // Eine Ueberschrift allein am Seitenende sieht verloren aus.
                    if ($this->GetY() > $this->PageBreakTrigger - 25) $this->AddPage();
                    $this->Ln(2);
                    $this->SetFont('Helvetica', 'B', $b['typ'] === 'h2' ? 12 : 10.5);
                    $this->MultiCell(0, 6, dok_pdf_text(doc_markup_klartext($b['zeilen'][0])), 0, 'L');
                    $this->Ln(1);
                    break;
                case 'p':
                    foreach ($b['zeilen'] as $z) {
                        $this->inlineZeile($z, 10, 5);
                        $this->Ln(5);
                    }
                    $this->Ln(2);
                    break;
                case 'ul':
                case 'ol':
                    foreach ($b['eintraege'] as $i => $e) {
                        $marke = $b['typ'] === 'ul' ? chr(149) : ($i + 1) . '.';
                        $this->SetFont('Helvetica', '', 10);
                        $this->SetX($l + 2);
                        $this->Cell(6, 5, $marke, 0, 0, 'L');
                        $this->SetLeftMargin($l + 8);
                        foreach (explode("\n", $e) as $n => $teil) {
                            if ($n > 0) $this->Ln(5);
                            $this->inlineZeile($teil, 10, 5);
                        }
                        $this->SetLeftMargin($l);
                        $this->Ln(6);
                    }
                    $this->Ln(1);
                    break;
                case 'umbruch':
                    $this->AddPage();
                    break;
            }
        }
    }

    /** Ueberschrift einer Anhangseite (Signatur, Protokoll). */
    public function abschnitt(string $titel): void
    {
        $this->SetFont('Helvetica', 'B', 15);
        $this->SetTextColor($this->farbe[0], $this->farbe[1], $this->farbe[2]);
        $this->Cell(0, 9, dok_pdf_text($titel), 0, 1);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(2);
    }

    /** Unterkante des Satzspiegels - ab hier bricht FPDF um. */
    public function satzEnde(): float
    {
        return (float) $this->PageBreakTrigger;
    }

    /** Gefuellter Kreis (FPDF kennt nur Rechtecke) - fuer die Zeitleiste. */
    public function kreis(float $x, float $y, float $r): void
    {
        $k = $this->k;
        $h = $this->h;
        $l = 4 / 3 * (M_SQRT2 - 1) * $r;
        $this->_out(sprintf('%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x + $r) * $k, ($h - $y) * $k, ($x + $r) * $k, ($h - ($y - $l)) * $k, ($x + $l) * $k, ($h - ($y - $r)) * $k, $x * $k, ($h - ($y - $r)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x - $l) * $k, ($h - ($y - $r)) * $k, ($x - $r) * $k, ($h - ($y - $l)) * $k, ($x - $r) * $k, ($h - $y) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x - $r) * $k, ($h - ($y + $l)) * $k, ($x - $l) * $k, ($h - ($y + $r)) * $k, $x * $k, ($h - ($y + $r)) * $k));
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c f',
            ($x + $l) * $k, ($h - ($y + $r)) * $k, ($x + $r) * $k, ($h - ($y + $l)) * $k, ($x + $r) * $k, ($h - $y) * $k));
    }

    /** Zeile "Beschriftung: Wert" in zwei Spalten. */
    public function feld(string $beschriftung, string $wert, bool $mono = false): void
    {
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetTextColor(110, 110, 110);
        $this->Cell(42, 5, dok_pdf_text($beschriftung), 0, 0);
        $this->SetTextColor(0, 0, 0);
        $this->SetFont($mono ? 'Courier' : 'Helvetica', '', $mono ? 8 : 9);
        $this->MultiCell(0, 5, dok_pdf_text($wert), 0, 'L');
    }
}

/** Eine Zeile ohne Auszeichnung - fuer Ueberschriften. */
function doc_markup_klartext(string $zeile): string
{
    return implode('', array_column(doc_markup_inline($zeile), 'text'));
}

/** Das Grundgeruest: Raender, Farben, Kopf- und Fusszeile. */
function dok_pdf_neu(array $doc): DokumentPDF
{
    $pdf = new DokumentPDF('P', 'mm', 'A4');
    $pdf->SetMargins(20, 22, 20);
    $pdf->SetAutoPageBreak(true, 22);
    $pdf->AliasNbPages();
    $farbe = function_exists('setting') ? setting('color_primary', defined('COLOR_PRIMARY') ? COLOR_PRIMARY : '#149ddd') : '#149ddd';
    if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $farbe, $m)) {
        $pdf->farbe = [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
    }
    $firma = function_exists('setting') ? setting('company_name', defined('COMPANY_NAME') ? COMPANY_NAME : '') : '';
    $pdf->kopf_links = (string) $doc['doc_number'] . ' · ' . (string) $doc['title'];
    $pdf->kopf_rechts = $firma;
    $pdf->fuss = (string) $doc['doc_number'];
    $pdf->SetTitle(dok_pdf_text((string) $doc['title']));
    $pdf->SetCreator('admin-dashboard');
    return $pdf;
}

/** Zeitstempel fuer Signatur- und Audit-Seite, mit Zeitzone. */
function dok_pdf_zeit(?string $wann): string
{
    if ($wann === null || $wann === '') return '–';
    $ts = strtotime($wann);
    return $ts ? date('d.m.Y H:i:s', $ts) . ' (' . date_default_timezone_get() . ')' : $wann;
}

/**
 * Das PDF eines Editor-Dokuments beim Sperren: nur der Inhalt.
 * Sein SHA-256 ist der Wert, den jeder Unterzeichner bestaetigt.
 */
function dok_pdf_basis(array $doc): string
{
    return mail_in_sprache($doc['language'] ?? 'de', function () use ($doc) {
        $pdf = dok_pdf_neu($doc);
        $pdf->AddPage();
        $pdf->markup((string) $doc['content_snapshot']);
        return $pdf->Output('S');
    });
}

/**
 * Das finale PDF (Editor) bzw. das Signaturprotokoll (Upload).
 *
 * @param array $signers Zeilen aus document_signers
 * @param array $events  Zeilen aus document_events, aufsteigend
 * @param bool  $kette_ok Ergebnis von dok_kette_pruefen()
 * @param string $wurzel Projektverzeichnis, fuer die Signaturbilder
 */
function dok_pdf_abschluss(array $doc, array $signers, array $events, bool $kette_ok, string $wurzel): string
{
    return mail_in_sprache($doc['language'] ?? 'de', function () use ($doc, $signers, $events, $kette_ok, $wurzel) {
        $pdf = dok_pdf_neu($doc);
        $upload = ($doc['source'] ?? '') === 'upload';

        if (!$upload) {
            $pdf->AddPage();
            $pdf->markup((string) $doc['content_snapshot']);
        } else {
            // Deckblatt des Protokolls: was genau unterschrieben wurde.
            $pdf->AddPage();
            $pdf->abschnitt(t('Signaturprotokoll'));
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(0, 5, dok_pdf_text(t('Dieses Protokoll gehört zu dem unten bezeichneten PDF-Dokument. Das Dokument selbst wurde nicht verändert; die Zuordnung erfolgt über seinen SHA-256-Hashwert. Stimmt der Hashwert einer vorliegenden Datei mit dem hier angegebenen überein, ist sie das unterzeichnete Dokument.')), 0, 'L');
            $pdf->Ln(4);
            $pdf->feld(t('Dokument'), (string) $doc['doc_number'] . ' – ' . (string) $doc['title']);
            $pdf->feld(t('Datei'), (string) ($doc['original_name'] ?? ''));
            $pdf->feld(t('SHA-256'), (string) $doc['base_sha256'], true);
            $pdf->Ln(2);
        }

        // ── Signaturseite ───────────────────────────────────────────
        $pdf->AddPage();
        $pdf->abschnitt(t('Signaturseite'));
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(0, 4.5, dok_pdf_text(t('Die folgenden Personen haben das Dokument %s elektronisch unterzeichnet (einfache elektronische Signatur). Unterzeichnet wurde die Fassung mit dem SHA-256-Hashwert:', (string) $doc['doc_number'])), 0, 'L');
        $pdf->SetFont('Courier', '', 8);
        $pdf->Cell(0, 5, (string) $doc['base_sha256'], 0, 1);
        $pdf->Ln(3);

        foreach ($signers as $s) {
            if (($s['role'] ?? 'signer') !== 'signer' || ($s['status'] ?? '') !== 'signed') continue;
            if ($pdf->GetY() > 200) $pdf->AddPage();
            $pdf->SetDrawColor(210, 210, 210);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(0, 6, dok_pdf_text((string) $s['label'] !== '' ? $s['label'] . ': ' . $s['name'] : $s['name']), 0, 1);

            $bild = (string) ($s['signature_path'] ?? '');
            $absolut = $bild !== '' ? $wurzel . '/' . $bild : '';
            if ($absolut !== '' && is_file($absolut)) {
                try {
                    $pdf->Image($absolut, 22, $pdf->GetY() + 1, 60, 30, 'PNG');
                } catch (Throwable $e) {
                    // Ein unlesbares Bild darf das Protokoll nicht verhindern.
                }
            }
            $pdf->SetY($pdf->GetY() + 32);
            $pdf->Line(22, $pdf->GetY(), 90, $pdf->GetY());
            $pdf->Ln(2);
            if (trim((string) ($s['company'] ?? '')) !== '') {
                $pdf->feld(t('Firma'), (string) $s['company']);
            }
            $pdf->feld(t('Name (getippt)'), (string) $s['typed_name']);
            $pdf->feld(t('Unterzeichnet am'), dok_pdf_zeit($s['signed_at'] ?? null));
            if (($s['party'] ?? '') === 'contact') {
                $pdf->feld(t('E-Mail'), (string) ($s['email'] ?? ''));
                $pdf->feld(t('IP-Adresse'), (string) ($s['ip'] ?? ''));
                $pdf->feld(t('PIN bestätigt'), (int) ($s['pin_confirmed'] ?? 0) === 1 ? t('ja') : t('nein'));
            }
            $pdf->feld(t('Dokument-Hash'), (string) ($s['doc_sha256_at_signing'] ?? ''), true);
            $pdf->feld(t('Bild-Hash'), (string) ($s['signature_sha256'] ?? ''), true);
            $pdf->feld(t('Zustimmung'), (string) ($s['consent_text'] ?? ''));
            $pdf->Ln(1);
            $pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());
            $pdf->Ln(4);
        }

        // ── Audit-Seite ─────────────────────────────────────────────
        // Kopf als hinterlegter Kasten, die Ereignisse als Zeitleiste:
        // links Datum und Uhrzeit, ein farbiger Punkt, rechts was geschah.
        // Die Zeitzone steht einmal im Kopf statt in jeder Zeile.
        $pdf->AddPage();
        $pdf->abschnitt(t('Prüfprotokoll'));
        [$fr, $fg, $fb] = $pdf->farbe;

        $kasten_y = $pdf->GetY();
        $pdf->SetLeftMargin(26);
        $pdf->SetX(26);
        $pdf->SetY($kasten_y + 4);
        $pdf->feld(t('Dokument'), (string) $doc['doc_number'] . ' – ' . (string) $doc['title']);
        $pdf->feld(t('SHA-256'), (string) $doc['base_sha256'], true);
        if (!empty($doc['completed_at'])) {
            $pdf->feld(t('Abgeschlossen'), date('d.m.Y H:i:s', strtotime((string) $doc['completed_at'])));
        }
        $pdf->feld(t('Zeitzone'), date_default_timezone_get());
        // Protokollkette: Punkt in Gruen oder Rot vor dem Text.
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Cell(42, 5, dok_pdf_text(t('Protokollkette')), 0, 0);
        $kette_farbe = $kette_ok ? [40, 167, 69] : [220, 53, 69];
        $pdf->SetFillColor($kette_farbe[0], $kette_farbe[1], $kette_farbe[2]);
        $pdf->kreis($pdf->GetX() + 1.4, $pdf->GetY() + 2.5, 1.3);
        $pdf->SetX($pdf->GetX() + 4);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor($kette_farbe[0], $kette_farbe[1], $kette_farbe[2]);
        $pdf->Cell(0, 5, dok_pdf_text($kette_ok ? t('intakt') : t('BESCHÄDIGT')), 0, 1);
        $pdf->SetX(26 + 42);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->MultiCell(0, 4, dok_pdf_text(t('Jeder Eintrag enthält den Hash seines Vorgängers. Eine nachträgliche Änderung würde die Kette unterbrechen.')), 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $kasten_ende = $pdf->GetY() + 3;
        $pdf->SetLeftMargin(20);

        // Rahmen und Farbkante erst jetzt: vorher ist die Hoehe unbekannt.
        $pdf->SetDrawColor(225, 230, 235);
        $pdf->Rect(20, $kasten_y, 170, $kasten_ende - $kasten_y, 'D');
        $pdf->SetFillColor($fr, $fg, $fb);
        $pdf->Rect(20, $kasten_y, 1.6, $kasten_ende - $kasten_y, 'F');
        $pdf->SetY($kasten_ende + 7);

        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->Cell(0, 6, dok_pdf_text(t('Verlauf')), 0, 1);
        $pdf->Ln(2);

        $ton = [
            'signed' => [40, 167, 69], 'completed' => [40, 167, 69],
            'declined' => [220, 53, 69], 'deleted' => [220, 53, 69],
            'viewed' => [23, 162, 184], 'locked' => [23, 162, 184],
            'created' => [$fr, $fg, $fb], 'sent' => [$fr, $fg, $fb],
        ];
        $punkt_x = 47;
        $text_x = 53;
        $letzter = null;   // [Seite, y] des vorigen Punkts
        foreach ($events as $e) {
            $detail = trim((string) ($e['detail'] ?? ''));
            $hoehe = 5 + ($detail !== '' ? 4 : 0) + 4.5;
            if ($pdf->GetY() + $hoehe > $pdf->satzEnde()) {
                $pdf->AddPage();
                $letzter = null;
            }
            $y = $pdf->GetY();
            $ts = strtotime((string) $e['created_at']);

            // Linie vom vorigen Punkt bis hierher
            if ($letzter !== null && $letzter[0] === $pdf->PageNo()) {
                $pdf->SetDrawColor(222, 226, 230);
                $pdf->SetLineWidth(0.5);
                $pdf->Line($punkt_x, $letzter[1] + 1.8, $punkt_x, $y + 0.8);
                $pdf->SetLineWidth(0.2);
            }
            $c = $ton[(string) $e['event']] ?? [150, 155, 160];
            $pdf->SetFillColor($c[0], $c[1], $c[2]);
            $pdf->kreis($punkt_x, $y + 2.6, 1.6);
            $letzter = [$pdf->PageNo(), $y + 2.6];

            // Datum und Uhrzeit
            $pdf->SetXY(20, $y);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->Cell(22, 5, $ts ? date('d.m.Y', $ts) : '', 0, 2, 'R');
            $pdf->SetFont('Helvetica', '', 7.5);
            $pdf->SetTextColor(120, 120, 120);
            $pdf->Cell(22, 4, $ts ? date('H:i:s', $ts) : '', 0, 0, 'R');
            $pdf->SetTextColor(0, 0, 0);

            // Ereignis, Person, IP
            $pdf->SetXY($text_x, $y);
            $label = dok_pdf_text(dok_ereignis_label((string) $e['event']));
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->Cell($pdf->GetStringWidth($label) + 1.5, 5, $label, 0, 0);
            $wer = trim((string) $e['actor']);
            if ($wer !== '') {
                $pdf->SetFont('Helvetica', '', 8.5);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->Cell(95 - $pdf->GetStringWidth($label), 5, dok_pdf_text(t('von %s', mb_strimwidth($wer, 0, 45, '…'))), 0, 0);
            }
            $pdf->SetXY(150, $y);
            $pdf->SetFont('Helvetica', '', 7.5);
            $pdf->SetTextColor(120, 120, 120);
            $pdf->Cell(40, 5, dok_pdf_text((string) ($e['ip'] ?? '')), 0, 1, 'R');

            if ($detail !== '') {
                $pdf->SetX($text_x);
                $pdf->Cell(137, 4, dok_pdf_text(mb_strimwidth($detail, 0, 110, '…')), 0, 1);
            }
            $pdf->SetX($text_x);
            $pdf->SetFont('Courier', '', 5.5);
            $pdf->SetTextColor(165, 165, 165);
            $pdf->Cell(137, 3.5, (string) $e['event_hash'], 0, 1);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Ln(2.5);
        }
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', 'I', 7.5);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->MultiCell(0, 4, dok_pdf_text(t('Einfache elektronische Signatur im Sinne von Art. 3 Nr. 10 eIDAS-Verordnung. Sie ersetzt nicht die gesetzliche Schriftform (§ 126 BGB).')), 0, 'L');

        return $pdf->Output('S');
    });
}

/** Lesbarer Name eines Protokollereignisses. */
function dok_ereignis_label(string $ereignis): string
{
    return [
        'created'        => t('Erstellt'),
        'edited'         => t('Bearbeitet'),
        'locked'         => t('Gesperrt'),
        'unlocked'       => t('Entsperrt'),
        'sent'           => t('Versendet'),
        'viewed'         => t('Angesehen'),
        'signed'         => t('Unterschrieben'),
        'declined'       => t('Abgelehnt'),
        'completed'      => t('Abgeschlossen'),
        'mail'           => t('E-Mail'),
        'deleted'        => t('Gelöscht'),
        'signer_added'   => t('Unterzeichner hinzugefügt'),
        'signer_removed' => t('Unterzeichner entfernt'),
    ][$ereignis] ?? $ereignis;
}
