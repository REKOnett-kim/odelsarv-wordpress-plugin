<?php
/**
 * Plugin Name: Odelsarv
 * Plugin URI:  https://odelsarv.no
 * Description: Viser varene fra gårdens utsalg i Odelsarv på nettsiden din, alltid oppdatert. Kjøpet skjer i Odelsarv.
 * Version:     0.1.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      Odelsarv AS
 * Author URI:  https://odelsarv.no
 * License:     GPL-2.0-or-later
 * Text Domain: odelsarv
 *
 * Plan: docs/gardsnettsider-plan-2026-12-15.md i Odelsarv-repoet. Odelsarv er fasit for pris,
 * lager og om varen kan kjøpes. Utvidelsen leser bare offentlige data og setter ingen
 * informasjonskapsler.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ODELSARV_VERSION', '0.1.2');
define('ODELSARV_DEFAULT_CATALOG', 'https://zktalamumjhxmtoweenq.supabase.co/functions/v1/public-catalog');
define('ODELSARV_CACHE_SECONDS', 120);

/** The catalog address. A test site can point to the test server under Innstillinger > Odelsarv. */
function odelsarv_catalog_url() {
    $url = trim((string) get_option('odelsarv_catalog_url', ''));
    return $url !== '' ? $url : ODELSARV_DEFAULT_CATALOG;
}

/** The app the fallback button opens: the test app when the site reads the test catalog. */
function odelsarv_app_url() {
    return strpos(odelsarv_catalog_url(), 'nbkhxaknwvjcodwqntnn') !== false ? 'https://odelsarv-test.expo.app' : 'https://odelsarv.app';
}

/** An id from an id or a pasted Odelsarv link («.../customer/outlet/<id>?productId=<id>»). */
function odelsarv_pick_id($value, $kind = 'outlet') {
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';
    if ($kind === 'product' && preg_match('/(?:productId|produkt)=(' . $uuid . ')/', $value, $m)) {
        return strtolower($m[1]);
    }
    if ($kind === 'outlet' && preg_match('#/outlet/(' . $uuid . ')#', $value, $m)) {
        return strtolower($m[1]);
    }
    if (preg_match('/^' . $uuid . '$/', $value)) {
        return strtolower($value);
    }
    return '';
}

/** Reads the catalog, cached for two minutes. Null when Odelsarv does not answer. */
function odelsarv_fetch(array $query) {
    $url = add_query_arg($query, odelsarv_catalog_url());
    $key = 'odelsarv_' . md5($url);
    $cached = get_transient($key);
    if (is_array($cached)) {
        return $cached;
    }
    $res = wp_remote_get($url, array('timeout' => 8, 'headers' => array('Accept' => 'application/json')));
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) {
        return null;
    }
    $data = json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($data)) {
        return null;
    }
    set_transient($key, $data, ODELSARV_CACHE_SECONDS);
    return $data;
}

function odelsarv_kr($amount) {
    return number_format_i18n((float) $amount, 0) . ' kr';
}

/** The price line as the app shows it: «63 kr/stk», «Fra 60 kr», «Pris etter avtale». */
function odelsarv_price_text(array $p) {
    if (!empty($p['priceOnRequest']) || !isset($p['price']) || $p['price'] === null) {
        return __('Pris etter avtale', 'odelsarv');
    }
    $unit = !empty($p['perKg']) ? 'kg' : (isset($p['unit']) ? $p['unit'] : 'stk');
    $price = odelsarv_kr($p['price']) . '/' . $unit;
    return !empty($p['fromPrice']) ? sprintf(__('Fra %s', 'odelsarv'), $price) : $price;
}

function odelsarv_button_text(array $p, $default) {
    if (!empty($p['soldOut'])) {
        return __('Se varen', 'odelsarv');
    }
    if (!empty($p['askFirst'])) {
        return __('Send forespørsel', 'odelsarv');
    }
    if (!empty($p['booking'])) {
        return __('Book tid', 'odelsarv');
    }
    return $default;
}

