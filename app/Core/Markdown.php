<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Tiny, safe Markdown subset for CMS content. Input is HTML-escaped FIRST, then a fixed set of
 * patterns is converted — so no raw HTML from editors ever reaches the page.
 * Supports: # / ## / ### headings, **bold**, *italic*, [text](https://url), - / 1. lists, paragraphs, > quotes.
 */
final class Markdown
{
    public static function render(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $html = '';
        $list = null;
        $para = [];
        $flushPara = function () use (&$para, &$html): void {
            if ($para) {
                $html .= '<p>' . implode('<br>', $para) . "</p>\n";
                $para = [];
            }
        };
        $closeList = function () use (&$list, &$html): void {
            if ($list) {
                $html .= "</$list>\n";
                $list = null;
            }
        };
        foreach ($lines as $raw) {
            $line = rtrim($raw);
            if (trim($line) === '') {
                $flushPara();
                $closeList();
                continue;
            }
            if (preg_match('/^(#{1,3})\s+(.*)$/', $line, $m)) {
                $flushPara();
                $closeList();
                $lvl = strlen($m[1]) + 1; // h2..h4
                $html .= "<h$lvl>" . self::inline($m[2]) . "</h$lvl>\n";
            } elseif (preg_match('/^\s*[-*]\s+(.*)$/', $line, $m)) {
                $flushPara();
                if ($list !== 'ul') {
                    $closeList();
                    $html .= "<ul>\n";
                    $list = 'ul';
                }
                $html .= '<li>' . self::inline($m[1]) . "</li>\n";
            } elseif (preg_match('/^\s*\d+[.)]\s+(.*)$/', $line, $m)) {
                $flushPara();
                if ($list !== 'ol') {
                    $closeList();
                    $html .= "<ol>\n";
                    $list = 'ol';
                }
                $html .= '<li>' . self::inline($m[1]) . "</li>\n";
            } elseif (preg_match('/^>\s?(.*)$/', $line, $m)) {
                $flushPara();
                $closeList();
                $html .= '<blockquote class="blockquote border-start border-3 ps-3">' . self::inline($m[1]) . "</blockquote>\n";
            } else {
                $closeList();
                $para[] = self::inline($line);
            }
        }
        $flushPara();
        $closeList();
        return $html;
    }

    private static function inline(string $s): string
    {
        $s = htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<!\*)\*(?!\s)(.+?)(?<!\s)\*(?!\*)/', '<em>$1</em>', $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/|mailto:)[^)\s]+)\)/', function ($m) {
            $href = $m[2];
            $ext = str_starts_with($href, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '';
            return '<a href="' . $href . '"' . $ext . '>' . $m[1] . '</a>';
        }, $s);
        return $s;
    }
}
