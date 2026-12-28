<?php
/**
 * Plugin Name:       Garuda Redirect
 * Plugin URI:        https://github.com/Dediariko/garuda-redirect
 * Description:       Kelola redirect URL lama ke URL baru dari wp-admin. Manusia cukup isi URL lama dan tujuan, tanpa mengedit tema.
 * Version:           1.0.0
 * Author:            Garuda Website
 * Author URI:        https://garuda.website/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * Text Domain:       garuda-redirect
 */

if (!defined('ABSPATH')) {
    exit;
}

define('GARUDA_REDIRECT_VERSION', '1.0.0');
define('GARUDA_REDIRECT_OPTION', 'garuda_redirect_rules');

/** Normalisasi path: selalu diawali /, tanpa slash akhir (kecuali root). */
function garuda_redirect_normalize_path($url) {
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    $path = parse_url($url, PHP_URL_PATH);
    if ($path === null || $path === false || $path === '') {
        $path = $url;
    }
    $path = '/' . ltrim(urldecode($path), '/');
    if ($path !== '/') {
        $path = rtrim($path, '/');
    }
    return $path;
}

/** Tujuan boleh path (/blog/artikel/) atau URL penuh (https://...). */
function garuda_redirect_normalize_target($url) {
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url)) {
        return esc_url_raw($url);
    }
    $path = garuda_redirect_normalize_path($url);
    return $path === '/' ? '/' : $path . '/';
}

function garuda_redirect_rules() {
    $rules = get_option(GARUDA_REDIRECT_OPTION, array());
    return is_array($rules) ? $rules : array();
}

function garuda_redirect_save_rules($rules) {
    update_option(GARUDA_REDIRECT_OPTION, array_values($rules), true);
}

/** Jalankan redirect sedini mungkin, sebelum canonical WordPress. */
add_action('template_redirect', function () {
    if (is_admin()) {
        return;
    }
    $request = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $path = garuda_redirect_normalize_path($request);
    if ($path === '' || $path === '/') {
        return;
    }
    foreach (garuda_redirect_rules() as $i => $rule) {
        if (empty($rule['enabled'])) {
            continue;
        }
        if (strcasecmp(garuda_redirect_normalize_path($rule['source']), $path) !== 0) {
            continue;
        }
        $target = garuda_redirect_normalize_target($rule['target']);
        if ($target === '' || strcasecmp(garuda_redirect_normalize_path($target), $path) === 0) {
            return; // jangan loop ke diri sendiri
        }
        $rules = garuda_redirect_rules();
        if (isset($rules[$i])) {
            $rules[$i]['hits'] = (int) ($rules[$i]['hits'] ?? 0) + 1;
            $rules[$i]['last_hit'] = current_time('mysql');
            garuda_redirect_save_rules($rules);
        }
        $code = in_array((int) $rule['code'], array(301, 302, 307, 308), true) ? (int) $rule['code'] : 301;
        $destination = preg_match('#^https?://#i', $target) ? $target : home_url($target);
        // home_url() sudah mengandung subfolder instalasi (mis. /blog);
        // target yang ditulis lengkap dengan subfolder jangan digandakan.
        $home_path = garuda_redirect_normalize_path(home_url('/'));
        if (!preg_match('#^https?://#i', $target) && $home_path !== '/'
            && stripos($target, $home_path . '/') === 0) {
            $destination = home_url(substr($target, strlen($home_path)));
        }
        wp_redirect($destination, $code, 'Garuda Redirect');
        exit;
    }
}, 0);

/** Menu manusia: Perkakas > Garuda Redirect. */
add_action('admin_menu', function () {
    add_management_page(
        'Garuda Redirect',
        'Garuda Redirect',
        'manage_options',
        'garuda-redirect',
        'garuda_redirect_admin_page'
    );
});

