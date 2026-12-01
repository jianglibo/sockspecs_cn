/* Single-image conversion in both media details and the attachment editor. */
document.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-webp-operation]');
    if (!button || button.disabled) return;
    const panel = button.closest('.sscn-webp-controls');
    if (!panel) return;
    event.preventDefault();
    const operation = button.dataset.webpOperation;
    // Reloading keeps the media model and all thumbnails consistent; warn about unsaved edits.
    const confirmation = operation === 'restore'
        ? '恢复至转换前的图片？转换后的裁剪或旋转将不再使用。请先保存其他修改，操作完成后页面会刷新。'
        : '请先保存图片标题、说明等修改。继续转换为 WebP 并刷新页面吗？';
    if (!window.confirm(confirmation)) return;
    const status = panel.querySelector('.sscn-webp-status');
    button.disabled = true;
    status.textContent = operation === 'restore' ? '正在恢复原图…' : '正在转换并生成缩略图…';
    try {
        const response = await fetch(window.ajaxurl, {
            method: 'POST', credentials: 'same-origin',
            body: new URLSearchParams({action: 'sscn_media_webp', attachment_id: panel.dataset.id, nonce: panel.dataset.nonce, operation})
        });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || '处理失败，请刷新后重试。');
        status.textContent = result.data.message;
        window.location.reload();
    } catch (error) {
        status.textContent = error.message || '网络异常，请刷新查看结果后再操作。';
        button.disabled = false;
    }
});
