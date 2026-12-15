<?php
// Faktura som PDF för en annonsbeställning. Ingen moms.
// Fakturanumret är beställningens referens (0012), och betalningen ska märkas "branden 0012".
// PDF:en byggs här utan extra bibliotek (bara text och linjer, typsnittet Helvetica).

declare(strict_types=1);

final class Pdf
{
    private array $ops = [];
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, bool $right = false): void
    {
        $t = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        if ($right) $x -= self::width($t, $size, $bold);
        $t = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $t);
        $this->ops[] = sprintf('BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $x, 842 - $y, $t);
    }
    public function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.6, string $gray = '0.75'): void
    {
        $this->ops[] = sprintf('%s G %.2F w %.2F %.2F m %.2F %.2F l S', $gray, $w, $x1, 842 - $y1, $x2, 842 - $y2);
    }
    public function box(float $x, float $y, float $w, float $h, string $gray = '0.95'): void
    {
        $this->ops[] = sprintf('%s g %.2F %.2F %.2F %.2F re f 0 g', $gray, $x, 842 - $y - $h, $w, $h);
    }
    // Ungefärlig textbredd (Helvetica ~0.5 em per tecken, fet lite bredare) för högerställda belopp.
    private static function width(string $t, float $size, bool $bold): float
    {
        $w = 0.0;
        foreach (str_split($t) as $c) $w += str_contains(' .,:;il1|()', $c) ? 0.28 : (ctype_upper($c) || str_contains("MW\xC5\xC4\xD6", $c) ? 0.67 : 0.53);
        return $w * $size * ($bold ? 1.05 : 1.0);
    }
    public function output(): string
    {
        $content = implode("\n", $this->ops);
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream",
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [];
        foreach ($objs as $i => $o) { $offsets[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n"; }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
        return $pdf . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}

function invoice_dates(array $ad): array
{
    $date = !empty($ad['invoiceDate']) ? $ad['invoiceDate'] : today();
    $days = (int) (DB::$d['settings']['invoiceDueDays'] ?? 30) ?: 30;
    return [$date, date('Y-m-d', strtotime("$date +$days days"))];
}

function invoice_pdf(array $ad): string
{
    $en = ($ad['lang'] ?? 'sv') === 'en';
    $L = $en
        ? ['INVOICE', 'Invoice no.', 'Invoice date', 'Due date', 'Customer', 'Your reference', 'Reg. no.', 'Description', 'Amount', 'Total to pay', 'How to pay', 'Bank giro', 'Swish', 'Message / reference', 'Please always state the reference so that we can match your payment.', 'Thank you for supporting the rebuilding after the fire in Gnarp.', 'Sponsorship', 'rebuilding of', 'No VAT is charged.']
        : ['FAKTURA', 'Fakturanummer', 'Fakturadatum', 'Förfallodag', 'Kund', 'Er referens', 'Org.nr', 'Beskrivning', 'Belopp', 'Att betala', 'Så här betalar ni', 'Bankgiro', 'Swish', 'Meddelande / referens', 'Ange alltid referensen, så att vi kan koppla betalningen till er beställning.', 'Tack för att ni stödjer återuppbyggnaden efter branden i Gnarp.', 'Sponsring', 'återuppbyggnaden av', 'Moms tas inte ut.'];
    $o = org($ad['org'] ?? 'hosianna');
    $ref = pay_ref($ad['orderNo']);
    $no = str_pad((string) (int) $ad['orderNo'], 4, '0', STR_PAD_LEFT);
    [$date, $due] = invoice_dates($ad);
    $lang = $en ? 'en' : 'sv';
    $p = new Pdf();

    // Avsändare
    $p->text(50, 70, $o['name'], 16, true);
    $y = 90;
    foreach (array_filter([$o['address'] ?? '', !empty($o['orgNumber']) ? $L[6] . ' ' . $o['orgNumber'] : '', $o['email'] ?? '', $o['phone'] ?? '']) as $row) { $p->text(50, $y, $row, 9); $y += 13; }
    // Fakturahuvud
    $p->text(545, 70, $L[0], 22, true, true);
    $p->text(380, 96, $L[1], 9); $p->text(545, 96, $no, 9, true, true);
    $p->text(380, 110, $L[2], 9); $p->text(545, 110, $date, 9, false, true);
    $p->text(380, 124, $L[3], 9); $p->text(545, 124, $due, 9, true, true);
    $p->text(380, 138, $L[13], 9); $p->text(545, 138, $ref, 9, true, true);

    // Kund
    $p->text(50, 175, strtoupper($L[4]), 8, true);
    $p->text(50, 192, $ad['company'] ?? '', 11, true);
    $y = 207;
    $rows = array_merge(
        preg_split('/\r\n|\r|\n/', trim((string) ($ad['invoiceAddress'] ?? ''))) ?: [],
        [!empty($ad['orgNumber']) ? $L[6] . ' ' . $ad['orgNumber'] : '', !empty($ad['invoiceRef']) ? $L[5] . ': ' . $ad['invoiceRef'] : (!empty($ad['contactName']) ? $L[5] . ': ' . $ad['contactName'] : '')]
    );
    foreach (array_filter($rows, fn($r) => trim((string) $r) !== '') as $r) { $p->text(50, $y, $r, 9); $y += 13; }

    // Rader
    $y = max($y + 25, 290);
    $p->box(50, $y - 14, 495, 22);
    $p->text(58, $y, $L[7], 9, true); $p->text(537, $y, $L[8], 9, true, true);
    $y += 26;
    $pkg = $ad['packageName'] ?? '';
    $p->text(58, $y, $L[16] . ($pkg ? ' – ' . $pkg : '') . ', ' . $L[17] . ' ' . $o['name'], 10);
    $p->text(537, $y, kr($ad['price'] ?? 0, $lang), 10, false, true);
    $y += 10; $p->line(50, $y, 545, $y);
    $y += 22;
    $p->text(380, $y, $L[9], 11, true); $p->text(537, $y, kr($ad['price'] ?? 0, $lang), 12, true, true);
    $y += 16; $p->text(537, $y, $L[18], 8, false, true);

    // Betalning
    $y += 40;
    $p->box(50, $y - 16, 495, 96, '0.93');
    $p->text(62, $y, $L[10], 11, true);
    $y += 20;
    if (!empty($o['bankgiro'])) { $p->text(62, $y, $L[11], 10); $p->text(200, $y, $o['bankgiro'], 10, true); $y += 15; }
    if (!empty($o['swish'])) { $p->text(62, $y, $L[12], 10); $p->text(200, $y, $o['swish'], 10, true); $y += 15; }
    $p->text(62, $y, $L[13], 10); $p->text(200, $y, $ref, 10, true); $y += 15;
    $p->text(62, $y, $L[3], 10); $p->text(200, $y, $due, 10, true);
    $y += 40;
    $p->text(50, $y, $L[14], 9);

    // Sidfot
    $p->line(50, 780, 545, 780);
    $p->text(50, 796, $L[15], 9);
    $p->text(50, 810, base_url(), 8);
    return $p->output();
}

function invoice_filename(array $ad): string { return 'faktura-' . str_pad((string) (int) $ad['orderNo'], 4, '0', STR_PAD_LEFT) . '.pdf'; }

// Skickar fakturan som bilaga till företagets fakturamejl. Fakturadatum sätts första gången.
function send_invoice(int $i): array
{
    $ad = &DB::$d['ads'][$i];
    $ad['invoiceDate'] ??= today();
    [, $due] = invoice_dates($ad);
    $en = ($ad['lang'] ?? 'sv') === 'en'; $o = org($ad['org'] ?? 'hosianna'); $ref = pay_ref($ad['orderNo']);
    $to = ($ad['invoiceEmail'] ?? '') ?: ($ad['email'] ?? '');
    $subject = $en ? "Invoice $ref – {$o['name']}" : "Faktura $ref – {$o['name']}";
    $text = $en
        ? "Hello,\n\nThank you for supporting the rebuilding of {$o['name']} after the fire in Gnarp.\n\nPlease find the invoice attached.\nAmount: " . kr($ad['price'], 'en') . "\nDue date: $due\nPlease state \"$ref\" when paying.\n\nKind regards\n{$o['name']}"
        : "Hej!\n\nTack för att ni stödjer återuppbyggnaden av {$o['name']} efter branden i Gnarp.\n\nFakturan finns som bilaga.\nBelopp: " . kr($ad['price'], 'sv') . "\nFörfallodag: $due\nAnge \"$ref\" när ni betalar.\n\nVarma hälsningar\n{$o['name']}";
    $copy = $ad; unset($ad);
    $r = send_mail($to, $subject, $text, [[invoice_filename($copy), 'application/pdf', invoice_pdf($copy)]]);
    DB::$d['ads'][$i]['invoiceSentAt'] = now_iso();
    DB::$d['ads'][$i]['invoiceSentTo'] = $to;
    DB::save();
    return $r;
}
