<?php

declare(strict_types=1);

namespace App\Service;

final class TextNormalizer
{
    /**
     * Приводит HTML к чистому тексту для индекса: вырезает контент служебных
     * тегов, декодирует сущности, убирает невидимые символы и схлопывает пробелы.
     */
    public function toPlainText(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        // strip_tags не удаляет внутренние содержимое этих тегов — вырезаем руками
        $html = preg_replace('#<(script|style|noscript|iframe)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;

        // Декодируем сущности: &nbsp; -> NBSP, &lt;b&gt; -> <b>
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $text = strip_tags($html);

        // Невидимые символы -> обычный пробел
        $text = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\t", "\r", "\n"], ' ', $text);

        // Управляющие символы
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $text) ?? $text;

        // Схлопываем все пробелы
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
