<?php

namespace App\Support;

/** HTML to a PDF download, built on the server so it does not depend on the browser's print step. */
class Pdf
{
    public static function download(string $html, string $filename)
    {
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $mpdf = new \Mpdf\Mpdf(['tempDir' => $dir, 'mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12, 'default_font' => 'dejavusans']);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '-', $filename).'.pdf"']);
    }
}
