<?php
/**
 * @package     com_fgsystemreport
 * @copyright   (C) 2026 Fero
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Fg\Component\Fgsystemreport\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Finds published menu items whose target article or category is gone, in the
 * trash or unpublished (the visitor gets a 404 or an empty page). Only the
 * database is used. Pure parts here are covered by tests/MenuTargetTest.php.
 *
 * @since  1.18.21
 */
final class MenuTargetHelper
{
    /**
     * What a com_content menu link points to.
     *
     * @param   string  $link  the `link` column of #__menu
     *
     * @return  array{type:string,id:int}|null  type 'article' or 'category'; null when it points to no single article or category
     */
    public static function parseTarget(string $link): ?array
    {
        $query = (string) parse_url(html_entity_decode($link), PHP_URL_QUERY);
        parse_str($query, $q);

        if (($q['option'] ?? '') !== 'com_content') {
            return null;
        }

        $view = (string) ($q['view'] ?? '');
        $id   = (int) ($q['id'] ?? 0);

        if ($view === 'article' && $id > 0) {
            return ['type' => 'article', 'id' => $id];
        }

        // "categories" lists the children of a category; id 0 and 1 are the root.
        if (($view === 'category' && $id > 0) || ($view === 'categories' && $id > 1)) {
            return ['type' => 'category', 'id' => $id];
        }

        return null;
    }

    /**
     * Reason code for a target, or '' when it is fine.
     *
     * @param   string    $type   'article' or 'category'
     * @param   int|null  $state  state (article) / published (category); null = no such record
     */
    public static function problem(string $type, ?int $state): string
    {
        if ($state === null) {
            return $type . '_missing';
        }

        if ($state === -2) {
            return $type . '_trashed';
        }

        // 2 = archived: still shown. 1 = published. 0 = unpublished.
        return $state === 0 ? $type . '_unpublished' : '';
    }

    /**
     * @param   array  $items     rows with id, title, link
     * @param   array  $articles  article id => state
     * @param   array  $cats      category id => published
     *
     * @return  array  list of ['menu' => id, 'title' => string, 'reason' => code, 'target' => id]
     */
    public static function findProblems(array $items, array $articles, array $cats): array
    {
        $out = [];

        foreach ($items as $item) {
            $item   = (array) $item;
            $target = self::parseTarget((string) ($item['link'] ?? ''));

            if ($target === null) {
                continue;
            }

            $map    = $target['type'] === 'article' ? $articles : $cats;
            $state  = array_key_exists($target['id'], $map) ? (int) $map[$target['id']] : null;
            $reason = self::problem($target['type'], $state);

            if ($reason !== '') {
                $out[] = ['menu' => (int) ($item['id'] ?? 0), 'title' => (string) ($item['title'] ?? ''), 'reason' => $reason, 'target' => $target['id']];
            }
        }

        return $out;
    }
}
