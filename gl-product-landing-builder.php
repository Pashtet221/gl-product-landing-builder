<?php
/**
 * Plugin Name: GL Product Landing Builder
 * Description: Лёгкий визуальный редактор лендинг-блоков для товаров WooCommerce: шаблоны, включение/отключение, дублирование, позиция медиа, цвет, списки и иконки.
 * Version: 1.2.4
 * Author: WPDevStudio
 * Text Domain: gl-product-landing-builder
 */

if (!defined('ABSPATH')) exit;

final class GL_Product_Landing_Builder {
    const META_KEY = '_gl_product_landing_blocks';
    const OPTION_KEY = 'gl_product_landing_templates';
    const NONCE = 'gl_plb_nonce';

    public function __construct() {
        add_action('init', [$this, 'maybe_seed_templates']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('add_meta_boxes', [$this, 'add_metabox']);
        add_action('save_post_product', [$this, 'save_product'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'front_assets']);
        add_action('woocommerce_after_single_product_summary', [$this, 'render_current_product'], 12);
        add_shortcode('gl_product_landing_builder', [$this, 'shortcode']);
    }

    public function maybe_seed_templates() {
        if (get_option(self::OPTION_KEY, null) !== null) return;
        update_option(self::OPTION_KEY, $this->default_templates(), false);
    }

    private function default_templates() {
        return [
            [
                'id' => 'pressure-control',
                'name' => 'Контроль давления',
                'enabled' => 1,
                'layout' => 'media_text',
                'style' => 'light',
                'media_position' => 'left',
                'media_type' => 'image',
                'title' => 'Контроль давления без лишних устройств',
                'text' => "Встроенная манжета и интеллектуальный микрокомпрессор обеспечивают точное измерение давления прямо на запястье.\n\nБольше не нужно использовать отдельный тонометр — всё доступно в одном устройстве.",
                'image_id' => 0,
                'video_url' => '',
                'items_style' => 'cards',
                'items' => [],
            ],
            [
                'id' => 'health-grid',
                'name' => 'Показатели здоровья',
                'enabled' => 1,
                'layout' => 'features_media',
                'style' => 'light',
                'media_position' => 'right',
                'media_type' => 'image',
                'title' => 'Полный контроль показателей здоровья',
                'text' => '',
                'image_id' => 0,
                'video_url' => '',
                'items_style' => 'cards',
                'items' => [
                    ['text' => 'Артериальное давление', 'icon_image_id' => 0],
                    ['text' => 'ЭКГ', 'icon_image_id' => 0],
                    ['text' => 'Мониторинг сна', 'icon_image_id' => 0],
                    ['text' => 'Пульс и уровень кислорода (SpO2)', 'icon_image_id' => 0],
                    ['text' => 'Физическая активность', 'icon_image_id' => 0],
                ],
            ],
            [
                'id' => 'design',
                'name' => 'Дизайн',
                'enabled' => 1,
                'layout' => 'media_text',
                'style' => 'accent',
                'media_position' => 'left',
                'media_type' => 'image',
                'title' => 'Стильный и продуманный дизайн',
                'text' => "Классический круглый дисплей сочетается с эргономичным корпусом и удобным ремешком.\n\nЧасы подходят для повседневного использования и для тренировок.",
                'image_id' => 0,
                'video_url' => '',
                'items_style' => 'cards',
                'items' => [
                    ['text' => 'Доставка за 1 день', 'icon_image_id' => 0],
                    ['text' => 'Гарантия', 'icon_image_id' => 0],
                    ['text' => 'Поддержка клиентов', 'icon_image_id' => 0],
                ],
            ],
        ];
    }

    public function admin_menu() {
        add_submenu_page(
            'woocommerce',
            'Шаблоны лендинг-блоков',
            'Лендинг-блоки товаров',
            'manage_woocommerce',
            'gl-product-landing-builder',
            [$this, 'templates_page']
        );
    }

    public function templates_page() {
        if (!current_user_can('manage_woocommerce')) return;

        if (isset($_POST[self::NONCE]) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            $raw = isset($_POST['gl_templates_json']) ? wp_unslash($_POST['gl_templates_json']) : '[]';
            $templates = $this->sanitize_blocks_json($raw);
            update_option(self::OPTION_KEY, $templates, false);
            echo '<div class="notice notice-success"><p>Шаблоны сохранены.</p></div>';
        }

        $templates = get_option(self::OPTION_KEY, $this->default_templates());
        ?>
        <div class="wrap gl-plb-admin-wrap">
            <h1>Шаблоны лендинг-блоков товаров</h1>
            <p>Здесь ты создаёшь базовые шаблоны. На странице товара клиент сможет вставить шаблон, включить/отключить, дублировать и поменять контент, позицию картинки/видео и стиль.</p>
            <form method="post">
                <?php wp_nonce_field(self::NONCE, self::NONCE); ?>
                <div id="gl-plb-builder" class="gl-plb-builder" data-mode="templates"></div>
                <input type="hidden" name="gl_templates_json" id="gl-plb-json" value="<?php echo esc_attr(wp_json_encode($templates)); ?>">
                <p><button type="submit" class="button button-primary button-large">Сохранить шаблоны</button></p>
            </form>
        </div>
        <?php
    }

    public function add_metabox() {
        add_meta_box(
            'gl_product_landing_builder',
            'Лендинг-блоки товара',
            [$this, 'product_metabox'],
            'product',
            'normal',
            'high'
        );
    }

    public function product_metabox($post) {
        wp_nonce_field(self::NONCE, self::NONCE);
        $blocks = get_post_meta($post->ID, self::META_KEY, true);
        if (!is_array($blocks)) $blocks = [];
        $templates = get_option(self::OPTION_KEY, $this->default_templates());
        ?>
        <p>Добавляйте блоки как в мини-конструкторе. Каждый блок можно отключить, дублировать, перетащить, поменять цвет и позицию медиа.</p>
        <div id="gl-plb-builder" class="gl-plb-builder" data-mode="product" data-templates="<?php echo esc_attr(wp_json_encode($templates)); ?>"></div>
        <input type="hidden" name="gl_product_landing_blocks_json" id="gl-plb-json" value="<?php echo esc_attr(wp_json_encode($blocks)); ?>">
        <?php
    }

    public function save_product($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), self::NONCE)) return;

        $raw = isset($_POST['gl_product_landing_blocks_json']) ? wp_unslash($_POST['gl_product_landing_blocks_json']) : '[]';
        $blocks = $this->sanitize_blocks_json($raw);
        update_post_meta($post_id, self::META_KEY, $blocks);
    }

    private function sanitize_blocks_json($raw) {
        $data = json_decode($raw, true);
        if (!is_array($data)) return [];

        $clean = [];
        foreach ($data as $block) {
            if (!is_array($block)) continue;
            $items = [];
            if (!empty($block['items']) && is_array($block['items'])) {
                foreach ($block['items'] as $item) {
                    if (!is_array($item)) continue;
                    $items[] = [
                        'text' => sanitize_text_field($item['text'] ?? ''),
                        'icon_image_id' => absint($item['icon_image_id'] ?? 0),
                        'icon_image_url' => esc_url_raw($item['icon_image_url'] ?? ''),
                    ];
                }
            }
            $clean[] = [
                'id' => sanitize_key($block['id'] ?? wp_generate_uuid4()),
                'name' => sanitize_text_field($block['name'] ?? ''),
                'enabled' => !empty($block['enabled']) ? 1 : 0,
                'layout' => $this->sanitize_choice($block['layout'] ?? 'media_text', ['media_text','features_media','text_only','features_only'], 'media_text'),
                'style' => $this->sanitize_choice($block['style'] ?? 'light', ['light','dark','accent','soft'], 'light'),
                'items_style' => $this->sanitize_choice($block['items_style'] ?? 'cards', ['cards','plain'], 'cards'),
                'media_position' => $this->sanitize_choice($block['media_position'] ?? 'left', ['left','right','top','bottom'], 'left'),
                'media_type' => $this->sanitize_choice($block['media_type'] ?? 'image', ['none','image','video'], 'image'),
                'title' => sanitize_text_field($block['title'] ?? ''),
                'text' => wp_kses_post($block['text'] ?? ''),
                'image_id' => absint($block['image_id'] ?? 0),
                'image_url' => esc_url_raw($block['image_url'] ?? ''),
                'video_url' => esc_url_raw($block['video_url'] ?? ''),
                'items' => $items,
            ];
        }
        return $clean;
    }

    private function sanitize_choice($value, $allowed, $default) {
        $value = sanitize_key($value);
        return in_array($value, $allowed, true) ? $value : $default;
    }

    public function admin_assets($hook) {
        $screen = get_current_screen();
        $is_product = $screen && $screen->post_type === 'product';
        $is_templates = isset($_GET['page']) && $_GET['page'] === 'gl-product-landing-builder';
        if (!$is_product && !$is_templates) return;

        wp_enqueue_media();
        wp_enqueue_editor();
        wp_enqueue_style('gl-plb-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', [], '1.2.4');
        wp_enqueue_script('gl-plb-admin', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery', 'wp-editor'], '1.2.4', true);
        wp_localize_script('gl-plb-admin', 'GL_PLB', [
            'templates' => get_option(self::OPTION_KEY, $this->default_templates()),
        ]);
    }

    public function front_assets() {
        if (!is_product()) return;
        wp_enqueue_style('gl-plb-front', plugin_dir_url(__FILE__) . 'assets/front.css', [], '1.2.4');
    }

    public function shortcode($atts) {
        $product_id = get_the_ID();
        if (!$product_id) return '';
        return $this->get_render_html($product_id);
    }

    public function render_current_product() {
        if (!is_product()) return;
        echo $this->get_render_html(get_the_ID());
    }

    private function get_render_html($product_id) {
        $blocks = get_post_meta($product_id, self::META_KEY, true);
        if (!is_array($blocks) || empty($blocks)) return '';

        ob_start();
        echo '<section class="gl-plb-sections"><div class="gl-plb-container">';
        foreach ($blocks as $block) {
            if (empty($block['enabled'])) continue;
            $this->render_block($block);
        }
        echo '</div></section>';
        return ob_get_clean();
    }

    private function render_block($block) {
        $layout = $block['layout'] ?? 'media_text';
        $style = sanitize_html_class($block['style'] ?? 'light');
        $media_position = $block['media_position'] ?? 'left';
        $media_type = $block['media_type'] ?? 'image';
        $title = $block['title'] ?? '';
        $text = $block['text'] ?? '';
        $items = !empty($block['items']) && is_array($block['items']) ? $block['items'] : [];
        $media_html = $this->media_html($block);
        $items_style = $this->sanitize_choice($block['items_style'] ?? 'cards', ['cards','plain'], 'cards');

        $is_health = in_array($layout, ['features_media', 'features_only'], true);
        $has_media = $media_html && $media_type !== 'none' && !in_array($layout, ['text_only', 'features_only'], true);

        $card_classes = $is_health ? 'gl-card gl-product-health-block' : 'gl-card gl-product-info-block';
        $card_classes .= ' gl-product-' . ($is_health ? 'health' : 'info') . '-block--media-' . sanitize_html_class($media_position);

        if ($style && $style !== 'light') {
            $card_classes .= ' gl-product-' . ($is_health ? 'health' : 'info') . '-block--' . $style;
        }

        if ($items_style === 'plain') {
            $card_classes .= ' gl-product-list-plain';
        }

        if (!$has_media) {
            $card_classes .= ' gl-product-' . ($is_health ? 'health' : 'info') . '-block--no-media';
        }

        if (!$is_health && $media_position === 'left') {
            $card_classes .= ' gl-product-info-block--reverse-mobile';
        }

        echo '<section class="gl-home-section">';
        echo '<div class="' . esc_attr($card_classes) . '">';

        if ($is_health) {
            if ($has_media && in_array($media_position, ['left', 'top'], true)) {
                echo '<div class="gl-product-health-block__media">' . $media_html . '</div>';
            }

            echo '<div class="gl-product-health-block__content">';
            if ($title) {
                echo '<h2>' . esc_html($title) . '</h2>';
            }
            if ($text) {
                echo '<div class="gl-product-info-block__text">' . wpautop(wp_kses_post($text)) . '</div>';
            }
            if ($items) {
                echo '<ul class="gl-product-health-list">';
                foreach ($items as $item) {
                    $item_text = $item['text'] ?? '';
                    if (!$item_text) {
                        continue;
                    }
                    echo '<li>' . esc_html($item_text) . '</li>';
                }
                echo '</ul>';

                echo '<div class="gl-product-health-icons">';
                foreach ($items as $item) {
                    $item_text = $item['text'] ?? '';
                    $icon_id = absint($item['icon_image_id'] ?? 0);
                    if (!$item_text || !$icon_id) {
                        continue;
                    }
                    echo '<div class="gl-card gl-product-health-icons__item">';
                    echo wp_get_attachment_image($icon_id, 'medium', false, ['loading' => 'lazy', 'alt' => esc_attr($item_text)]);
                    echo '<span>' . esc_html($item_text) . '</span>';
                    echo '</div>';
                }
                echo '</div>';
            }
            echo '</div>';

            if ($has_media && in_array($media_position, ['right', 'bottom'], true)) {
                echo '<div class="gl-product-health-block__media">' . $media_html . '</div>';
            }
        } else {
            if ($has_media && in_array($media_position, ['left', 'top'], true)) {
                echo '<div class="gl-product-info-block__media">' . $media_html . '</div>';
            }

            echo '<div class="gl-product-info-block__content">';
            if ($title) {
                echo '<h2>' . esc_html($title) . '</h2>';
            }
            if ($text) {
                echo '<div class="gl-product-info-block__text">' . wpautop(wp_kses_post($text)) . '</div>';
            }
            if ($items) {
                echo '<div class="gl-product-benefits gl-product-benefits--inline">';
                foreach ($items as $item) {
                    $item_text = $item['text'] ?? '';
                    $icon_id = absint($item['icon_image_id'] ?? 0);
                    if (!$item_text) {
                        continue;
                    }
                    echo '<div class="gl-card gl-product-benefit">';
                    echo '<div class="gl-product-benefit__icon">';
                    if ($icon_id) {
                        echo wp_get_attachment_image($icon_id, 'medium', false, ['loading' => 'lazy', 'alt' => esc_attr($item_text)]);
                    }
                    echo '</div>';
                    echo '<div class="gl-product-benefit__text">' . esc_html($item_text) . '</div>';
                    echo '</div>';
                }
                echo '</div>';
            }
            echo '</div>';

            if ($has_media && in_array($media_position, ['right', 'bottom'], true)) {
                echo '<div class="gl-product-info-block__media">' . $media_html . '</div>';
            }
        }

        echo '</div>';
        echo '</section>';
    }

    private function media_html($block) {
        $media_type = $block['media_type'] ?? 'image';
        if ($media_type === 'image') {
            $image_id = absint($block['image_id'] ?? 0);
            if (!$image_id) return '';
            return wp_get_attachment_image($image_id, 'large', false, ['loading' => 'lazy']);
        }
        if ($media_type === 'video') {
            $url = esc_url($block['video_url'] ?? '');
            if (!$url) return '';
            $embed = wp_oembed_get($url);
            if ($embed) return '<div class="gl-plb-video">' . $embed . '</div>';
            return '<div class="gl-plb-video"><iframe src="' . $url . '" loading="lazy" allowfullscreen></iframe></div>';
        }
        return '';
    }

    private function icon_svg($icon) {
        $icon = sanitize_key($icon);
        $paths = [
            'truck' => '<path d="M3 7h10v8H3z"/><path d="M13 10h4l3 3v2h-7z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
            'heart' => '<path d="M12 21s-7-4.4-9.5-8.7C.4 8.6 2.7 5 6.3 5c2 0 3.3 1.1 3.7 1.8C10.7 6.1 12 5 14 5c3.6 0 5.9 3.6 3.8 7.3C19 16.6 12 21 12 21z"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.2-4 4-6 8-6s6.8 2 8 6"/>',
            'pulse' => '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
            'check' => '<path d="M20 6 9 17l-5-5"/>',
        ];
        $path = $paths[$icon] ?? $paths['check'];
        return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
    }
}

new GL_Product_Landing_Builder();
