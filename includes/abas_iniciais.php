<?php
if (!function_exists('iniciais')) {
    function iniciais(string $nome): string {
        $partes = preg_split('/\s+/', trim($nome));
        preg_match('/^./u', $partes[0], $a);
        preg_match('/^./u', count($partes) > 1 ? end($partes) : '', $b);
        return ($a[0] ?? '') . ($b[0] ?? '');
    }
}
