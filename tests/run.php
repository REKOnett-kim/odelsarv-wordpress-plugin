<?php
/**
 * Test run for the Odelsarv plugin without a WordPress install.
 * Stubs the few WordPress functions the plugin uses and checks what the shortcode prints.
 * Reads tests/fixtures/outlet.json, so it needs no network. With --live it reads the real
 * TEST catalog instead, to see that the plugin and public-catalog still agree.
 *
 *   php tests/run.php            # checks
 *   php tests/run.php out/       # checks and writes the HTML of each case
 *   php tests/run.php --live     # the same checks against the Odelsarv test server
 */
$args = array_slice($argv, 1);
define('LIVE', in_array('--live', $args, true));
$args = array_values(array_diff($args, array('--live')));
define('ABSPATH', __DIR__);
const TEST_CATALOG = 'https://nbkhxaknwvjcodwqntnn.supabase.co/functions/v1/public-catalog';
define('TEST_OUTLET', LIVE ? 'b1c67820-c139-4d55-aed4-a6ece7d7fd2c' : '11111111-1111-4111-8111-111111111111');

$GLOBALS['opt'] = array('odelsarv_catalog_url' => TEST_CATALOG);
$GLOBALS['transients'] = array();
$GLOBALS['http'] = 0;
$GLOBALS['can_edit'] = false;

function get_option($k, $d = '') { return isset($GLOBALS['opt'][$k]) ? $GLOBALS['opt'][$k] : $d; }
function get_transient($k) { return isset($GLOBALS['transients'][$k]) ? $GLOBALS['transients'][$k] : false; }
function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; return true; }
function add_query_arg(array $q, $url) { return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($q); }
function wp_remote_get($url, $args = array()) {
    $GLOBALS['http']++;
    if (!LIVE) return fixture_get($url);
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20));
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $body === false ? new WP_Error() : array('code' => $code, 'body' => $body);
}
/** Answers as public-catalog does, from the fixture. */
function fixture_get($url) {
    $notFound = array('code' => 404, 'body' => '{"error":"Not found"}');
    if (strpos($url, TEST_CATALOG . '?') !== 0) return $notFound;
    $data = json_decode(file_get_contents(__DIR__ . '/fixtures/outlet.json'), true);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    if (isset($q['product'])) {
        foreach ($data['products'] as $p) {
            if ($p['id'] === $q['product']) {
                return array('code' => 200, 'body' => json_encode(array('version' => $data['version'], 'product' => $p, 'outlets' => array($data['outlet']))));
            }
        }
        return $notFound;
    }
    if (!isset($q['outlet']) || $q['outlet'] !== $data['outlet']['id']) return $notFound;
    if (!empty($q['category'])) {
        $data['products'] = array_values(array_filter($data['products'], function ($p) use ($q) { return $p['category'] === $q['category']; }));
    }
    $data['products'] = array_slice($data['products'], 0, isset($q['limit']) ? (int) $q['limit'] : 100);
    return array('code' => 200, 'body' => json_encode($data));
}
class WP_Error {}
function is_wp_error($x) { return $x instanceof WP_Error; }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return preg_match('#^https?://#', (string) $s) ? esc_html($s) : ''; }
function __($s, $d = '') { return $s; }
function esc_html__($s, $d = '') { return esc_html($s); }
function number_format_i18n($n, $d = 0) { return number_format($n, $d, ',', ' '); }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($s)); }
function current_user_can($c) { return $GLOBALS['can_edit']; }
function wp_enqueue_style($h) {}
function shortcode_atts($d, $a, $n = '') { return array_merge($d, array_intersect_key((array) $a, $d)); }
function add_action() {}
function add_shortcode() {}
function register_block_type() {}

require dirname(__DIR__) . '/odelsarv/odelsarv.php';

$out = isset($args[0]) ? rtrim($args[0], '/') : '';
if ($out !== '' && !is_dir($out)) mkdir($out, 0777, true);
$fail = 0; $n = 0;
function check($name, $ok, $html = '') {
    global $fail, $n, $out;
    $n++;
    echo ($ok ? 'OK   ' : 'FEIL ') . $name . "\n";
    if (!$ok) $fail++;
    if ($out !== '' && $html !== '') file_put_contents("$out/" . preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) . '.html', $html);
}
function cards($h) { return substr_count($h, '<article class="odelsarv-card'); }

// The catalog itself, so the cases below can pick real products.
$raw = json_decode(wp_remote_retrieve_body(wp_remote_get(TEST_CATALOG . '?outlet=' . TEST_OUTLET . '&limit=100')), true);
if (empty($raw['products'])) { echo "FEIL ingen vareliste å teste mot\n"; exit(1); }
$all = $raw['products'];
$find = function ($f) use ($all) { foreach ($all as $p) if ($f($p)) return $p; return null; };

$h = odelsarv_shortcode(array('utsalg' => 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET));
check('Utsalg fra lenke gir varekort', cards($h) > 0 && strpos($h, 'odelsarv--grid') !== false, $h);
check('Lenke til hele utsalget nederst', strpos($h, 'Alt fra ' . esc_html($raw['outlet']['name'])) !== false);
check('Ingen bondepris eller lager i utdata', strpos($h, 'bondepris') === false && strpos($h, '"stock"') === false);
$first = $all[0];
check('Første vare har riktig kundepris', strpos($h, esc_html(odelsarv_price_text($first))) !== false);
check('Knapper går til testappen', strpos($h, 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET . '?productId=') !== false);