function garuda_redirect_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $rules = garuda_redirect_rules();
    $edit_id = isset($_GET['edit']) ? sanitize_text_field(wp_unslash($_GET['edit'])) : '';
    $edit = null;
    foreach ($rules as $rule) {
        if ((string) $rule['id'] === $edit_id) {
            $edit = $rule;
        }
    }
    ?>
    <div class="wrap">
        <h1>Garuda Redirect</h1>
        <p>Redirect URL lama ke URL baru. Tulis path lengkap seperti yang terlihat di browser,
           contoh URL lama <code>/blog/slug-lama/</code> dan tujuan <code>/blog/slug-baru/</code>.
           Slug artikel yang diganti namanya juga bisa ditangani di sini, tanpa mengedit tema.</p>
        <?php if (isset($_GET['tersimpan'])) : ?>
            <div class="notice notice-success is-dismissible"><p>Redirect tersimpan.</p></div>
        <?php endif; ?>
        <?php if (isset($_GET['galat'])) : ?>
            <div class="notice notice-error is-dismissible"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['galat']))); ?></p></div>
        <?php endif; ?>

        <h2><?php echo $edit ? 'Ubah redirect' : 'Tambah redirect'; ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('garuda_redirect_save'); ?>
            <input type="hidden" name="action" value="garuda_redirect_save">
            <input type="hidden" name="id" value="<?php echo esc_attr($edit['id'] ?? ''); ?>">
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="gr-source">URL lama</label></th>
                    <td><input name="source" id="gr-source" type="text" class="regular-text" required
                               placeholder="/blog/slug-lama/"
                               value="<?php echo esc_attr($edit['source'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="gr-target">URL tujuan</label></th>
                    <td><input name="target" id="gr-target" type="text" class="regular-text" required
                               placeholder="/blog/slug-baru/"
                               value="<?php echo esc_attr($edit['target'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="gr-code">Jenis</label></th>
                    <td>
                        <select name="code" id="gr-code">
                            <?php foreach (array(301 => '301 — pindah permanen (SEO)', 302 => '302 — sementara', 307 => '307 — sementara, metode tetap', 308 => '308 — permanen, metode tetap') as $code => $label) : ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected((int) ($edit['code'] ?? 301), $code); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="gr-title">Catatan</label></th>
                    <td><input name="title" id="gr-title" type="text" class="regular-text"
                               placeholder="Kenapa redirect ini ada"
                               value="<?php echo esc_attr($edit['title'] ?? ''); ?>"></td>
                </tr>
            </table>
            <?php submit_button($edit ? 'Simpan perubahan' : 'Tambah redirect'); ?>
            <?php if ($edit) : ?>
                <a class="button" href="<?php echo esc_url(admin_url('tools.php?page=garuda-redirect')); ?>">Batal</a>
            <?php endif; ?>
        </form>

        <h2>Daftar redirect (<?php echo count($rules); ?>)</h2>
        <table class="widefat striped">
            <thead><tr><th>URL lama</th><th>Tujuan</th><th>Kode</th><th>Klik</th><th>Status</th><th>Catatan</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php if (!$rules) : ?>
                <tr><td colspan="7">Belum ada redirect.</td></tr>
            <?php endif; ?>
            <?php foreach ($rules as $rule) : ?>
                <tr>
                    <td><code><?php echo esc_html($rule['source']); ?></code></td>
                    <td><code><?php echo esc_html($rule['target']); ?></code></td>
                    <td><?php echo esc_html($rule['code']); ?></td>
                    <td><?php echo esc_html(number_format_i18n((int) ($rule['hits'] ?? 0))); ?></td>
                    <td><?php echo !empty($rule['enabled']) ? 'Aktif' : 'Nonaktif'; ?></td>
                    <td><?php echo esc_html($rule['title'] ?? ''); ?></td>
                    <td>
                        <a href="<?php echo esc_url(admin_url('tools.php?page=garuda-redirect&edit=' . rawurlencode($rule['id']))); ?>">Ubah</a> |
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=garuda_redirect_toggle&id=' . rawurlencode($rule['id'])), 'garuda_redirect_toggle')); ?>">
                            <?php echo !empty($rule['enabled']) ? 'Nonaktifkan' : 'Aktifkan'; ?></a> |
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=garuda_redirect_delete&id=' . rawurlencode($rule['id'])), 'garuda_redirect_delete')); ?>"
                           onclick="return confirm('Hapus redirect ini?')">Hapus</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Ekspor / impor CSV</h2>
        <p>
            <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=garuda_redirect_export'), 'garuda_redirect_export')); ?>">Unduh CSV</a>
        </p>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('garuda_redirect_import'); ?>
            <input type="hidden" name="action" value="garuda_redirect_import">
            <input type="file" name="csv" accept=".csv,text/csv" required>
            <?php submit_button('Impor CSV', 'secondary', 'submit', false); ?>
            <p class="description">Format: <code>source,target,code,title</code> — baris judul boleh ada. Source yang sama akan diperbarui.</p>
        </form>
    </div>
    <?php
}

function garuda_redirect_back($args = array()) {
    wp_safe_redirect(add_query_arg($args, admin_url('tools.php?page=garuda-redirect')));
    exit;
}

