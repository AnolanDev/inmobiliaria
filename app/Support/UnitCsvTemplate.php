<?php

namespace App\Support;

/**
 * The template for loading units: as Excel in Spanish opens it (UTF-8 with
 * BOM, ";" as the separator, comma decimals), with invented example rows
 * and comment rows ("#") that explain each column. The comments are
 * ignored when the file is loaded.
 */
final class UnitCsvTemplate
{
    public static function contents(): string
    {
        $lines = [
            '# '.__('Units template. Rows starting with # are ignored: you may delete them.'),
            '# '.__('code: unique in the project, up to 30 characters. Format the column as text so Excel keeps leading zeros.'),
            '# '.__('type: lote, casa or apartamento.'),
            '# '.__('area_m2: square metres with a decimal comma and no thousands separator, for example 212,35.'),
            '# '.__('price_per_m2: whole pesos, with or without thousands dots (350.000 or 350000). Empty: the project\'s reference value.'),
            '# '.__('status: disponible or bloqueado. Empty: disponible.'),
            '# '.__('The price is not written: it is area × value per m², rounded to the thousand.'),
            'code;type;area_m2;price_per_m2;status;description',
            'A-01;lote;212,35;;disponible;Lote esquinero con vista al lago',
            'A-02;lote;180;350.000;disponible;',
            'B-01;casa;96,5;1.200.000;bloqueado;Casa modelo',
        ];

        return "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
    }
}