$before = $GLOBALS['http'];
odelsarv_shortcode(array('utsalg' => 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET));
check('Andre visning kommer fra hurtiglageret (ingen nytt kall)', $GLOBALS['http'] === $before);

$h = odelsarv_shortcode(array('utsalg' => TEST_OUTLET, 'antall' => 3));
check('antall="3" gir tre kort', cards($h) === 3, $h);

$cat = $find(function ($p) { return !empty($p['category']); });
if ($cat) {
    $h = odelsarv_shortcode(array('utsalg' => TEST_OUTLET, 'kategori' => $cat['category'], 'antall' => 100));
    $want = count(array_filter($all, function ($p) use ($cat) { return $p['category'] === $cat['category']; }));
    check('kategori="' . $cat['category'] . '" gir bare den kategorien (' . $want . ')', cards($h) === $want, $h);
}

$one = $all[0];
$h = odelsarv_shortcode(array('vare' => 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET . '?produkt=' . $one['id']));
check('Én vare fra lenke med produkt=', cards($h) === 1 && strpos($h, esc_html($one['name'])) !== false, $h);

$ask = $find(function ($p) { return !empty($p['askFirst']); });
if ($ask) {
    $h = odelsarv_shortcode(array('vare' => $ask['id']));
    check('Spør først: «Send forespørsel»' . ($ask['priceOnRequest'] ? ' og «Pris etter avtale»' : ''), strpos($h, 'Send forespørsel') !== false && (!$ask['priceOnRequest'] || strpos($h, 'Pris etter avtale') !== false), $h);
}
$book = $find(function ($p) { return !empty($p['booking']) && empty($p['askFirst']); });
if ($book) {
    $h = odelsarv_shortcode(array('vare' => $book['id']));
    check('Booking: «Book tid»', strpos($h, 'Book tid') !== false, $h);
}
$from = $find(function ($p) { return !empty($p['fromPrice']); });
if ($from) {
    $h = odelsarv_shortcode(array('vare' => $from['id']));
    check('Varianter: «Fra X kr»', strpos($h, 'Fra ') !== false, $h);
}
$sold = $find(function ($p) { return !empty($p['soldOut']); });
if ($sold) {
    $h = odelsarv_shortcode(array('vare' => $sold['id']));
    check('Utsolgt: «Utsolgt nå», grått bilde og «Se varen» i stedet for kjøp', strpos($h, 'Utsolgt nå') !== false && strpos($h, 'is-sold-out') !== false && strpos($h, 'Se varen') !== false && strpos($h, 'Kjøp i Odelsarv') === false, $h);
} else {
    echo "INFO ingen utsolgt vare i testutsalget nå\n";
}

if (!LIVE) {
    // The fixture has one of each kind, so none of the cases above may be skipped.
    check('Eksempeldata dekker spør først, booking, varianter og utsolgt', $ask && $book && $from && $sold);
    $h = odelsarv_shortcode(array('utsalg' => TEST_OUTLET, 'antall' => 100));
    check('Løsvekt vises per kg', strpos($h, '42 kr/kg') !== false);
    check('Vare som bare selges på stedet får beskjed om det', strpos($h, 'Selges bare på stedet') !== false);
    check('Varenavn blir vist som tekst', strpos($h, 'Brokkoli &amp; blomkål') !== false);
}

$h = odelsarv_shortcode(array('utsalg' => TEST_OUTLET, 'knapp' => '<script>alert(1)</script>'));
check('Egen knappetekst blir vist som tekst, ikke kode', strpos($h, '<script>') === false && strpos($h, '&lt;script&gt;') !== false);

$h = odelsarv_shortcode(array('vare' => '00000000-0000-0000-0000-000000000000'));
check('Ukjent vare viser ingenting', $h === '');

$h = odelsarv_shortcode(array('utsalg' => 'ikke en lenke'));
check('Ugyldig lenke for besøkende: ingenting', $h === '');
$GLOBALS['can_edit'] = true;
$h = odelsarv_shortcode(array());
check('Uten utsalg for redaktør: hjelpetekst', strpos($h, 'lim inn lenken') !== false);
$GLOBALS['can_edit'] = false;
check('Uten utsalg for besøkende: ingenting', odelsarv_shortcode(array()) === '');

$GLOBALS['opt']['odelsarv_outlet'] = 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET;
check('Utsalg fra innstillingene når kortkoden er tom', cards(odelsarv_shortcode(array())) > 0);
unset($GLOBALS['opt']['odelsarv_outlet']);

$GLOBALS['opt']['odelsarv_catalog_url'] = 'https://nbkhxaknwvjcodwqntnn.supabase.co/functions/v1/finnes-ikke';
$GLOBALS['transients'] = array();
$h = odelsarv_shortcode(array('utsalg' => TEST_OUTLET));
check('Odelsarv svarer ikke: vanlig knapp til utsalget i testappen', strpos($h, 'odelsarv--fallback') !== false && strpos($h, 'https://odelsarv-test.expo.app/customer/outlet/' . TEST_OUTLET) !== false, $h);
$GLOBALS['opt']['odelsarv_catalog_url'] = '';
check('Uten testadresse leses produksjon', odelsarv_catalog_url() === ODELSARV_DEFAULT_CATALOG && odelsarv_app_url() === 'https://odelsarv.app');

echo "\n" . ($n - $fail) . " av $n grønne.\n";
exit($fail ? 1 : 0);
