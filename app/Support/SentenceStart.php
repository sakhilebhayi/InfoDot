<?php

namespace App\Support;

/**
 * Puts a title in the middle of a sentence. Only the first letter is lowered, and not even that when the first word is an abbreviation
 * ("VAT return filed" stays as it is; "Monthly payroll and EMP201" becomes "monthly payroll and EMP201").
 */
final class SentenceStart
{
    public static function lower(string $title): string
    {
        $first = (string) strtok($title, ' ');
        $letters = (string) preg_replace('/[^\p{L}]/u', '', $first);

        if (mb_strlen($letters) > 1 && mb_strtoupper($letters) === $letters) {
            return $title;
        }

        return mb_strtolower(mb_substr($title, 0, 1)).mb_substr($title, 1);
    }
}