function odelsarv_card(array $p, $button) {
    $out = '<article class="odelsarv-card' . (!empty($p['soldOut']) ? ' is-sold-out' : '') . '">';
    if (!empty($p['image'])) {
        $out .= '<a class="odelsarv-card__image" href="' . esc_url($p['url']) . '" rel="noopener"><img src="' . esc_url($p['image']) . '" alt="' . esc_attr($p['name']) . '" loading="lazy" decoding="async"></a>';
    }
    $out .= '<div class="odelsarv-card__body">';
    $out .= '<h3 class="odelsarv-card__name">' . esc_html($p['name']) . '</h3>';
    $out .= '<p class="odelsarv-card__price">' . esc_html(odelsarv_price_text($p)) . '</p>';
    if (!empty($p['soldOut'])) {
        $out .= '<p class="odelsarv-card__note">' . esc_html__('Utsolgt nå', 'odelsarv') . '</p>';
    } elseif (isset($p['orderOnline']) && $p['orderOnline'] === false) {
        $out .= '<p class="odelsarv-card__note">' . esc_html__('Selges bare på stedet', 'odelsarv') . '</p>';
    }
    $out .= '<a class="odelsarv-button" href="' . esc_url($p['url']) . '" rel="noopener">' . esc_html(odelsarv_button_text($p, $button)) . '</a>';
    $out .= '</div></article>';
    return $out;
}

/**
 * The HTML for an outlet or one product. Used by the shortcode and the block.
 * When Odelsarv does not answer, a plain button to the outlet is shown instead.
 */
function odelsarv_render(array $args) {
    $outlet = odelsarv_pick_id(isset($args['utsalg']) ? $args['utsalg'] : '', 'outlet');
    $product = odelsarv_pick_id(isset($args['vare']) ? $args['vare'] : '', 'product');
    $category = isset($args['kategori']) ? sanitize_key($args['kategori']) : '';
    $limit = isset($args['antall']) ? max(1, min(100, (int) $args['antall'])) : 12;
    $button = isset($args['knapp']) && $args['knapp'] !== '' ? $args['knapp'] : __('Kjøp i Odelsarv', 'odelsarv');
    if ($outlet === '' && $product === '') {
        $outlet = odelsarv_pick_id(get_option('odelsarv_outlet', ''), 'outlet');
    }
    if ($outlet === '' && $product === '') {
        return current_user_can('edit_posts')
            ? '<p class="odelsarv-empty">' . esc_html__('Odelsarv: lim inn lenken til utsalget ditt (Kopier til nettsiden i appen).', 'odelsarv') . '</p>'
            : '';
    }

    wp_enqueue_style('odelsarv');
    if ($product !== '') {
        $data = odelsarv_fetch(array('product' => $product));
        if (!$data || empty($data['product'])) {
            return '';
        }
        return '<div class="odelsarv odelsarv--one">' . odelsarv_card($data['product'], $button) . '</div>';
    }

    $query = array('outlet' => $outlet, 'limit' => $limit);
    if ($category !== '') {
        $query['category'] = $category;
    }
    $data = odelsarv_fetch($query);
    if (!$data || empty($data['outlet'])) {
        $fallback = odelsarv_app_url() . '/customer/outlet/' . rawurlencode($outlet);
        return '<p class="odelsarv odelsarv--fallback"><a class="odelsarv-button" href="' . esc_url($fallback) . '" rel="noopener">' . esc_html__('Se varene i Odelsarv', 'odelsarv') . '</a></p>';
    }
    $cards = '';
    foreach ($data['products'] as $p) {
        $cards .= odelsarv_card($p, $button);
    }
    if ($cards === '') {
        $cards = '<p class="odelsarv-empty">' . esc_html__('Ingen varer ute akkurat nå.', 'odelsarv') . '</p>';
    }
    $all = '<p class="odelsarv__all"><a href="' . esc_url($data['outlet']['url']) . '" rel="noopener">' . esc_html(sprintf(__('Alt fra %s i Odelsarv', 'odelsarv'), $data['outlet']['name'])) . '</a></p>';
    return '<div class="odelsarv odelsarv--grid">' . $cards . '</div>' . $all;
}