function garuda_redirect_upsert($source, $target, $code, $title, $id = '') {
    $source = garuda_redirect_normalize_path($source) . (garuda_redirect_normalize_path($source) === '/' ? '' : '/');
    $target = garuda_redirect_normalize_target($target);
    if ($source === '/' || $target === '') {
        return new WP_Error('garuda_redirect_kosong', 'URL lama dan tujuan wajib diisi.');
    }
    if (strcasecmp(garuda_redirect_normalize_path($source), garuda_redirect_normalize_path($target)) === 0
        && !preg_match('#^https?://#i', $target)) {
        return new WP_Error('garuda_redirect_loop', 'URL lama dan tujuan tidak boleh sama.');
    }
    $rules = garuda_redirect_rules();
    foreach ($rules as $i => $rule) {
        if (($id !== '' && (string) $rule['id'] === (string) $id)
            || ($id === '' && strcasecmp(garuda_redirect_normalize_path($rule['source']), garuda_redirect_normalize_path($source)) === 0)) {
            $rules[$i] = array_merge($rule, array(
                'source' => $source, 'target' => $target,
                'code' => in_array((int) $code, array(301, 302, 307, 308), true) ? (int) $code : 301,
                'title' => sanitize_text_field($title), 'enabled' => true,
            ));
            garuda_redirect_save_rules($rules);
            return $rules[$i];
        }
    }
    $rule = array(
        'id' => wp_generate_uuid4(), 'source' => $source, 'target' => $target,
        'code' => in_array((int) $code, array(301, 302, 307, 308), true) ? (int) $code : 301,
        'title' => sanitize_text_field($title), 'enabled' => true,
        'hits' => 0, 'last_hit' => '', 'created' => current_time('mysql'),
    );
    $rules[] = $rule;
    garuda_redirect_save_rules($rules);
    return $rule;
}

add_action('admin_post_garuda_redirect_save', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Tidak diizinkan.');
    }
    check_admin_referer('garuda_redirect_save');
    $result = garuda_redirect_upsert(
        isset($_POST['source']) ? sanitize_text_field(wp_unslash($_POST['source'])) : '',
        isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '',
        isset($_POST['code']) ? (int) $_POST['code'] : 301,
        isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
        isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : ''
    );
    garuda_redirect_back(is_wp_error($result) ? array('galat' => $result->get_error_message()) : array('tersimpan' => 1));
});

add_action('admin_post_garuda_redirect_toggle', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Tidak diizinkan.');
    }
    check_admin_referer('garuda_redirect_toggle');
    $id = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
    $rules = garuda_redirect_rules();
    foreach ($rules as $i => $rule) {
        if ((string) $rule['id'] === $id) {
            $rules[$i]['enabled'] = empty($rule['enabled']);
        }
    }
    garuda_redirect_save_rules($rules);
    garuda_redirect_back(array('tersimpan' => 1));
});

add_action('admin_post_garuda_redirect_delete', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Tidak diizinkan.');
    }
    check_admin_referer('garuda_redirect_delete');
    $id = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
    garuda_redirect_save_rules(array_filter(garuda_redirect_rules(), function ($rule) use ($id) {
        return (string) $rule['id'] !== $id;
    }));
    garuda_redirect_back(array('tersimpan' => 1));
});

add_action('admin_post_garuda_redirect_export', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Tidak diizinkan.');
    }
    check_admin_referer('garuda_redirect_export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=garuda-redirect.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('source', 'target', 'code', 'title'));
    foreach (garuda_redirect_rules() as $rule) {
        fputcsv($out, array($rule['source'], $rule['target'], $rule['code'], $rule['title'] ?? ''));
    }
    fclose($out);
    exit;
});

add_action('admin_post_garuda_redirect_import', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Tidak diizinkan.');
    }
    check_admin_referer('garuda_redirect_import');
    if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) {
        garuda_redirect_back(array('galat' => 'Berkas CSV tidak terbaca.'));
    }
    $handle = fopen($_FILES['csv']['tmp_name'], 'r');
    $count = 0;
    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) < 2 || strtolower(trim($row[0])) === 'source') {
            continue;
        }
        $result = garuda_redirect_upsert($row[0], $row[1], $row[2] ?? 301, $row[3] ?? '');
        if (!is_wp_error($result)) {
            $count++;
        }
    }
    fclose($handle);
    garuda_redirect_back(array('tersimpan' => $count));
});

/** REST untuk otomasi: GET/POST /wp-json/garuda-redirect/v1/rules (admin saja). */
add_action('rest_api_init', function () {
    register_rest_route('garuda-redirect/v1', '/rules', array(
        array(
            'methods' => 'GET',
            'permission_callback' => function () { return current_user_can('manage_options'); },
            'callback' => function () { return rest_ensure_response(array('rules' => garuda_redirect_rules())); },
        ),
        array(
            'methods' => 'POST',
            'permission_callback' => function () { return current_user_can('manage_options'); },
            'callback' => function ($request) {
                $result = garuda_redirect_upsert(
                    $request->get_param('source'), $request->get_param('target'),
                    $request->get_param('code') ?: 301, $request->get_param('title') ?: '',
                    $request->get_param('id') ?: ''
                );
                return is_wp_error($result) ? $result : rest_ensure_response(array('rule' => $result));
            },
        ),
    ));
});
