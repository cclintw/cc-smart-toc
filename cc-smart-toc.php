<?php
/*
 * Plugin Name: Smart Table of Contents
 * Description: A powerful and flexible Table of Contents plugin: supports H2–H6 extraction, numbering, scrollspy, and multiple display positions.
 * Version: 1.0.0
 * Author: Chance Lin
 * Text Domain: cc-smart-toc
 * Domain Path: /languages
 * Author URI: https://cclin.cc
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

if (!defined('ABSPATH')) {
    exit;
}

define('CC_TOC_PATH', plugin_dir_path(__FILE__));
define('CC_TOC_URL', plugin_dir_url(__FILE__));


/**
 * Global cache for TOC + processed content（a-5：以 post ID 當 key）
 */
global $cc_smart_toc_cache;
$cc_smart_toc_cache = [];

/**
 * Main Class: CC_Smart_TOC
 */
class CC_Smart_TOC
{
    public function __construct()
    {
       
        /** 1. Admin Settings */
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'load_admin_page']);


        /** 2~4. TOC Functions */
        add_filter('the_content', [$this, 'auto_insert'], 9);
        add_action('wp_footer', [$this, 'left_output']);

        /** 5. Shortcode */
        add_shortcode('cc_toc', [$this, 'shortcode']);


        /** 6. admin CSS + JS */
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);

        /** 7. Frontend CSS + JS */
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets'], 9997);
        add_action('wp_head', [$this, 'output_custom_vars'], 9998);
        add_action('wp_head', [$this, 'output_custom_css'], 9999);


        /** 8. Gutenberg Block */
        add_action('init', [$this, 'register_block']);
        add_action('enqueue_block_editor_assets', [$this, 'block_editor_assets'], 9999);


        /** 9. exclude terms / posts */
        add_action('wp_ajax_cc_toc_search_terms', [$this, 'ajax_search_terms']);
        add_action('wp_ajax_cc_toc_search_posts', [$this, 'ajax_search_posts']);

        add_action('widgets_init', function () {
            register_widget('CC_Smart_TOC_Widget');
        });

    }


    /*--------------------------------------------------------------
        1. Admin Settings
    --------------------------------------------------------------*/
    public function add_admin_menu()
    {
        add_options_page(
            __('CC TOC Settings', 'cc-smart-toc'),
            __('Smart TOC', 'cc-smart-toc'),
            'manage_options',
            'cc-toc',
            [$this, 'render_settings_page']
        );
    }
    public function register_settings()
    {
        /**
 * Shared sanitize helpers (used only within this function to avoid affecting other structures)
 */
        $bool01 = function ($v) {
            return !empty($v) ? 1 : 0;
        };

        $enum = function ($v, array $allowed, $default) {
            $v = is_string($v) ? sanitize_key($v) : '';
            return in_array($v, $allowed, true) ? $v : $default;
        };

        $int_range = function ($v, $min, $max, $default) {
            $v = is_numeric($v) ? (int) $v : $default;
            if ($v < $min) {
                $v = $min;
            }
            if ($v > $max) {
                $v = $max;
            }
            return $v;
        };

        $sanitize_post_types = function ($value) {
            $value = (array) $value;
            $value = array_values(array_filter(array_map('sanitize_key', $value)));

            $objects = get_post_types(['public' => true], 'objects');

            $deny = ['attachment', 'product_variation'];
            $allowed = [];

            foreach ((array) $objects as $pt => $obj) {
                if (in_array($pt, $deny, true)) {
                    continue;
                }
                if (!empty($obj->_builtin)) {
                    if (!in_array($pt, ['post', 'page', 'product'], true)) {
                        continue;
                    }
                }
                $allowed[] = $pt;
            }

            return array_values(array_intersect($value, $allowed));
        };

        $sanitize_positions = function ($value) {
            $value = (array) $value;
            $value = array_values(array_filter(array_map('sanitize_key', $value)));
            $allowed = ['top', 'left'];
            $value = array_values(array_intersect($value, $allowed));
            return $value;
        };

        $sanitize_custom_apply = function ($value) {
            $value = (array) $value;
            $value = array_values(array_filter(array_map('sanitize_key', $value)));
            $allowed = ['content', 'side', 'sidebar'];
            return array_values(array_intersect($value, $allowed));
        };

        $sanitize_exclude_terms = function ($value) {
            $value = (array) $value;
            $out = [];
            foreach ($value as $k) {
                $k = is_string($k) ? trim($k) : '';
                if ($k === '' || strpos($k, ':') === false) {
                    continue;
                }
                list($tax, $term_id) = explode(':', $k, 2);
                $tax = sanitize_key($tax);
                $term_id = (int) $term_id;
                if ($tax && $term_id > 0) {
                    $out[] = $tax . ':' . $term_id;
                }
            }
            return array_values(array_unique($out));
        };

        $sanitize_exclude_posts = function ($value) {
            $value = (array) $value;
            $ids = array_values(array_filter(array_map('intval', $value)));
            return array_values(array_unique($ids));
        };

        $sanitize_custom_colors = function ($value) {
            $value = is_array($value) ? $value : [];
            $keys = [
                'bg_color',
                'title_color',
                'items_color',
                'border_color',
                'link_color',
                'hover_color',
                'visited_color',
                'text_color',
            ];

            $out = [];
            foreach ($keys as $k) {
                $raw = isset($value[$k]) ? (string) $value[$k] : '';
                $raw = trim($raw);

                if ($raw === '') {
                    $out[$k] = '';
                    continue;
                }

                if ($raw === 'transparent' || $raw === 'inherit') {
                    $out[$k] = $raw;
                    continue;
                }

                $hex = sanitize_hex_color($raw);
                $out[$k] = $hex ? $hex : '';
            }

            return $out;
        };

        /**
         * register_setting（ type + sanitize_callback + default）
         */

        register_setting('cc_toc_settings', 'cc_toc_positions', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_positions,
            'default'           => ['top'],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_auto_insert', [
            'type'              => 'integer',
            'sanitize_callback' => $bool01,
            'default'           => 1,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_post_types', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_post_types,
            'default'           => ['post'],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_numbering', [
            'type'              => 'integer',
            'sanitize_callback' => $bool01,
            'default'           => 1,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_auto_insert_mode', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['top', 'before_first_heading', 'after_first_paragraph'], 'top');
            },
            'default'           => 'top',
        ]);


        register_setting('cc_toc_settings', 'cc_toc_scrollspy_offset', [
            'type'              => 'integer',
            'sanitize_callback' => function ($v) use ($int_range) {
                return $int_range($v, 0, 2000, 100);
            },
            'default'           => 100,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_scrollspy_offset_side', [
            'type'              => 'integer',
            'sanitize_callback' => function ($v) use ($int_range) {
                return $int_range($v, 0, 50, 20);
            },
            'default'           => 20,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_side_position', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['left', 'right'], 'left');
            },
            'default'           => 'left',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_close_on_click_desktop', [
            'type'              => 'integer',
            'sanitize_callback' => $bool01,
            'default'           => 0,
        ]);


        register_setting('cc_toc_settings', 'cc_toc_handle_align', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['top', 'middle', 'bottom'], 'middle');
            },
            'default'           => 'middle',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_min_headings', [
            'type'              => 'integer',
            'sanitize_callback' => function ($v) use ($int_range) {
                return $int_range($v, 0, 999, 1);
            },
            'default'           => 1,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_delete_data_on_uninstall', [
          'type' => 'integer',
          'sanitize_callback' => 'absint',
          'default' => 1,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_title_label', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) {
                return sanitize_text_field(wp_unslash($v));
            },
            'default'           => '',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_default_state', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['open', 'closed'], 'open');
            },
            'default'           => 'open',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_numbering_style', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) {
                $v = is_string($v) ? sanitize_key($v) : '';

                // Allow all keys used in prefix_map (fallback to 'none' if not listed)
                $allowed = [
                    'custom','none','disc','circle','square','hyphen','bullet','dot','arrow-single','arrow-double','arrow-medium',
                    'number','decimal','decimal-leading-zero',
                    'upper-roman','lower-roman','upper-alpha','lower-alpha',
                    'cjk-informal','cjk-formal','apa-zh','apa-en',
                    'mix-num-1','mix-num-2','mix-num-3','mix-num-4',
                    'mix-basic-1','mix-basic-2','mix-basic-3','mix-basic-4','mix-basic-5',
                ];
                return in_array($v, $allowed, true) ? $v : 'none';
            },
            'default'           => 'none',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_max_level', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['h2','h3','h4','h5','h6'], 'h3');
            },
            'default'           => 'h3',
        ]);


        register_setting('cc_toc_settings', 'cc_toc_custom_css', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) {
                $css = is_string($v) ? (string) wp_unslash($v) : '';
                $css = wp_strip_all_tags($css);

                // basic hardening against common CSS injection vectors
                $css = preg_replace('~expression\s*\(~i', '', $css);
                $css = preg_replace('~url\s*\(\s*([\'"])?\s*javascript:~i', 'url(', $css);
                $css = preg_replace('~@import\s+~i', '', $css);

                return trim($css);
            },
            'default'           => '',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_exclude_terms', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_exclude_terms,
            'default'           => [],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_exclude_posts', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_exclude_posts,
            'default'           => [],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_custom_mode', [
            'type'              => 'integer',
            'sanitize_callback' => $bool01,
            'default'           => 0,
        ]);

        register_setting('cc_toc_settings', 'cc_toc_custom_h2', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) { return sanitize_text_field(wp_unslash($v)); },
            'default'           => '',
        ]);
        register_setting('cc_toc_settings', 'cc_toc_custom_h3', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) { return sanitize_text_field(wp_unslash($v)); },
            'default'           => '',
        ]);
        register_setting('cc_toc_settings', 'cc_toc_custom_h4', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) { return sanitize_text_field(wp_unslash($v)); },
            'default'           => '',
        ]);
        register_setting('cc_toc_settings', 'cc_toc_custom_h5', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) { return sanitize_text_field(wp_unslash($v)); },
            'default'           => '',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_frame_style', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['none','thin','medium','tb','shadow'], 'thin');
            },
            'default'           => 'thin',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_theme_color', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) {
                return is_string($v) ? sanitize_key($v) : 'default';
            },
            'default'           => 'default',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_custom_apply', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_custom_apply,
            'default'           => [],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_custom_colors', [
            'type'              => 'array',
            'sanitize_callback' => $sanitize_custom_colors,
            'default'           => [],
        ]);

        register_setting('cc_toc_settings', 'cc_toc_custom_frame_style', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) use ($enum) {
                return $enum($v, ['none','thin','medium','tb','shadow'], 'thin');
            },
            'default'           => 'thin',
        ]);

        register_setting('cc_toc_settings', 'cc_toc_fix_threshold', [
            'type'              => 'integer',
            'sanitize_callback' => function ($v) use ($int_range) {
                return $int_range($v, 0, 2000, 80);
            },
            'default'           => 80,
        ]);
    }

    public function load_admin_page()
    {
        require_once CC_TOC_PATH . 'includes/settings-page.php';
    }

    public function render_settings_page()
    {
        cc_toc_settings_page();
    }


    /*--------------------------------------------------------------
        9. exclude terms
    --------------------------------------------------------------*/
    public function ajax_search_terms()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('cc_smart_toc_admin', 'nonce');

        $q = isset($_REQUEST['q'])
            ? sanitize_text_field(wp_unslash($_REQUEST['q']))
            : '';
        $q = trim($q);

        //get the currently selected post types directly from AJAX
        $post_types = isset($_REQUEST['post_types'])
            ? array_map('sanitize_key', (array) $_REQUEST['post_types'])
            : [];

        if (empty($post_types)) {
            wp_send_json_success(['results' => []]);
        }

        // Get the taxonomies associated with these post types
        $taxonomies = [];
        foreach ($post_types as $pt) {
            $pt_taxes = get_object_taxonomies($pt, 'names');
            if (!empty($pt_taxes)) {
                $taxonomies = array_merge($taxonomies, $pt_taxes);
            }
        }

        $taxonomies = array_values(array_unique($taxonomies));

        if (empty($taxonomies)) {
            wp_send_json_success(['results' => []]);
        }

        // Search terms (categories / tags / CPT taxonomies)
        $args = [
            'taxonomy'   => $taxonomies,
            'hide_empty' => false,
            'number'     => 30,
        ];

        if ($q !== '') {
            $args['search'] = $q;
        }

        $terms = get_terms($args);

        if (is_wp_error($terms) || empty($terms)) {
            wp_send_json_success(['results' => []]);
        }

        $results = [];
        foreach ($terms as $t) {
            $results[] = [
            // Prevent term ID collisions across different taxonomies
                'id'   => $t->taxonomy . ':' . (int) $t->term_id,
                'text' => $t->name . ' (' . $t->taxonomy . ')',
            ];
        }

        wp_send_json_success(['results' => $results]);
    }


    /*--------------------------------------------------------------
      9.x Exclude terms (frontend runtime)
    --------------------------------------------------------------*/
    public function is_excluded_by_terms($post_id)
    {
        $exclude = (array) get_option('cc_toc_exclude_terms', []);
        if (!$post_id || empty($exclude)) {
            return false;
        }

        // Convert to taxonomy => [term_id, term_id...]
        $map = [];
        foreach ($exclude as $key) {
            $key = (string) $key;
            if (strpos($key, ':') === false) {
                continue;
            }
            list($tax, $term_id) = explode(':', $key, 2);
            $tax = sanitize_key($tax);
            $term_id = (int) $term_id;

            if (!$tax || !$term_id) {
                continue;
            }
            $map[$tax][] = $term_id;
        }

        if (empty($map)) {
            return false;
        }

        foreach ($map as $tax => $ids) {
            if (has_term($ids, $tax, $post_id)) {
                return true;
            }
        }

        return false;
    }


    /*--------------------------------------------------------------
        10. exclude posts
    --------------------------------------------------------------*/
    public function ajax_search_posts()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('cc_smart_toc_admin', 'nonce');

        $q = isset($_REQUEST['q']) ? sanitize_text_field(wp_unslash($_REQUEST['q'])) : '';
        $q = trim($q);

        $post_types = isset($_REQUEST['post_types'])
            ? array_values(array_filter(array_map('sanitize_key', (array) $_REQUEST['post_types'])))
            : [];

        if (empty($post_types)) {
            wp_send_json_success(['results' => []]);
        }

        $query = new WP_Query([
            'post_type'              => $post_types,
            'post_status'            => ['publish', 'private', 'draft'],
            'posts_per_page'         => 30,
            's'                      => $q,
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'orderby'                => 'relevance',
            'order'                  => 'DESC',
        ]);

        $results = [];
        if (!empty($query->posts)) {
            foreach ($query->posts as $p) {
                $results[] = [
                    'id'   => (string) $p->ID,
                    'text' => $p->post_title . ' (#' . (int) $p->ID . ')',
                ];
            }
        }

        wp_send_json_success(['results' => $results]);
    }

    public function is_excluded_by_posts($post_id)
    {
        $exclude = (array) get_option('cc_toc_exclude_posts', []);
        if (!$post_id || empty($exclude)) {
            return false;
        }

        // Convert to pure numeric post IDs
        $ids = array_values(array_filter(array_map('intval', $exclude)));
        if (empty($ids)) {
            return false;
        }

        return in_array((int) $post_id, $ids, true);
    }

    /*--------------------------------------------------------------
      2. Generate TOC  (Nested UL version)
--------------------------------------------------------------*/
    public function generate($content)
    {
        /** ------------------------------------
         * 1. Load options
         * ------------------------------------ */
        $max_level = get_option('cc_toc_max_level', 'h4');

        $levels = ['h2'];
        switch ($max_level) {

            case 'h3':
                $levels = ['h2','h3'];
                break;

            case 'h4':
                $levels = ['h2','h3','h4'];
                break;

            case 'h5':
                $levels = ['h2','h3','h4','h5'];
                break;

            case 'h6':
                $levels = ['h2','h3','h4','h5','h6'];
                break;

            default:
                $levels = ['h2'];
                break;
        }

        $toc_label       = get_option('cc_toc_title_label', '');
        $default_state   = get_option('cc_toc_default_state', 'open');
        $min_headings    = (int) get_option('cc_toc_min_headings', 1);
        $style           = get_option('cc_toc_numbering_style', 'none');

        if (get_option('cc_toc_custom_mode') == 1) {
            $style = 'custom';
        }

        /** ------------------------------------
         * 2. Parse headings
         * ------------------------------------ */
        if (empty($levels)) {
            return ['', $content];
        }

        $tag_pattern = implode('|', array_map('preg_quote', $levels));
        $pattern     = '/<(' . $tag_pattern . ')([^>]*)>(.*?)<\/\1>/isu';

        if (!preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
            return ['', $content];
        }

        if (count($matches) < $min_headings) {
            return ['', $content];
        }


        /** ------------------------------------
         * 3. Build heading items
         * ------------------------------------ */
        $items = [];
        $processed = $content;

        $level_map = ['h1' => 1,'h2' => 2,'h3' => 3,'h4' => 4,'h5' => 5,'h6' => 6];

        $used_ids = [];
        $index = 1;

        $processed = preg_replace_callback($pattern, function ($m) use (&$items, &$used_ids, &$index, $level_map) {

            $tag   = strtolower($m[1]);
            $attr  = $m[2];
            $inner = $m[3];

            $plain = wp_strip_all_tags($inner);

            // First, retrieve the existing id (if any)
            $existing_id = '';
            if (preg_match('/\bid\s*=\s*([\'"])(.*?)\1/i', $attr, $mm)) {
                $existing_id = trim((string) $mm[2]);
            }

            // Determine base id
            $base_id = ($existing_id !== '') ? $existing_id : ('cc-toc-' . $index);

            // Ensure uniqueness
            $id = $base_id;
            $suffix = 2;
            while (isset($used_ids[$id])) {
                $id = $base_id . '-' . $suffix;
                $suffix++;
            }
            $used_ids[$id] = true;

            /**
             * Build new heading markup:
             * - If no existing id: insert id
             * - If existing id is unique: keep original
             * - If existing id duplicated: replace id in heading to the unique one, so TOC href matches
             */
            if ($existing_id === '') {
                $new = '<' . $tag . ' id="' . esc_attr($id) . '"' . $attr . '>' . $inner . '</' . $tag . '>';
            } else {
                if ($id === $existing_id) {
                    $new = $m[0]; // keep original
                } else {
                    // replace duplicated existing id with unique id
                    $attr2 = preg_replace(
                        '/\bid\s*=\s*([\'"])(.*?)\1/i',
                        ' id="' . esc_attr($id) . '"',
                        $attr,
                        1
                    );
                    $new = '<' . $tag . $attr2 . '>' . $inner . '</' . $tag . '>';
                }
            }

            $items[] = [
                'tag'   => $tag,
                'id'    => $id,
                'text'  => $plain,
                'level' => $level_map[$tag] ?? 6,
            ];

            $index++;
            return $new;

        }, $processed);

        if (empty($items)) {
            return ['', $content];
        }






        /** ------------------------------------
         * 4. Prefix Table (FULL 4-level mapping)
         * ------------------------------------ */

        $prefix_map = [
        /** Custom (user-defined per level) */
        'custom' => [
            get_option('cc_toc_custom_h2', ''),   // LEVEL 1 → H2
            get_option('cc_toc_custom_h3', ''),   // LEVEL 2 → H3
            get_option('cc_toc_custom_h4', ''),   // LEVEL 3 → H4
            get_option('cc_toc_custom_h5', ''),   // LEVEL 4 → H4
            ''                                    // H6 none numbering
        ],

        /** Basic (10 same symbols) */
        'none'   => ['', '', '', '', ''],
        'disc'   => ['•','•','•','•','•'],
        'circle' => ['○','○','○','○','○'],
        'square' => ['□','□','□','□','□'],
        'hyphen' => ['-','-','-','-','-'],
        'bullet' => ['●','●','●','●','●'],
        'dot'    => ['·','·','·','·','·'],
        'arrow-single' => ['→','→','→','→','→'],
        'arrow-double' => ['»','»','»','»','»'],
        'arrow-medium' => ['›','›','›','›','›'],

        /** Numbered */
        'number' => ['%1.','%2.','%3.','%4.','%5.'],

        'decimal' => [
            '%1.',
            '%1.%2.',
            '%1.%2.%3.',
            '%1.%2.%3.%4.',
            '%1.%2.%3.%4.%5.'
        ],


        'decimal-leading-zero' => [
          '%1z | ',   // h2
          '%2z | ',   // h3
          '%3z | ',   // h4
          '%4z | ',   // h5
          '%5z | '    // h6
        ],

        'upper-roman' => [
            '%1R.',
            '%1R.%2A.',
            '%1R.%2A.%3.',
            '%1R.%2A.%3.%4.',
            '%1R.%2A.%3.%4.%5.'
        ],

        'lower-roman' => [
            '%1r.',
            '%1r.%2a.',
            '%1r.%2a.%3.',
            '%1r.%2a.%3.%4.',
            '%1r.%2a.%3.%4.%5.'
        ],


      /* --------------------
        Alpha
      -------------------- */

      'upper-alpha' => [
          '%1A.',
          '%1A.%2.',
          '%1A.%2.%3a.',
          '%1A.%2.%3a.%4.',
          '%1A.%2.%3a.%4.%5.'
      ],

      'lower-alpha' => [
          '%1a.',
          '%1a.%2.',
          '%1a.%2.%3a.',
          '%1a.%2.%3a.%4.',
          '%1a.%2.%3a.%4.%5.'
      ],

        /* --------------------
          CJK
        -------------------- */
        'cjk-informal' => [
                '%1C、',
                '(%2C)',
                '%3.',
                '(%4)',
                '%5.'
        ],

        'cjk-formal' => [
                '%1F、',
                '(%2F)',
                '%3.',
                '(%4)',
                '%5.'
        ],

        'apa-zh' => [
                '%1F、',      // 壹、貳
                '%2C、',      // 一、二
                '(%3C)',    // (一) (二)
                '%4',       // 1
                '(%5)'      // (1)
        ],

        /* --------------------
        APA English
        -------------------- */
        'apa-en' => [
                '%1R.',     // I II III
                '%2A.',     // A B C
                '(%3A)',   // (A) (B)
                '%4a.',     // a b c
                '(%5a)'    // (a) (b)
        ],

        /** Mixed */
        'mix-num-1' => ['%1.','-','▸','·','·'],
        'mix-num-2' => ['%1.','○','▸','·','·'],
        'mix-num-3' => ['%1.','□','▸','·','·'],
        'mix-num-4' => ['%1.','%1.%2.','○','·','·'],

        'mix-basic-1' => ['●','○','▸','·','·'],
        'mix-basic-2' => ['□','○','▸','·','·'],
        'mix-basic-3' => ['●','-','▸','·','·'],
        'mix-basic-4' => ['○','▸','·','·','·'],
        'mix-basic-5' => ['●','□','▸','·','·'],
      ];

        /** ------------------------------------
         * 5. Counters
         * ------------------------------------ */
        //$cnt = [0,0,0,0,0];
        /** index counters */
        $cnt = [0,0,0,0,0,0];

        /** ------------------------------------
        * 6. Token converter
        * ------------------------------------ */
        $convert = function ($tpl, $lvl) use (&$cnt) {

            $out = $tpl;

            // Roman numeral helper
            $roman = function ($n, $u = true) {
                $map = [
                    1000 => 'M',900 => 'CM',500 => 'D',400 => 'CD',
                    100 => 'C',90 => 'XC',50 => 'L',40 => 'XL',
                    10 => 'X',9 => 'IX',5 => 'V',4 => 'IV',1 => 'I'
                ];
                $res = '';
                foreach ($map as $v => $s) {
                    while ($n >= $v) {
                        $res .= $s;
                        $n   -= $v;
                    }
                }

                /* Pad with leading spaces */
                $res = $u ? $res : strtolower($res);
                $pad = max(0, 4 - strlen($res));
                return str_repeat('&nbsp;', $pad) . $res;

            };


            // Alpha helper
            $alpha = function ($n, $u = true) {
                // 1 → a, 2 → b ...
                $s = ($n > 0) ? chr(96 + $n) : '';
                return $u ? strtoupper($s) : $s;
            };

            // CJK arrays (for cjk / apa-zh numbering styles）
            $cjk_inf = ["","一","二","三","四","五","六","七","八","九","十"];
            $cjk_for = ["","壹","貳","參","肆","伍","陸","柒","捌","玖","拾"];

            // 1) Handle tokens with "z" first (to prevent %1 from being replaced before "1z")
            $out = str_replace(
                ['%1z','%2z','%3z','%4z','%5z'],
                [
                    sprintf('%02d', $cnt[0]),
                    sprintf('%02d', $cnt[1]),
                    sprintf('%02d', $cnt[2]),
                    sprintf('%02d', $cnt[3]),
                    sprintf('%02d', $cnt[4]),
                ],
                $out
            );

            // 2) Roman（upper-roman、apa-en first level I, II, III）
            $out = str_replace(
                ['%1R','%1r'],
                [
                    $roman($cnt[0], true),
                    $roman($cnt[0], false),
                ],
                $out
            );

            // 3) Alpha: process all A/a tokens in one pass to avoid being consumed by %1–%5 replacements
            $out = str_replace(
                ['%1A','%2A','%3A','%4A','%5A'],
                [
                    $alpha($cnt[0], true),
                    $alpha($cnt[1], true),
                    $alpha($cnt[2], true),
                    $alpha($cnt[3], true),
                    $alpha($cnt[4], true),
                ],
                $out
            );

            $out = str_replace(
                ['%1a','%2a','%3a','%4a','%5a'],
                [
                    $alpha($cnt[0], false),
                    $alpha($cnt[1], false),
                    $alpha($cnt[2], false),
                    $alpha($cnt[3], false),
                    $alpha($cnt[4], false),
                ],
                $out
            );

            // 4) CJK：use（cjk-informal / cjk-formal / apa-zh）
            $out = str_replace(
                ['%1C','%2C','%3C','%4C','%5C'],
                [
                    $cjk_inf[$cnt[0] ?? 0] ?? '',
                    $cjk_inf[$cnt[1] ?? 0] ?? '',
                    $cjk_inf[$cnt[2] ?? 0] ?? '',
                    $cjk_inf[$cnt[3] ?? 0] ?? '',
                    $cjk_inf[$cnt[4] ?? 0] ?? '',
                ],
                $out
            );

            $out = str_replace(
                ['%1F','%2F','%3F','%4F','%5F'],
                [
                    $cjk_for[$cnt[0] ?? 0] ?? '',
                    $cjk_for[$cnt[1] ?? 0] ?? '',
                    $cjk_for[$cnt[2] ?? 0] ?? '',
                    $cjk_for[$cnt[3] ?? 0] ?? '',
                    $cjk_for[$cnt[4] ?? 0] ?? '',
                ],
                $out
            );

            // 5) Finally, process plain numeric tokens %1 ~ %5
            $out = str_replace(
                ['%1','%2','%3','%4','%5'],
                [
                    $cnt[0],
                    $cnt[1],
                    $cnt[2],
                    $cnt[3],
                    $cnt[4],
                ],
                $out
            );

            // 6) Custom: allow users to define general tokens, such as "1.", "•", "(%1)"
            if ($lvl <= 2 && get_option('cc_toc_numbering_style') === 'custom') {
                $out = str_replace(
                    ['%n','%N'],
                    [$cnt[$lvl], strtoupper($cnt[$lvl])],
                    $out
                );
            }
            return $out;
        };


        /** ------------------------------------
         * 7. Build TOC HTML
         * ------------------------------------ */
        $open_class = ($default_state === 'open') ? 'open' : '';


        $frame_style   = get_option('cc_toc_frame_style', 'thin');
        $theme         = get_option('cc_toc_theme_color', 'color');

        /**
         * Define all CSS vars that may be used first (always ensure they have values).
         * Later, frame/theme/custom settings will override them as needed.
         */
        $css_vars = [
            '--cc-toc-border-style' => 'solid',
            '--cc-toc-shadow'       => 'none',
        ];


        /* frame → border width / shadow / tb */
        switch ($frame_style) {
            case 'none':
                $css_vars['--cc-toc-border-width'] = '0';
                break;

            case 'medium':
                $css_vars['--cc-toc-border-width'] = 'medium';
                break;

            case 'tb':
                $css_vars['--cc-toc-border-width'] = 'medium';
                $css_vars['--cc-toc-border-tb']    = '1';
                break;

            case 'shadow':
                $css_vars['--cc-toc-shadow']       = '0 6px 20px rgba(0,0,0,.12)';
                break;

            case 'thin':
                $css_vars['--cc-toc-border-width'] = 'thin';
                // no break
            default:
                break;
        }

        /**
         * Read the theme key selected by the user in the admin settings.
         * Example: white / dark / block-aged-paper-umber / dual-pink-cyan ...
         */
        $theme = get_option('cc_toc_theme_color', 'default');


        /**
         * Full theme preset JSON (labels removed, only items and colors are kept).
         * Color order is fixed:
         * [ title, border, background, link, hover, item ]
         */

        // b-3: static cache (build once per request)
        static $theme_presets_cache = null;

        if ($theme_presets_cache === null) {

            $themes_json = '{
  "basic": {
    "items": {
      "default":            { "colors": ["inherit","inherit","inherit","inherit","inherit","inherit"] },
      "transparent":        { "colors": ["#333333","#dddddd","transparent","#333333","#333333","#333333"] },
      "white":              { "colors": ["#333333","#DDDDDD","#FFFFFF","#333333","#333333","#333333"] },
      "light":              { "colors": ["#333333","#DDDDDD","#F7F7F7","#333333","#333333","#333333"] },
      "dark":               { "colors": ["#E0E0E0","#1E1E1E","#1E1E1E","#E0E0E0","#AFCFFF","#E0E0E0"] }
    }
  },
  "reading": {
    "items": {
      "misty-harbor-blue":  { "colors": ["#2F3E4E","#2F3E4E","#FFFFFF","#5E7FA3","#3F6FA0","#4A5D73"] },
      "pine-smoke-green":   { "colors": ["#2E3F36","#2E3F36","#FFFFFF","#6F8F7E","#567E69","#4F6B5D"] },
      "aged-paper-umber":   { "colors": ["#5A3E2B","#5A3E2B","#FFFFFF","#A0724E","#8A5B3C","#7A5A42"] },
      "ink-maroon":         { "colors": ["#4B2E2E","#4B2E2E","#FFFFFF","#8A5A5A","#7A4040","#6B4444"] },
      "nightbook-purple":   { "colors": ["#3F364A","#3F364A","#FFFFFF","#7A6A8F","#6A5A82","#5C4F6B"] }
    }
  },
  "block": {
    "items": {
      "block-misty-harbor-blue": { "colors": ["#2F3E4E","transparent","#EEF3F8","#5E7FA3","#3F6FA0","#4A5D73"] },
      "block-pine-smoke-green":  { "colors": ["#2E3F36","transparent","#EFF4F1","#6F8F7E","#567E69","#4F6B5D"] },
      "block-aged-paper-umber":  { "colors": ["#5A3E2B","transparent","#F6EFE9","#A0724E","#8A5B3C","#7A5A42"] },
      "block-ink-maroon":        { "colors": ["#4B2E2E","transparent","#F4ECEC","#8A5A5A","#7A4040","#6B4444"] },
      "block-nightbook-purple":  { "colors": ["#3F364A","transparent","#F1EEF4","#7A6A8F","#6A5A82","#5C4F6B"] }
    }
  },
  "highlight": {
    "items": {
      "dual-pink-cyan":      { "colors": ["#FF7FA1","#FF7FA1","#FFFFFF","#877179","#4FBFB5","#68D6CB"] },
      "dual-indigo-amber":   { "colors": ["#3A4F7A","#3A4F7A","#FFFFFF","#6A5A3F","#C08A3F","#D8A45F"] },
      "dual-purple-teal":    { "colors": ["#5A3F6F","#5A3F6F","#FFFFFF","#6A6A6A","#4F9A92","#5FB0A8"] },
      "dual-red-mint":      { "colors" : ["#8F2D2D","#8F2D2D", "#FFFFFF", "#6B6B6B", "#4FBF9F", "#6ED6B6"]},
      "dual-navy-lime":     { "colors" : ["#24324A", "#24324A", "#FFFFFF", "#5E6A5E", "#8FCF3F","#A6E05F"]}
    }
  }
}';

            $decoded = json_decode($themes_json, true);

            $css_vars_map = [
              0 => '--cc-toc-title',
              1 => '--cc-toc-border-color',
              2 => '--cc-toc-bg',
              3 => '--cc-toc-link',
              4 => '--cc-toc-hover',
              5 => '--cc-toc-item',
            ];

            $theme_presets = [];

            foreach ((array) $decoded as $group) {
                foreach ((array) ($group['items'] ?? []) as $theme_key => $item) {
                    if (empty($item['colors']) || !is_array($item['colors'])) {
                        continue;
                    }

                    foreach ($css_vars_map as $i => $var) {
                        if (isset($item['colors'][$i])) {
                            $theme_presets[(string) $theme_key][(string) $var] = (string) $item['colors'][$i];
                        }
                    }
                }
            }

            $theme_presets_cache = $theme_presets;
        }

        $theme_presets = $theme_presets_cache;


        /**
         * Preserve the existing $css_vars (inheriting values from the previous switch output).
         * If $css_vars already exists, it will not be overridden; only corresponding variables
         * will be appended or overwritten.
         */
        if (!isset($css_vars) || !is_array($css_vars)) {
            $css_vars = [];
        }

        /**
         * Apply the currently selected theme (replacing the original switch logic).
         * If the selected theme does not exist, fall back to the default theme (if available).
         */
        if (!isset($theme_presets[$theme]) && isset($theme_presets['default'])) {
            $theme = 'default';
        }

        //if ($theme <> 'default'){
        if (isset($theme_presets[$theme])) {
            foreach ($theme_presets[$theme] as $var => $value) {
                $css_vars[$var] = $value;
            }
        }
        //}
        $css_vars['--cc-toc-side-bg'] =
        empty($css_vars['--cc-toc-bg']) || $css_vars['--cc-toc-bg'] === 'transparent'
        ? '#fff'
        : $css_vars['--cc-toc-bg'];



        $style_attr = '';
        foreach ($css_vars as $k => $v) {
            $style_attr .= $k . ':' . $v . ';';
        }


        $frame_class = 'frame-' . $frame_style;
        $theme_class = 'theme-' . $theme;

        $apply  = (array) get_option('cc_toc_custom_apply', []);
        $apply_classes = [];
        foreach ((array) $apply as $pos) {
            $pos = sanitize_key((string) $pos);
            if ($pos !== '') {
                $apply_classes[] = 'custom-color-' . $pos;
            }
        }
        $apply_class = implode(' ', array_unique($apply_classes));


        $toc = '<div class="cc-toc ' . esc_attr($frame_class . ' ' . $theme_class) .  ' ' . esc_attr($apply_class) . '" style="' . esc_attr($style_attr) . '">';

        $toc .= '<div class="cc-toc-title-wrap"><span class="cc-toc-title">'
                . esc_html($toc_label ?: __('Table of Contents', 'cc-smart-toc'))
                . '</span>';
        $is_open = !empty($open_class);
        $toc .= '<span class="cc-toc-toggle-btn" role="button" tabindex="0" aria-expanded="' . ($is_open ? 'true' : 'false') . '" aria-label="' . esc_attr($is_open ? __('Collapse table of contents', 'cc-smart-toc') : __('Expand table of contents', 'cc-smart-toc')) . '" onclick="cc_toggle_toc_single(this)">';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M11 6h9" /><path d="M11 12h9" /><path d="M12 18h8" /><path d="M4 16a2 2 0 1 1 4 0c0 .591 -.5 1 -1 1.5l-3 2.5h4" /><path d="M6 10v-6l-2 2" /></svg>';

        $toc .= $svg;
        $toc .= '</span></div>';
        $toc .= '<ul class="cc-toc-list toc-style-' . $style . ' ' . esc_attr($open_class) . '" aria-hidden="' . ($is_open ? 'false' : 'true') . '">';


        // === Dynamic base level: if there is no H2, treat H3 as level 1; if only H4 exists, treat H4 as level 1 ===
        $base_level = 6;
        foreach ($items as $it) {
            if (isset($it['level']) && (int)$it['level'] < $base_level) {
                $base_level = (int)$it['level'];
            }
        }
        if ($base_level < 2) {
            $base_level = 2;
        }
        $shift = $base_level - 2; // base=h2→0, base=h3→1, base=h4→2...

        // Force the hierarchy to start from the adjusted H2 level (= level 2)
        $prev_level = 2;
        $cnt = [0,0,0,0,0,0]; // init all counter

        //Prevent outputting a closing </li> before the first list item
        $has_li = false;

        foreach ($items as $item) {

            // Dynamically shift levels based on the actual lowest heading level so that the first level always maps to level = 2
            $cur_level = (int)$item['level'] - $shift;
            if ($cur_level < 2) {
                $cur_level = 2;
            } elseif ($cur_level > 6) {
                $cur_level = 6;
            }

            // h2=2→0, h3=3→1, h4=4→2, h5=5→3, h6=6→4
            $lvl = $cur_level - 2;

            // safe protect
            if ($lvl < 0) {
                $lvl = 0;
            } elseif ($lvl > 4) {
                $lvl = 4;
            }

            /** maintain counters (0-based for 5 levels) */
            for ($i = 0; $i < 5; $i++) {
                if ($i === $lvl) {
                    $cnt[$i]++;
                } elseif ($i > $lvl) {
                    $cnt[$i] = 0;
                }
            }

            $custom_class = '';

            if ($style === 'custom') {

                if ($lvl === 0) {
                    $tpl = get_option('cc_toc_custom_h2', '');
                } elseif ($lvl === 1) {
                    $tpl = get_option('cc_toc_custom_h3', '');
                } elseif ($lvl === 2) {
                    $tpl = get_option('cc_toc_custom_h4', '');
                } elseif ($lvl === 3) {
                    $tpl = get_option('cc_toc_custom_h5', '');
                } else {
                    $tpl = '';
                }

                switch ($tpl) {
                    case '%1z':
                        $custom_class = ' decimal-leading-zero';
                        break;
                    case '%1':
                        $custom_class = ' decimal';
                        break;
                    case '':
                        $custom_class = ' null';
                        break;
                    default:
                        $custom_class = '';
                        break;
                }

                // Make custom %1 / %1z represent the current level
                if ($lvl === 1) {
                    $tpl = str_replace(['%1z','%1'], ['%2z','%2'], $tpl);
                } elseif ($lvl === 2) {
                    $tpl = str_replace(['%1z','%1'], ['%3z','%3'], $tpl);
                } elseif ($lvl === 3) {
                    $tpl = str_replace(['%1z','%1'], ['%4z','%4'], $tpl);
                } elseif ($lvl === 4) {
                    $tpl = str_replace(['%1z','%1'], ['%5z','%5'], $tpl);
                }

            } else {
                $tpl = $prefix_map[$style][$lvl] ?? '';
            }

            $prefix = $convert($tpl, $lvl);

            // Safe attribute version of prefix (prevent &nbsp; from being escaped into literal text)
            $prefix_attr = trim(wp_strip_all_tags(html_entity_decode((string) $prefix, ENT_QUOTES, 'UTF-8')));

            /** Nesting rules (fix: do not close </li> before the first item) */
            if ($cur_level > $prev_level) {
                for ($i = $prev_level; $i < $cur_level; $i++) {
                    $toc .= '<ul class="cc-toc-sub cc-toc-level-'.$i.'">';
                }
            } elseif ($cur_level < $prev_level) {
                for ($i = $cur_level; $i < $prev_level; $i++) {
                    if ($has_li) {
                        $toc .= '</li>';
                    }
                    $toc .= '</ul>';
                    $has_li = true; // When collapsing upward, treat as having an existing <li> context
                }
            } else {
                if ($has_li) {
                    $toc .= '</li>';
                }
            }

            /** Output LI with data-prefix */
            // Attribute version: convert &nbsp; to real spaces to prevent literal "&nbsp;" text in data-prefix

            $toc .= '<li class="cc-toc-' . esc_attr($item['tag']) . '" data-prefix="' . esc_attr($prefix_attr) . '">'
                . '<div><span class="list-item ' . esc_attr($style . $custom_class) . '" data-target="' . esc_attr($item['id']) . '">' . wp_kses_post($prefix) . '</span>'
                . '<a href="#' . esc_attr($item['id']) . '" data-prefix="' . esc_attr($tpl) . '" data-cc-toc-target="' . esc_attr($item['id']) . '">'
                . esc_html($item['text']) . '</a></div>';

            $has_li = true;
            $prev_level = $cur_level;
        }

        /** close remaining tags */
        if ($has_li) {
            $toc .= '</li>';
        }

        for ($i = $prev_level; $i > 2; $i--) {
            $toc .= '</ul></li>';
        }

        $toc .= '</ul>';
        $toc .= '</div>';

        return [$toc, $processed];
    }
    /*--------------------------------------------------------------
        3. Auto Insert Inline TOC
    --------------------------------------------------------------*/

    public function auto_insert($content)
    {
        if (!in_the_loop() || !is_main_query()) {
            return $content;
        }
        if (!is_singular()) {
            return $content;
        }

        // Exclude posts / terms: if matched, completely skip TOC processing (only affects auto-insert mode)
        if ($this->is_excluded_by_posts(get_the_ID()) || $this->is_excluded_by_terms(get_the_ID())) {
            return $content;
        }

        $enabled = (array) get_option('cc_toc_post_types', ['post']);
        if (!in_array(get_post_type(), $enabled, true)) {
            return $content;
        }

        /** read the updated insertion position setting */
        $insert_mode = get_option('cc_toc_auto_insert_mode', 'top');

        /** Keep legacy settings to avoid breaking existing users */
        $auto      = (int) get_option('cc_toc_auto_insert', 1);
        $positions = (array) get_option('cc_toc_positions', ['top']);

        global $cc_smart_toc_cache;

        $pid = (int) get_the_ID();

        list($toc, $processed) = $this->generate($content);

        if (empty($toc)) {
            return $content;
        }

        $cc_smart_toc_cache[$pid] = [
            'toc'     => $toc,
            'content' => $processed,
        ];

        /** If inline display is not enabled, skip processing */
        if (!in_array('top', $positions, true)) {
            return $processed;
        }

        /** Insert TOC at different positions based on insert mode */
        switch ($insert_mode) {

            case 'before_first_heading':
                return preg_replace(
                    '/<(h[1-6]\b[^>]*)>/i',
                    '<div class="cc-toc-inline">'.$toc.'</div><$1>',
                    $processed,
                    1
                );

            case 'after_first_paragraph':
                return preg_replace(
                    '/<\/p>/i',
                    '</p><div class="cc-toc-inline">'.$toc.'</div>',
                    $processed,
                    1
                );

            case 'top':
            default:
                return '<div class="cc-toc-inline">'.$toc.'</div>' . $processed;
        }
    }
    /*--------------------------------------------------------------
        4. Left Floating TOC
    --------------------------------------------------------------*/
    public function left_output()
    {
        if (!is_singular()) {
            return;
        }

        $positions = (array) get_option('cc_toc_positions', ['top']);
        if (!in_array('left', $positions, true)) {
            return;
        }

        // ★ Exclude posts/terms: if matched, do not output the left-side TOC (only affects left mode)
        if ($this->is_excluded_by_posts(get_the_ID()) || $this->is_excluded_by_terms(get_the_ID())) {
            return;
        }

        $enabled = (array) get_option('cc_toc_post_types', ['post']);
        if (!in_array(get_post_type(), $enabled, true)) {
            return;
        }

        // ★ Exclude terms: if matched, do not output the left-side TOC
        if ($this->is_excluded_by_terms(get_the_ID())) {
            return;
        }

        $post_id = (int) get_the_ID();
        if ($post_id <= 0) {
            return;
        }

        if (!$this->ensure_toc_cache($post_id)) {
            return;
        }

        global $cc_smart_toc_cache;

        if (!empty($cc_smart_toc_cache[$post_id]['toc'])) {
            $offset = intval(get_option('cc_toc_scrollspy_offset', 100));
            $top = $offset;
            $offset = ($offset <= 50) ? $offset * 2 : $offset + 50;

            $offset_side = min(intval(get_option('cc_toc_scrollspy_offset_side', 20)), 50);

            $cc_toc_side_position = get_option('cc_toc_side_position', 'left');

            if ($cc_toc_side_position == 'right') {
                $side_position = '--cc-toc-side-right:';
                $transform = 'translateX(500px)';
            } else {
                $side_position = '--cc-toc-side-left:';
                $transform = 'translateX(-500px)';
            }

          echo '<div class="cc-toc-side cc-toc-scrollspy collapsed ' . esc_attr($cc_toc_side_position) . '" style="' . esc_attr($side_position . $offset_side . 'px;--cc-toc-side-top:' . $top . 'px;--cc-toc-side-height:calc(100vh - ' . $offset . 'px);--cc-toc-side-transform:' . $transform) . '">'
              . $cc_smart_toc_cache[ $post_id ]['toc']
              . '</div>';


            $handle_align = get_option('cc_toc_handle_align', 'middle');
            $toggle_class = $cc_toc_side_position;

            switch ($handle_align) {
                case 'bottom':
                    $toggle_class .= ' bottom';
                    break;
                case 'middle':
                    $toggle_class .= ' middle';
                    break;
                default: // top
                    $toggle_class .= ' top';
                    break;
            }
            ?>
        <div class="cc-toc-side-handle <?php echo esc_attr($toggle_class); ?>">


<button type="button" class="cc-toc-side-handle-btn" aria-label="<?php echo esc_attr(__('Show table of contents', 'cc-smart-toc')); ?>" aria-controls="cc-toc-side">
      
           <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M11 6h9" /><path d="M11 12h9" /><path d="M12 18h8" /><path d="M4 16a2 2 0 1 1 4 0c0 .591 -.5 1 -1 1.5l-3 2.5h4" /><path d="M6 10v-6l-2 2" /></svg>
        </button>
      </div>

      <?php
        }
    }


    /*--------------------------------------------------------------
        5. Shortcode
    --------------------------------------------------------------*/
    public function shortcode($atts = array(), $content = null, $tag = '')
    {
        global $cc_smart_toc_cache;

        if (!is_singular()) {
            return '';
        }

        $post_id = (int) get_queried_object_id();
        if ($post_id <= 0) {
            $post_id = (int) get_the_ID();
        }
        if ($post_id <= 0) {
            return '';
        }

        $post = get_post($post_id);
        if (!$post) {
            return '';
        }

        // post type limit
        $enabled = (array) get_option('cc_toc_post_types', array('post'));
        if (!in_array(get_post_type($post_id), $enabled, true)) {
            return '';
        }

        // Only treat it as "in content" when inside the_content filter
        $is_in_content = doing_filter('the_content');

        // Always apply exclusions for shortcode (regardless of content / sidebar / block)
        if ($this->is_excluded_by_posts($post_id) || $this->is_excluded_by_terms($post_id)) {
            return '';
        }

        // Cache by post ID
        if (empty($cc_smart_toc_cache[$post_id]['toc'])) {
            list($toc, $processed) = $this->generate($post->post_content);
            $cc_smart_toc_cache[$post_id] = array(
                'toc'     => $toc,
                'content' => $processed,
            );
        }

        if (empty($cc_smart_toc_cache[$post_id]['toc'])) {
            return '';
        }

        $wrap_class = $is_in_content ? 'cc-toc-inline' : 'cc-toc-sidebar';

        return '<div class="' . esc_attr($wrap_class) . ' cc-toc-shortcode">' . $cc_smart_toc_cache[$post_id]['toc'] . '</div>';
    }

    /*--------------------------------------------------------------
        6. Admin CSS + JS
    --------------------------------------------------------------*/
    public function admin_assets($hook_suffix)
    {
        // Load only on this plugin's settings page (avoid loading across the entire admin area)
        if ($hook_suffix !== 'settings_page_cc-toc') {
            return;
        }

        wp_enqueue_style(
            'cc-smart-toc-admin',
            CC_TOC_URL . 'assets/css/cc-toc-admin.css',
            [],
            '3.0'
        );

        wp_enqueue_script(
            'cc-smart-toc-select2',
            CC_TOC_URL . 'assets/vendor/select2/select2.min.js',
            ['jquery'],
            '4.0.13',
            true
        );

        wp_enqueue_style(
            'cc-smart-toc-select2',
            CC_TOC_URL . 'assets/vendor/select2/select2.min.css',
            [],
            '4.0.13'
        );


        wp_enqueue_script(
            'cc-smart-toc-admin-js',
            CC_TOC_URL . 'assets/js/admin.js',
            ['jquery', 'cc-smart-toc-select2'],
            '3.0',
            true
        );



        wp_localize_script('cc-smart-toc-admin-js', 'CCSmartTOCAdmin', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('cc_smart_toc_admin'),
            'i18n'    => [
                'placeholder_tax' => __('Type to search taxonomies…', 'cc-smart-toc'),
                'placeholder_posts' => __('Type to search posts…', 'cc-smart-toc'),
            ],
        ]);



        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');

    }

    private function get_post_id_for_toc()
    {
        if (!is_singular()) {
            return 0;
        }

        $post_id = (int) get_queried_object_id();
        if ($post_id <= 0) {
            $post_id = (int) get_the_ID();
        }

        return $post_id > 0 ? $post_id : 0;
    }

    private function is_toc_candidate($post_id)
    {
        if (!$post_id) {
            return false;
        }

        // post type limit
        $enabled = (array) get_option('cc_toc_post_types', ['post']);
        if (!in_array(get_post_type($post_id), $enabled, true)) {
            return false;
        }

        // Exclusion (global logic: if matched, no related assets should be loaded)
        if ($this->is_excluded_by_posts($post_id) || $this->is_excluded_by_terms($post_id)) {
            return false;
        }

        // Determine whether the TOC might be displayed (position, shortcode, or block)
        $positions = (array) get_option('cc_toc_positions', ['top']);
        if (in_array('top', $positions, true) || in_array('left', $positions, true)) {
            return true;
        }

        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        $content = (string) $post->post_content;
        if ($content === '') {
            return false;
        }

        if (has_shortcode($content, 'cc_toc') || has_block('cc-smart-toc/toc', $content)) {
            return true;
        }

        return false;
    }

    private function ensure_toc_cache($post_id)
    {
        global $cc_smart_toc_cache;

        if (!$this->is_toc_candidate($post_id)) {
            return false;
        }

        if (!empty($cc_smart_toc_cache[$post_id]['toc'])) {
            return true;
        }

        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        list($toc, $processed) = $this->generate((string) $post->post_content);

        $cc_smart_toc_cache[$post_id] = [
            'toc'     => $toc,
            'content' => $processed,
        ];

        return !empty($toc);
    }

    /*--------------------------------------------------------------
        7. Frontend CSS + JS
    --------------------------------------------------------------*/
    public function enqueue_assets()
    {

        $post_id = $this->get_post_id_for_toc();
        if (!$post_id) {
            return;
        }

        if (!$this->ensure_toc_cache($post_id)) {
            return;
        }

        wp_enqueue_style(
            'cc-smart-toc',
            CC_TOC_URL . 'assets/css/cc-toc.css',
            [],
            '3.0'
        );

        wp_enqueue_script(
            'cc-smart-toc-js',
            CC_TOC_URL . 'assets/js/cc-toc.js',
            [],
            '3.0',
            true
        );

        wp_localize_script('cc-smart-toc-js', 'CC_SMART_TOC_I18N', [
            'expandToc'   => __('Expand table of contents', 'cc-smart-toc'),
            'collapseToc' => __('Collapse table of contents', 'cc-smart-toc'),
            'hideToc'     => __('Hide table of contents', 'cc-smart-toc'),
            'showToc'     => __('Show table of contents', 'cc-smart-toc'),
        ]);


        wp_localize_script(
            'cc-smart-toc-js',
            'CC_TOC_CLOSE_DESKTOP',
            [
                'enabled' => (bool) get_option('cc_toc_close_on_click_desktop', false),
            ]
        );



    }


    /* output custom frame and color css */
    public function output_custom_vars()
    {

        $post_id = $this->get_post_id_for_toc();
        if (!$post_id) {
            return;
        }

        if (!$this->ensure_toc_cache($post_id)) {
            return;
        }


        $custom_colors = (array) get_option('cc_toc_custom_colors', []);
        $custom_frame_style = get_option('cc_toc_custom_frame_style', 'thin');

        $norm = function ($v, $fallback) {
            $v = is_string($v) ? trim($v) : '';
            if ($v === '' || $v === null) {
                return $fallback;
            }
            if ($v === 'transparent' || $v === 'inherit') {
                return $v;
            }
            // Accept only hex colors; otherwise, fall back to the default value
            $hex = sanitize_hex_color($v);
            return $hex ? $hex : $fallback;
        };

        // Default: bg_color is transparent; all other colors default to inherit
        $vars = [
            '--cc-custom-bg_color'      => $norm($custom_colors['bg_color'] ?? '', 'transparent'),
            '--cc-custom_title_color'   => $norm($custom_colors['title_color'] ?? '', 'inherit'),
            '--cc-custom_items_color'   => $norm($custom_colors['items_color'] ?? '', 'inherit'),
            '--cc-custom_border_color'  => $norm($custom_colors['border_color'] ?? '', 'transparent'),
            '--cc-custom-link_color'    => $norm($custom_colors['link_color'] ?? '', 'inherit'),
            '--cc-custom-hover_color'   => $norm($custom_colors['hover_color'] ?? '', 'inherit'),
            '--cc-custom-visited_color' => $norm($custom_colors['visited_color'] ?? '', 'inherit'),
            '--cc-custom-text_color'    => $norm($custom_colors['text_color'] ?? '', 'inherit'),
        ];


        $vars['--cc-custom-shadow'] = 'none';
        $vars['--cc-custom-border-width'] = '0';
        $vars['--cc-custom-border-left-width'] = '0';
        $vars['--cc-custom-border-right-width'] = '0';
        $vars['--cc-custom-border-radius'] = '8px';


        if ($custom_frame_style == 'shadow') {
            $vars['--cc-custom-shadow'] = '0 6px 20px rgba(0,0,0,.12)';
        } elseif ($custom_frame_style == 'tb') {
            $vars['--cc-custom-border-width'] = 'medium';
            $vars['--cc-custom-border-radius'] = '0';
        } elseif ($custom_frame_style == 'none') {

        } else {
            $vars['--cc-custom-border-width'] = $custom_frame_style;
            $vars['--cc-custom-border-left-width'] = $custom_frame_style;
            $vars['--cc-custom-border-right-width'] = $custom_frame_style;
        }


        $css = '';
        foreach ($vars as $k => $v) {
            // Here, the value can only be: transparent / inherit / #xxxxxx
            $css .= $k . ':' . $v . ';';
        }

        // Always output (use CSS classes to control which TOC instances apply which variables)
        echo '<style id="cc-toc-custom-vars">:root{' . esc_html(wp_strip_all_tags($css)) . '}</style>';
    }


    /* output custom css */
    public function output_custom_css()
    {


        $post_id = $this->get_post_id_for_toc();
        if (!$post_id) {
            return;
        }

        if (!$this->ensure_toc_cache($post_id)) {
            return;
        }


        $css = trim((string) get_option('cc_toc_custom_css', ''));
        if ($css) {
            echo '<style id="cc-smart-toc-custom-css">' . esc_html(wp_strip_all_tags($css)) . '</style>';
        }



        $top = (int) get_option('cc_toc_fix_threshold', 180);
        $height = $top + 50;
        $top = absint($top);
        echo '<style>.cc-toc-sidebar.fixed{top:' . esc_html($top) . 'px !important;}.cc-toc-sidebar{overflow:auto;}</style>';

    }

    /*--------------------------------------------------------------
        8. Gutenberg Block
    --------------------------------------------------------------*/
    public function register_block()
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        register_block_type('cc-smart-toc/toc', [
            'render_callback' => [$this, 'block_render']
        ]);
    }
    public function block_render()
    {
        if (!is_singular()) {
            return '';
        }

        global $post, $cc_smart_toc_cache;

        if (!$post) {
            return '';
        }

        $post_id = (int) $post->ID;

        // Post type restriction (do not display if not enabled)
        $enabled = (array) get_option('cc_toc_post_types', ['post']);
        if (!in_array(get_post_type($post_id), $enabled, true)) {
            return '';
        }

        // Exclude posts / terms (applies globally, regardless of content or sidebar)
        if ($this->is_excluded_by_posts($post_id) || $this->is_excluded_by_terms($post_id)) {
            return '';
        }

        //$is_in_content = $this->is_in_content_context();
        $is_in_content = doing_filter('the_content');

        $pid = $post_id;

        if (empty($cc_smart_toc_cache[$pid]['toc'])) {
            list($toc, $processed) = $this->generate($post->post_content);
            $cc_smart_toc_cache[$pid] = [
                'toc'     => $toc,
                'content' => $processed,
            ];
        }

        if (empty($cc_smart_toc_cache[$pid]['toc'])) {
            return '';
        }

        $wrap_class = $is_in_content ? 'cc-toc-inline' : 'cc-toc-sidebar';

        return '<div class="' . esc_attr($wrap_class) . ' cc-toc-block">' . $cc_smart_toc_cache[$pid]['toc'] . '</div>';
    }

    public function block_editor_assets()
    {
        $handle = 'cc-smart-toc-block';

        wp_register_script(
            $handle,
            '',
            ['wp-blocks','wp-element','wp-editor','wp-data','wp-hooks'],
            '3.0',
            true
        );
        wp_enqueue_script($handle);

        $js = "(function(blocks, element, data, hooks){\n"
           . "\n"
           . "    var el = element.createElement;\n"
           . "    var select = data.select;\n"
           . "    var dispatch = data.dispatch;\n"
           . "\n"
           . "    const BLOCK_NAME = 'cc-smart-toc/toc';\n"
           . "\n"
           . "    blocks.registerBlockType(BLOCK_NAME, {\n"
           . "        title: 'Smart TOC',\n"
           . "        icon: 'list-view',\n"
           . "        category: 'widgets',\n"
           . "        supports: {\n"
           . "            multiple: false  // Only input one time.\n"
           . "        },\n"
           . "        edit: function(){\n"
           . "            return el(\n"
           . "                'p',\n"
           . "                { style:{ padding:'8px', background:'#f6f7f7', border:'1px solid #ddd' } },\n"
           . "                'The Table of Contents will appear at the TOP of this post.'\n"
           . "            );\n"
           . "        },\n"
           . "        save: function(){ return null; }\n"
           . "    });\n"
           . "\n"
           . "\n"
           . "})(window.wp.blocks, window.wp.element, window.wp.data, window.wp.hooks);\n";
        wp_add_inline_script($handle, $js);
    }

}