/** [odelsarv utsalg="<lenke eller id>" vare="<lenke eller id>" kategori="gronnsaker" antall="12" knapp="Kjøp"] */
function odelsarv_shortcode($atts) {
    $atts = shortcode_atts(array('utsalg' => '', 'vare' => '', 'kategori' => '', 'antall' => 12, 'knapp' => ''), $atts, 'odelsarv');
    return odelsarv_render($atts);
}

function odelsarv_block_render($attributes) {
    return odelsarv_render(array(
        'utsalg' => isset($attributes['outlet']) ? $attributes['outlet'] : '',
        'vare' => isset($attributes['product']) ? $attributes['product'] : '',
        'kategori' => isset($attributes['category']) ? $attributes['category'] : '',
        'antall' => isset($attributes['limit']) ? $attributes['limit'] : 12,
        'knapp' => isset($attributes['button']) ? $attributes['button'] : '',
    ));
}

add_action('init', function () {
    wp_register_style('odelsarv', plugins_url('assets/odelsarv.css', __FILE__), array(), ODELSARV_VERSION);
    wp_register_script(
        'odelsarv-block',
        plugins_url('assets/block.js', __FILE__),
        array('wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n'),
        ODELSARV_VERSION,
        true
    );
    add_shortcode('odelsarv', 'odelsarv_shortcode');
    register_block_type(__DIR__ . '/block.json', array(
        'render_callback' => 'odelsarv_block_render',
        'editor_script' => 'odelsarv-block',
        'style' => 'odelsarv',
    ));
});

/* Innstillinger > Odelsarv */
add_action('admin_init', function () {
    register_setting('odelsarv', 'odelsarv_outlet', array('type' => 'string', 'sanitize_callback' => 'sanitize_text_field'));
    register_setting('odelsarv', 'odelsarv_catalog_url', array('type' => 'string', 'sanitize_callback' => 'esc_url_raw'));
});

add_action('admin_menu', function () {
    add_options_page('Odelsarv', 'Odelsarv', 'manage_options', 'odelsarv', function () {
        ?>
        <div class="wrap">
            <h1>Odelsarv</h1>
            <p><?php esc_html_e('Lim inn lenken til utsalget ditt. Du finner den i Odelsarv-appen under utsalget: Kopier til nettsiden.', 'odelsarv'); ?></p>
            <form method="post" action="options.php">
                <?php settings_fields('odelsarv'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="odelsarv_outlet"><?php esc_html_e('Utsalget ditt', 'odelsarv'); ?></label></th>
                        <td><input name="odelsarv_outlet" id="odelsarv_outlet" type="text" class="regular-text" value="<?php echo esc_attr(get_option('odelsarv_outlet', '')); ?>" placeholder="https://odelsarv.app/customer/outlet/..."></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="odelsarv_catalog_url"><?php esc_html_e('Adresse til varelisten (bare for test)', 'odelsarv'); ?></label></th>
                        <td><input name="odelsarv_catalog_url" id="odelsarv_catalog_url" type="url" class="regular-text" value="<?php echo esc_attr(get_option('odelsarv_catalog_url', '')); ?>" placeholder="<?php echo esc_attr(ODELSARV_DEFAULT_CATALOG); ?>"></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <h2><?php esc_html_e('Slik bruker du det', 'odelsarv'); ?></h2>
            <p><?php esc_html_e('Legg til blokken «Odelsarv» på en side, eller skriv [odelsarv] der varene skal stå. For én vare: [odelsarv vare="lenken til varen"].', 'odelsarv'); ?></p>
        </div>
        <?php
    });
});
