<?php
// Menu "Exportar": Excel, CSV, Word, OpenDocument e PDF. $abas = ['Nome da aba' => [[cabeçalho...], [linha...]]]
function botaoExportar(string $arquivo, string $titulo, array $abas, bool $pdf = true): void
{
    static $carregado = false;
    if (!$carregado) {
        $carregado = true;
        echo '<link rel="stylesheet" href="assets/planilha.css?v=1">'
           . '<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js" integrity="sha384-EnyY0/GSHQGSxSgMwaIPzSESbqoOLSexfnSMN2AP+39Ckmn92stwABZynq1JyzdT" crossorigin="anonymous" defer></script>'
           . '<script src="assets/exportar.js?v=1" defer></script>';
    }
    $json = json_encode(['arquivo' => $arquivo, 'titulo' => $titulo, 'abas' => $abas], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    echo '<div class="exportar naoimprime"><details><summary class="botao sec">Exportar ▾</summary><div>'
       . '<button type="button" data-formato="xlsx">Excel (.xlsx)</button>'
       . '<button type="button" data-formato="csv">CSV (.csv)</button>'
       . '<button type="button" data-formato="doc">Word (.doc)</button>'
       . '<button type="button" data-formato="ods">LibreOffice (.ods)</button>'
       . ($pdf ? '<button type="button" data-formato="pdf">PDF / imprimir</button>' : '')
       . '</div></details><script type="application/json">' . $json . '</script></div>';
}