/** Initialize class */
global $cc_smart_toc_instance;
$cc_smart_toc_instance = new CC_Smart_TOC();


class CC_Smart_TOC_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'cc_smart_toc_widget',
            __('Smart TOC (Sidebar)', 'cc-smart-toc'),
            ['description' => __('Insert TOC into sidebar with fixed scroll threshold', 'cc-smart-toc')]
        );
    }


    public function widget($args, $instance)
    {
        global $post, $cc_smart_toc_cache, $cc_smart_toc_instance;

        if (!is_singular() || !$post) {
            return;
        }

        // Follow block_render logic: only apply exclusion when NOT in post content (e.g. sidebar, widgets)
        $is_in_content = doing_filter('the_content');

        if (!$is_in_content) {
            if ($cc_smart_toc_instance && (
                $cc_smart_toc_instance->is_excluded_by_posts($post->ID) ||
                $cc_smart_toc_instance->is_excluded_by_terms($post->ID)
            )) {
                return;
            }
        }
        // If the post type is not enabled in settings, do not display the widget
        $post_type = get_post_type($post);

        if ($cc_smart_toc_instance) {
            if (method_exists($cc_smart_toc_instance, 'is_enabled_post_type')) {
                if (!$cc_smart_toc_instance->is_enabled_post_type($post_type)) {
                    return;
                }
            } else {
                $enabled_post_types = (array) get_option('cc_toc_post_types', []);
                if (empty($enabled_post_types) || !in_array($post_type, $enabled_post_types, true)) {
                    return;
                }
            }
        }

        $pid = (int) $post->ID;

        if (empty($cc_smart_toc_cache[$pid]['toc'])) {
            if ($cc_smart_toc_instance) {
                list($toc, $processed) = $cc_smart_toc_instance->generate($post->post_content);
                $cc_smart_toc_cache[$pid] = [
                    'toc'     => $toc,
                    'content' => $processed,
                ];
            }
        }

        if (empty($cc_smart_toc_cache[$pid]['toc'])) {
            return;
        }
        echo wp_kses_post($args['before_widget']);

        echo '<div class="cc-toc-sidebar cc-toc-widget">';
        echo wp_kses_post($cc_smart_toc_cache[ $pid ]['toc']);
        echo '</div>';

        echo wp_kses_post($args['after_widget']);

    }
    public function form($instance)
    {
        // The fix_threshold setting has been removed and is now controlled by the global setting
        echo '<p>' . esc_html__('This widget uses the global fixed threshold setting.', 'cc-smart-toc') . '</p>';
    }

    public function update($new_instance, $old_instance)
    {
        // No need to store per-widget threshold settings
        return [];
    }
}
