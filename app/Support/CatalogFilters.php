<?php

namespace App\Support;

/**
 * The catalog's filters as they appear in the URL (the #[Url(as: …)] keys
 * of site.project-catalog; CatalogFiltersTest keeps both lists equal).
 * With any of them set, the page is not indexed. The page number
 * ("pagina") and parameters such as utm_* are not filters.
 */
final class CatalogFilters
{
    public const KEYS = ['pais', 'departamento', 'municipio', 'zona', 'tipo', 'tamano', 'precio_hasta', 'amenidad'];

    /**
     * @param  array<array-key, mixed>  $query
     */
    public static function present(array $query): bool
    {
        foreach (self::KEYS as $key) {
            if (filled($query[$key] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
