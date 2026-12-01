<?php

declare(strict_types=1);

namespace App\Lead\Controller\Admin;

/**
 * Адрес возврата в список обращений с фильтрами. Принимается только адрес самого
 * списка: произвольный адрес из запроса был бы open redirect.
 */
final class LeadListReturnUrl
{
    public static function accept(string $value): ?string
    {
        return 1 === preg_match('~^/admin/leads(?:\?[^\s#]*)?\z~', $value) ? $value : null;
    }
}
