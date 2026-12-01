<?php
defined('ABSPATH') || exit;
echo "完成索克派账户注册\n\n";
if ($password_generated && $set_password_url) {
    echo "请打开以下链接设置密码，完成注册。链接有效期为24小时。\n" . esc_url_raw($set_password_url) . "\n\n";
    echo "如果收件箱里没有，请检查垃圾邮件（Spam／Junk）文件夹。\n\n链接过期后可重新申请：\n" . esc_url_raw(\SockSpecsCN\Registration\resend_url()) . "\n";
} else echo "账户页面：" . esc_url_raw(wc_get_page_permalink('myaccount')) . "\n";
