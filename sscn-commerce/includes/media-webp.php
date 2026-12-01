<?php
namespace SockSpecsCN\MediaWebP;

defined('ABSPATH') || exit;
const BACKUP = '_sscn_webp_original';

function allowed(int $id): bool {
    return get_post_type($id) === 'attachment' && current_user_can('upload_files') && current_user_can('edit_post', $id);
}
/** Only local files beneath this site's upload root may be read or written. */
function local_file(string $file): string {
    $root = realpath(wp_get_upload_dir()['basedir']);
    $real = realpath($file);
    if (!$root || !$real || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) {
        throw new \RuntimeException('图片文件不可用，仅支持本站媒体库中的本地图片。');
    }
    return $real;
}
function snapshot(int $id): array {
    return ['file' => get_post_meta($id, '_wp_attached_file', true), 'mime' => get_post_mime_type($id),
        'metadata' => wp_get_attachment_metadata($id), 'edits' => get_post_meta($id, '_wp_attachment_backup_sizes', true)];
}
function apply_snapshot(int $id, array $data): void {
    update_post_meta($id, '_wp_attached_file', $data['file']);
    wp_update_attachment_metadata($id, $data['metadata']);
    if ($data['edits']) update_post_meta($id, '_wp_attachment_backup_sizes', $data['edits']);
    else delete_post_meta($id, '_wp_attachment_backup_sizes');
    $result = wp_update_post(['ID' => $id, 'post_mime_type' => $data['mime']], true);
    clean_post_cache($id);
    if (is_wp_error($result) || snapshot($id) !== $data) throw new \RuntimeException('媒体记录未保存，请恢复原图后重试。');
}
function run(int $id, string $operation): array {
    if (!allowed($id)) throw new \RuntimeException('您没有编辑此图片的权限。');
    if (!in_array($operation, ['convert', 'restore'], true)) throw new \RuntimeException('无效操作。');
    return \SockSpecsCN\Supply\with_lock('media-webp-' . $id, static function () use ($id, $operation): array {
        if ($operation === 'restore') {
            $backup = get_post_meta($id, BACKUP, true);
            if (!is_array($backup) || empty($backup['original'])) throw new \RuntimeException('没有可恢复的原图。');
            $original = $backup['original'];
            local_file(wp_get_upload_dir()['basedir'] . '/' . $original['file']);
            apply_snapshot($id, $original);
            delete_post_meta($id, BACKUP);
            return ['message' => '已恢复转换前的图片。'];
        }
        if (get_post_meta($id, BACKUP, true)) throw new \RuntimeException('此图片已有转换记录，请先恢复原图。');
        $before = snapshot($id);
        $source = local_file((string) get_attached_file($id, true));
        if (!in_array($before['mime'], ['image/jpeg', 'image/png'], true) || wp_get_image_mime($source) !== $before['mime']) {
            throw new \RuntimeException('仅支持 JPG 和 PNG；WebP 无需重复转换。');
        }
        // Animated PNG would otherwise silently lose frames.
        if ($before['mime'] === 'image/png' && animated_png($source)) throw new \RuntimeException('暂不支持动态图，请保留原格式。');
        if (!wp_image_editor_supports(['mime_type' => 'image/webp'])) throw new \RuntimeException('服务器暂不支持 WebP 转换。');
        if (!is_writable(dirname($source))) throw new \RuntimeException('图片目录不可写，原图未更改。');
        $prefix = pathinfo($source, PATHINFO_FILENAME) . '-webp-' . str_replace('-', '', wp_generate_uuid4());
        $output = dirname($source) . '/' . $prefix . '.webp';
        $committing = false;
        try {
            $editor = wp_get_image_editor($source);
            if (is_wp_error($editor)) throw new \RuntimeException('无法读取图片，原图未更改。');
            $editor->set_quality(82);
            $saved = $editor->save($output, 'image/webp');
            unset($editor);
            if (is_wp_error($saved) || ($saved['mime-type'] ?? '') !== 'image/webp' || !is_file($output)) throw new \RuntimeException('转换失败，原图未更改。');
            $metadata = ['width' => $saved['width'], 'height' => $saved['height'], 'file' => _wp_relative_upload_path($output),
                'filesize' => filesize($output), 'sizes' => [], 'image_meta' => $before['metadata']['image_meta'] ?? []];
            $sizes = apply_filters('intermediate_image_sizes_advanced', wp_get_registered_image_subsizes(), $metadata, $id);
            $editor = wp_get_image_editor($output);
            if (is_wp_error($editor)) throw new \RuntimeException('无法生成缩略图，原图未更改。');
            $editor->set_quality(82);
            foreach ($sizes as $name => $size) {
                if (!image_resize_dimensions($metadata['width'], $metadata['height'], (int) $size['width'], (int) $size['height'], $size['crop'])) continue;
                $sub = $editor->make_subsize($size);
                if (is_wp_error($sub) || ($sub['mime-type'] ?? '') !== 'image/webp') throw new \RuntimeException('生成缩略图失败，原图未更改。');
                $metadata['sizes'][$name] = $sub;
            }
            unset($editor);
            if (snapshot($id) !== $before) throw new \RuntimeException('图片刚刚被其他操作修改，请刷新后重试。');
            $result = ['original_bytes' => filesize($source), 'webp_bytes' => filesize($output)];
            // Durable recovery point before changing any attachment references. Original files remain untouched.
            if (!add_post_meta($id, BACKUP, ['original' => $before, 'result' => $result, 'converted_file' => $metadata['file']], true)) {
                throw new \RuntimeException('无法保存原图记录，转换已取消。');
            }
            $committing = true;
            apply_snapshot($id, ['file' => $metadata['file'], 'mime' => 'image/webp', 'metadata' => $metadata, 'edits' => '']);
            return $result + ['message' => '已转换为 WebP，商品图片引用已更新。'];
        } catch (\Throwable $e) {
            if ($committing) {
                // Keep the recovery record if rollback itself fails.
                apply_snapshot($id, $before);
                delete_post_meta($id, BACKUP);
            }
            foreach (glob(dirname($source) . '/' . $prefix . '*.webp') ?: [] as $file) wp_delete_file($file);
            throw $e;
        }
    });
}
function animated_png(string $file): bool {
    $stream = fopen($file, 'rb');
    if (!$stream) throw new \RuntimeException('无法读取图片。');
    try {
        fseek($stream, 8);
        while (!feof($stream)) {
            $head = fread($stream, 8);
            if (strlen($head) !== 8) break;
            $length = unpack('N', substr($head, 0, 4))[1]; $type = substr($head, 4, 4);
            if ($type === 'acTL') return true;
            if ($type === 'IDAT' || $type === 'IEND') break;
            if ($length > filesize($file) || fseek($stream, $length + 4, SEEK_CUR) !== 0) break;
        }
    } finally { fclose($stream); }
    return false;
}
function controls(int $id): string {
    if (!allowed($id)) return '';
    $backup = get_post_meta($id, BACKUP, true);
    $mime = get_post_mime_type($id);
    if (!$backup && !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return '';
    $html = '<div class="sscn-webp-controls" data-id="' . $id . '" data-nonce="' . esc_attr(wp_create_nonce('sscn-webp-' . $id)) . '">';
    if ($backup) {
        $r = $backup['result'];
        $html .= '<p>转换前 ' . esc_html(size_format($r['original_bytes'])) . ' → WebP ' . esc_html(size_format($r['webp_bytes'])) . '</p>';
        if ($r['webp_bytes'] > $r['original_bytes']) $html .= '<p>转换后的文件更大，可以恢复原图。</p>';
        $html .= '<button type="button" class="button" data-webp-operation="restore">恢复原图</button><p>恢复至转换前的版本，包括转换前的裁剪结果。</p>';
    } elseif ($mime === 'image/webp') {
        $html .= '<p>当前已是 WebP 格式。</p>';
    } else {
        $html .= '<button type="button" class="button" data-webp-operation="convert">转换为 WebP</button><p>保留原图和媒体引用，重新生成缩略图。文章中直接使用的旧图片链接仍可访问。</p>';
    }
    return $html . '<p class="sscn-webp-status" role="status" aria-live="polite"></p></div>';
}
add_filter('attachment_fields_to_edit', static function ($fields, $post) {
    $html = controls((int) $post->ID);
    if ($html) $fields['sscn_webp'] = ['label' => 'WebP 转换', 'input' => 'html', 'html' => $html];
    return $fields;
}, 20, 2);
add_action('admin_enqueue_scripts', static function (): void {
    if (!current_user_can('upload_files')) return;
    wp_enqueue_script('sscn-media-webp', plugins_url('../assets/media-webp.js', __FILE__), [], '20261026', true);
});
add_action('wp_ajax_sscn_media_webp', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_send_json_error(['message' => '请使用转换按钮提交。'], 405);
    $id = isset($_POST['attachment_id']) && is_scalar($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
    if (!allowed($id)) wp_send_json_error(['message' => '您没有编辑此图片的权限。'], 403);
    if (!check_ajax_referer('sscn-webp-' . $id, 'nonce', false)) wp_send_json_error(['message' => '页面已过期，请刷新后重试。'], 403);
    $operation = is_string($_POST['operation'] ?? null) ? $_POST['operation'] : '';
    try { wp_send_json_success(run($id, $operation)); }
    catch (\Throwable $e) { wp_send_json_error(['message' => $e instanceof \RuntimeException ? $e->getMessage() : '处理失败，请刷新后重试。'], 400); }
});
