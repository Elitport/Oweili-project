<?php
/* =====================================================================
 *  art_types.php — single source of truth for artwork types (slug + labels).
 *  Include where needed:  $ART_TYPES = require __DIR__ . '/art_types.php';
 *  Keys are the DB values stored in artworks.type (VARCHAR).
 *
 *  The 50 styles come from assets/js/art_styles.js (the encyclopedia), so
 *  names are never typed twice: key = style id, 'cat' = its encyclopedia
 *  group (traditional | digital | heritage | contemporary | nature | photography).
 *  The Digital and Photography styles are hidden ('legacy', 6 Nov 2026). The upload form offers the
 *  9 topics of owArtTopics() (artwork_lib.php). Older types that some artworks still use are kept with 'legacy' => true:
 *  they still show their label, but the upload form no longer offers them.
 * ===================================================================== */
/* Art Styles is painting and drawing only for now (owner, 8 Nov 2026). These 15 styles are hidden
   everywhere (Art Styles, Gallery filters, artist profile, admin lists), never deleted: an artwork that
   has one keeps its label. One switch brings them all back: Admin → Settings → "Hidden for now"
   (site_settings more_styles_on = '1', gallery_lib.php OW_HIDDEN_PARTS 'more_styles'). */
if (!defined('OW_MORE_STYLES')) define('OW_MORE_STYLES', [
    'stained_glass', 'mosaic', 'islamic_mosaic', 'islamic_geometric', 'islamic_ornament', 'egyptian_linen', 'textile',
    'manuscript', 'collage', 'conceptual', 'performance', 'architectural', 'printmaking', 'ukiyo_e', 'calligraphy',
]);
/* Painting styles added to Art Styles on 21 and 22 Nov 2026 (owner) that are on Art Styles only, like Sculpture: the Gallery,
   the upload, the artist profile and the admin lists stay as they were, so they are never offered there */
if (!defined('OW_STYLES_ONLY')) define('OW_STYLES_ONLY', ['glass_painting', 'fabric_painting', 'murals', 'miniature_painting', 'coffee_painting', 'gold_illumination']);
/* Three of the hidden styles that ARE shown on Art Styles (in the painting group) and offered as course styles under
   Painting, while the switch stays off (owner, 22 Nov 2026). They stay out of the Gallery, the upload and the profile lists */
if (!defined('OW_MORE_SHOWN')) define('OW_MORE_SHOWN', ['calligraphy', 'islamic_geometric', 'islamic_ornament']);
/* The two Gallery / upload topics that belong to the same hidden styles (owner, 8 Nov 2026), under the same switch */
if (!defined('OW_MORE_TOPICS')) define('OW_MORE_TOPICS', ['calligraphy', 'islamic_ornament']);
if (!function_exists('owMoreStylesOn')) {
    function owMoreStylesOn(): bool {
        static $on = null;
        if ($on !== null) return $on;
        if (function_exists('owSetting')) return $on = (owSetting('more_styles_on', '0') === '1');
        $on = false;
        try {
            if (function_exists('getDB')) {
                $st = getDB()->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ?');
                $st->execute(['more_styles_on']);
                $on = ((string) $st->fetchColumn() === '1');
            }
        } catch (Throwable $e) { $on = false; }
        return $on;
    }
}
if (!function_exists('owLoadArtTypes')) {
    function owLoadArtTypes(): array {
        static $types = null;
        if ($types !== null) return $types;
        $types = [];
        $js = @file_get_contents(__DIR__ . '/assets/js/art_styles.js');
        if ($js !== false && ($p = strpos($js, 'OW_ART_STYLES =')) !== false) {
            $list = json_decode(rtrim(trim(substr($js, $p + strlen('OW_ART_STYLES ='))), ';'), true);
            foreach (is_array($list) ? $list : [] as $s) {
                if (!isset($s['id'], $s['cat'], $s['en']['name'], $s['ar']['name'])) continue;
                $types[(string) $s['id']] = ['en' => (string) $s['en']['name'], 'ar' => (string) $s['ar']['name'], 'cat' => (string) $s['cat']];
                /* ERTSSAM is handmade art only (owner, 6 Nov 2026): Digital and Photography styles are
                   hidden, not deleted. They keep their label for any artwork that has one */
                if (in_array((string) $s['cat'], ['digital', 'photography'], true)) $types[(string) $s['id']]['legacy'] = true;
                if (in_array((string) $s['id'], OW_MORE_STYLES, true) && !owMoreStylesOn()) $types[(string) $s['id']]['legacy'] = true;
                /* Sculpture and Handmade jewellery (owner, 21 Nov 2026) are on Art Styles only: the Gallery, the upload,
                   the artist profile and the admin lists stay painting only, so they are never offered there */
                if (in_array((string) $s['cat'], ['sculpture', 'jewellery', 'pottery', 'textiles'], true) || in_array((string) $s['id'], OW_STYLES_ONLY, true)) $types[(string) $s['id']]['legacy'] = true;   // + Pottery & ceramics, Textiles and the 3 Art Styles-only painting styles (21 Nov 2026)
            }
        }
        /* two topics of the upload form that are not an Explore style (owner, 6 Nov 2026) */
        $types += [
            'charcoal_pencil' => ['en' => 'Charcoal and Pencil', 'ar' => 'الفحم والرصاص',  'cat' => 'traditional', 'topic_only' => true],
            'saudi_heritage'  => ['en' => 'Saudi Heritage',      'ar' => 'التراث السعودي', 'cat' => 'heritage',    'topic_only' => true],
        ];
        $legacy = [
            'vector_art'  => ['en' => 'Vector Art',  'ar' => 'فن المتجهات',      'cat' => 'digital'],
            '3d'          => ['en' => '3D Art',      'ar' => 'فن ثلاثي الأبعاد', 'cat' => 'digital'],
            'digital_art' => ['en' => 'Digital Art', 'ar' => 'فن رقمي',          'cat' => 'digital'],
            'mixed_media' => ['en' => 'Mixed Media', 'ar' => 'وسائط مختلطة',     'cat' => 'contemporary'],
            'photography' => ['en' => 'Photography', 'ar' => 'تصوير فوتوغرافي',  'cat' => 'photography'],
            'sculpture'   => ['en' => 'Sculpture',   'ar' => 'نحت',              'cat' => ''],
            'other'       => ['en' => 'Other',       'ar' => 'أخرى',             'cat' => ''],
        ];
        foreach ($legacy as $k => $v) {
            if (!isset($types[$k])) $types[$k] = $v + ['legacy' => true];
        }
        return $types;
    }
}
return owLoadArtTypes();
