<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Words a recall notice must not use (Regulation 2023/988, Article
 * 36(2)(c)): they play down the risk. Checked in the languages shops
 * write recall notices in most often.
 */
final class RecallWording
{
    private const PATTERNS = [
        // English, the wording of the Regulation.
        '/\bvoluntar(?:y|ily)\b/iu',
        '/\bprecaution(?:ary)?\b/iu',
        '/\bdiscretionary\b/iu',
        '/\bin\s+(?:rare|specific)\s+(?:situations|cases)\b/iu',
        '/\bno\s+(?:reported\s+)?(?:accidents?|incidents?|injur(?:y|ies))\b/iu',
        '/\b(?:accidents?|incidents?|injur(?:y|ies))\s+(?:have|has)\s+(?:not\s+)?(?:yet\s+)?been\s+reported\b/iu',
        // German.
        '/\bfreiwillig\w*/iu',
        '/\bvorsorglich\w*/iu',
        '/\bin\s+seltenen\s+f(?:ä|ae)llen\b/iu',
        '/\bkeine\s+(?:unf(?:ä|ae)lle|verletzungen)\b/iu',
        // French.
        '/\bvolontaire\w*/iu',
        '/\bpar\s+pr(?:é|e)caution\b/iu',
        // Ukrainian and Russian.
        '/добровільн\w*/iu',
        '/добровольн\w*/iu',
        '/запобіжн\w*/iu',
        '/предупредительн\w*/iu',
        '/мер[аыу]\s+предосторожности/iu',
    ];

    /**
     * Phrases found, as written in the text.
     *
     * @return list<string>
     */
    public static function find(string $text): array
    {
        $found = [];

        foreach (self::PATTERNS as $pattern) {
            if (preg_match_all($pattern, $text, $matches) > 0) {
                foreach ($matches[0] as $match) {
                    $found[mb_strtolower($match)] = $match;
                }
            }
        }

        return array_values($found);
    }

    /**
     * @return list<string>
     */
    public static function inRecall(Recall $recall): array
    {
        return self::find(implode("\n", [$recall->title, $recall->hazard, $recall->action, $recall->remedyNote, $recall->idLocation]));
    }
}
