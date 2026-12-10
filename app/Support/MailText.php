<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * A line of an email that contains people's own words: names, job titles,
 * application messages and comments.
 *
 * Laravel's emails are written in Markdown, so text such as
 * "[Claim RM500](https://...)" or "![](https://...)" would become a real
 * link or a hidden image inside an official email. Here every character that
 * means something in Markdown or HTML is written as a character reference,
 * which Markdown always shows as plain text. The plain-text copy of the email
 * decodes them again, so both copies read exactly as typed.
 *
 *     MailText::line(':name applied for ":title".', ['name' => $worker->name, 'title' => $job->title])
 */
final class MailText
{
    private const SAFE = [
        '&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#039;',
        '\\' => '&#92;', '`' => '&#96;', '*' => '&#42;', '_' => '&#95;', '~' => '&#126;',
        '[' => '&#91;', ']' => '&#93;', '(' => '&#40;', ')' => '&#41;', '{' => '&#123;', '}' => '&#125;',
        '!' => '&#33;', '#' => '&#35;', '|' => '&#124;', '+' => '&#43;', '-' => '&#45;', '.' => '&#46;',
        '=' => '&#61;', ':' => '&#58;',
    ];

    /**
     * @param  array<string, string|int|float|null>  $values  each :key in the sentence is replaced by its value
     */
    public static function line(string $sentence, array $values = []): HtmlString
    {
        // The sentence itself is escaped too, so the :keys are found by their escaped form.
        $html = self::escape($sentence);
        $swap = [];
        foreach ($values as $key => $value) {
            $swap[self::escape(':'.$key)] = self::escape((string) $value);
        }

        // One pass, so a value is never searched for keys. Line breaks become spaces, as in Laravel's own lines.
        return new HtmlString(trim((string) preg_replace('/\s+/u', ' ', strtr($html, $swap))));
    }

    public static function escape(string $text): string
    {
        return strtr($text, self::SAFE);
    }
}
