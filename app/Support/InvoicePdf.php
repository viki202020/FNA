<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

/**
 * The PDF copy of a sales invoice, credit note or debit note. Made automatically when the document is posted and kept in
 * storage/app/invoice-pdfs (outside the web root); it is served only through a signed-in, company-scoped route.
 */
class InvoicePdf
{
    public static function path($doc)
    {
        $dir = storage_path('app/invoice-pdfs/' . (int) $doc->merchant_id);
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        return $dir . '/' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($doc->number ?: 'draft-' . $doc->id)) . '.pdf';
    }

    /** Amount in words in the Indian system (lakh, crore), for example "Rupees One Lakh Eighteen Thousand Only". */
    public static function words($amount)
    {
        $rupees = (int) floor($amount); $paise = (int) round(($amount - $rupees) * 100);
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = fn($n) => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        $three = fn($n) => trim(($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '') . $two($n % 100));
        $w = function ($n) use ($two, $three) {
            if ($n === 0) { return 'Zero'; }
            $out = '';
            foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand'] as $div => $name) {
                if ($n >= $div) { $out .= $two(intdiv($n, $div)) . ' ' . $name . ' '; $n %= $div; }
            }
            return trim($out . ($n ? $three($n) : ''));
        };
        return 'Rupees ' . $w($rupees) . ($paise ? ' and ' . $w($paise) . ' Paise' : '') . ' Only';
    }

    public static function render($docId)
    {
        $doc = DB::table('billing_docs')->where('id', $docId)->first();
        $lines = DB::table('billing_doc_lines')->where('doc_id', $docId)->get();
        $party = DB::table('customer')->where('id', $doc->party_id)->first();
        $entity = DB::table('entity')->where('merchant_id', $doc->merchant_id)->first();
        $orig = $doc->against_id ? DB::table('billing_docs')->where('id', $doc->against_id)->first() : null;
        $html = view('billing.pdf', ['doc' => $doc, 'lines' => $lines, 'party' => $party, 'entity' => $entity, 'orig' => $orig, 'words' => self::words((float) $doc->total)])->render();
        $o = new Options(); $o->set('isRemoteEnabled', false); $o->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($o); $pdf->setPaper('A4'); $pdf->loadHtml($html); $pdf->render();
        return $pdf->output();
    }

    /** Writes the PDF next to the others. Never throws: a PDF problem must not stop a document being posted. */
    public static function save($docId)
    {
        try {
            $doc = DB::table('billing_docs')->where('id', $docId)->first();
            if (!$doc || !in_array($doc->kind, ['sales', 'credit', 'debit']) || !$doc->number) { return null; }
            $path = self::path($doc);
            file_put_contents($path, self::render($docId));
            return $path;
        } catch (\Throwable $e) {
            \Log::warning('Invoice PDF not saved: ' . $e->getMessage());
            return null;
        }
    }
}
