<?php

namespace App\Services\Navigation;

/** Navigation visibility is a presentation preference, never authorization. */
final class MenuConfiguration
{
    public const PLACEMENTS = ['auto', 'primary', 'more'];
    public const AUDIENCES = ['all', 'guest', 'user', 'hidden'];

    public static function visible(object $record, bool $signedIn): bool
    {
        return match ($record->audience ?? 'all') {
            'all' => true,
            'guest' => !$signedIn,
            'user' => $signedIn,
            default => false,
        };
    }

    public static function safeLink(string $link): bool
    {
        if ($link === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $link)) {
            return false;
        }
        if (str_starts_with($link, '#')) {
            return true;
        }
        if (str_starts_with($link, '/')) {
            return !str_starts_with($link, '//');
        }
        return filter_var($link, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($link, PHP_URL_SCHEME)), ['http', 'https'], true)
            && parse_url($link, PHP_URL_USER) === null;
    }

    /** Validate a complete two-level tree for one language before any writes. */
    public static function reorder(array $tree, array $allowedIds): array
    {
        if (!array_is_list($tree)) {
            throw new \InvalidArgumentException('Invalid menu tree.');
        }
        $allowed = array_fill_keys(array_map('intval', $allowedIds), true);
        $result = [];
        $add = static function ($node, ?int $parent, int $order) use (&$result, $allowed): int {
            $id = is_array($node) ? ($node['id'] ?? null) : null;
            if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || !isset($allowed[(int) $id]) || isset($result[(int) $id])) {
                throw new \InvalidArgumentException('Unknown or repeated menu ID.');
            }
            $id = (int) $id;
            $result[$id] = ['parent_id' => $parent, 'order' => $order];
            return $id;
        };
        foreach ($tree as $i => $node) {
            $parent = $add($node, null, $i + 1);
            $children = $node['children'] ?? [];
            if (!is_array($children) || !array_is_list($children)) {
                throw new \InvalidArgumentException('Invalid child list.');
            }
            foreach ($children as $j => $child) {
                $add($child, $parent, $j + 1);
                if (array_key_exists('children', $child) && $child['children'] !== []) {
                    throw new \InvalidArgumentException('Only two menu levels are supported.');
                }
            }
        }
        if (count($result) !== count($allowed)) {
            throw new \InvalidArgumentException('Menu tree is incomplete. Reload the editor.');
        }
        return $result;
    }
}
